<?php

namespace App\Http\Controllers;

use App\Imports\PreviousBillingImport;
use App\Models\Bill;
use App\Models\NovupayStaritaBill;
use App\Services\AccountMailer;
use App\Services\GenerateService;
use App\Services\BillSettlementService;
use App\Services\PartialPaymentAllocationService;
use App\Services\MeterService;
use App\Services\StaritaNovupayBillService;
use App\Services\NovuPayCheckoutService;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\HeadingRowImport;
use Yajra\DataTables\Facades\DataTables;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Maatwebsite\Excel\Excel as ExcelFormat;
use App\Models\PaymentBreakdownPenalty;
use App\Models\PartialPayment;
use App\Models\BillDiscount;
use Illuminate\Support\Facades\DB;
use App\Models\ServiceApplication;

class PaymentController extends Controller
{

    public $meterService;
    public $generateService;
    public $billSettlementService;
    public $staritaNovupayBillService;
    public $novuPayCheckoutService;

    public function __construct(MeterService $meterService,
        GenerateService $generateService,
        BillSettlementService $billSettlementService,
        StaritaNovupayBillService $staritaNovupayBillService,
        NovuPayCheckoutService $novuPayCheckoutService) {
        $this->meterService = $meterService;
        $this->generateService = $generateService;
        $this->billSettlementService = $billSettlementService;
        $this->staritaNovupayBillService = $staritaNovupayBillService;
        $this->novuPayCheckoutService = $novuPayCheckoutService;
    }

    /**
     * HitPay is disabled while Sta. Rita migrates SOA checkout to NovuPay.
     */
    public static function isHitpayEnabled(): bool
    {
        return filter_var(env('HITPAY_ENABLED', true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function buildNovupayCheckoutUrl(string $referenceNo): string
    {
        $base = rtrim((string) env('NOVUPAY_URL'), '/');
        $slug = trim((string) env('NOVUPAY_MERCHANT_SLUG', 'srwd'), '/');

        return $base . '/payment-checkout/' . $slug . '/' . rawurlencode($referenceNo);
    }

    /**
     * Offline / SOA QR. NovuPay PH checks the bill and creates one when the
     * reading has not been synced yet, then opens NovuPay checkout.
     *
     * @param  array<string, mixed>  $billData
     * @param  array<string, mixed>  $paymentPayload
     */
    public static function buildOfflinePaymentRequestUrl(string $referenceNo, array $billData, array $paymentPayload): string
    {
        $slug = trim((string) env('NOVUPAY_MERCHANT_SLUG', 'srwd'), '/');
        $canonical = match ($slug) {
            'srwd', 'starita' => 'starita',
            'pelco', 'pelco2' => 'pelco2',
            '' => 'starita',
            default => $slug,
        };
        $product = (env('APP_PRODUCT') === 'novusurge' || in_array($canonical, ['pelco2', 'cagelco2'], true))
            ? 'novusurge'
            : 'novustream';
        $present = $billData['present_reading'] ?? ($billData['reading']['present_reading'] ?? null);
        $amount = self::resolveCurrentAmount($billData);
        $query = array_filter([
            'rn' => $referenceNo,
            'an' => $paymentPayload['customer']['account_no'] ?? ($billData['account_no'] ?? ($billData['reading']['account_no'] ?? null)),
            'am' => $amount > 0 ? $amount : null,
            'pr' => $present,
            'dd' => $billData['due_date'] ?? null,
            'aad' => $billData['amount_after_due'] ?? null,
            'penalty' => $billData['penalty'] ?? null,
            'name' => $paymentPayload['customer']['name'] ?? null,
            'hc' => !empty($billData['isHighConsumption']) ? 1 : 0,
        ], static fn ($value) => $value !== null && $value !== '');

        $base = rtrim((string) env('NOVUPAY_URL'), '/');
        if ($base === '') {
            $base = rtrim((string) config('app.url'), '/');
        }

        $url = $base . '/api/' . $product . '/' . $canonical . '/payment-request';

        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }

    /**
     * When true (default), past-due SOA QR continues to HitPay with penalty.
     * When false, QR is voided (legacy behavior). Aligns with NovuPay DUE_DATE_QR_PENALTY.
     */
    public static function dueDateQrAllowsPenalty(): bool
    {
        return filter_var(config('services.due_date_qr_penalty', true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Bill is past due when today is AFTER the due date (due date itself is still valid).
     */
    public static function isPastDue(array $billData): bool
    {
        $dueDateString = $billData['due_date'] ?? null;
        if (empty($dueDateString)) {
            return false;
        }

        try {
            $dueDate = Carbon::parse($dueDateString)->timezone('Asia/Manila')->startOfDay();
        } catch (\Throwable $e) {
            return false;
        }

        return Carbon::today('Asia/Manila')->gt($dueDate);
    }

    /**
     * SOA QR is void only when past due AND penalty mode is disabled.
     */
    public static function isSoaQrVoided(array $billData): bool
    {
        if (!empty($billData['isPaid'])) {
            return false;
        }

        if (!self::isPastDue($billData)) {
            return false;
        }

        return !self::dueDateQrAllowsPenalty();
    }

    /**
     * Current amount due before past-due penalty.
     */
    public static function resolveCurrentAmount(array $billData): float
    {
        $discount = 0.0;
        if (isset($billData['discount'])) {
            if (is_array($billData['discount'])) {
                $discount = (float) collect($billData['discount'])->sum(function ($row) {
                    return is_array($row) ? (float) ($row['amount'] ?? 0) : (float) $row;
                });
            } else {
                $discount = (float) $billData['discount'];
            }
        }

        $total = isset($billData['total']) && is_numeric($billData['total'])
            ? round((float) $billData['total'], 2)
            : 0.0;
        $storedAmount = isset($billData['amount']) && is_numeric($billData['amount'])
            ? round((float) $billData['amount'], 2)
            : 0.0;
        $penalty = (float) ($billData['penalty'] ?? 0);
        $afterDue = isset($billData['amount_after_due']) && is_numeric($billData['amount_after_due'])
            ? round((float) $billData['amount_after_due'], 2)
            : 0.0;

        $base = round(max($total - $discount, 0), 2);
        if ($base <= 0 && $storedAmount > 0) {
            $base = round(max($storedAmount - $discount, 0), 2);
            // bill.amount is historically stored as amount-after-due (includes penalty).
            if ($penalty > 0 && ($afterDue <= 0 || abs($storedAmount - $afterDue) < 0.01)) {
                $base = round(max($base - $penalty, 0), 2);
            }
        }

        return $base;
    }

    /**
     * Penalty actually charged on this checkout (0 when not past due).
     */
    public static function resolveAppliedPenaltyAmount(array $billData): float
    {
        if (!self::isPastDue($billData)) {
            return 0.0;
        }

        $payable = self::resolveOnlinePayableAmount($billData);
        $current = self::resolveCurrentAmount($billData);

        return round(max($payable - $current, 0), 2);
    }

    /**
     * Base amount for HitPay (before convenience fees). Past due → amount_after_due / +penalty.
     */
    public static function resolveOnlinePayableAmount(array $billData): float
    {
        $base = self::resolveCurrentAmount($billData);

        if (!self::isPastDue($billData)) {
            return $base;
        }

        $storedAmount = isset($billData['amount']) && is_numeric($billData['amount'])
            ? round((float) $billData['amount'], 2)
            : 0.0;
        $penalty = (float) ($billData['penalty'] ?? 0);
        $afterDue = isset($billData['amount_after_due']) && is_numeric($billData['amount_after_due'])
            ? round((float) $billData['amount_after_due'], 2)
            : 0.0;

        if ($penalty > 0) {
            $single = round($base + $penalty, 2);
            $doubled = round($base + ($penalty * 2), 2);
            // Reading save used to add the penalty again onto amount_after_due.
            if (abs($afterDue - $doubled) < 0.05 && abs($storedAmount - $single) < 0.05) {
                return $single;
            }
        }

        if ($afterDue > $base + 0.001) {
            return $afterDue;
        }

        if ($penalty > 0) {
            return round($base + $penalty, 2);
        }

        // Match NovuPay Starita fallback: 10% of amount due
        return round($base * 1.10, 2);
    }

    /**
     * Resolve the URL encoded in the SOA QR code.
     * Encodes a staging checkout URL so NovuPay checkout is created when the customer pays.
     *
     * @return array{url: string, voided: bool}
     */
    public function resolveSoaPaymentQrUrl(string $referenceNo, array $billData, array $paymentPayload): array
    {
        $existingBill = Bill::where('reference_no', $referenceNo)->first();

        if (!empty($billData['isPaid']) && $existingBill) {
            return [
                'url' => $this->novuPayCheckoutService->completeUrlForBill($existingBill),
                'voided' => false,
            ];
        }

        if (self::isSoaQrVoided($billData)) {
            $existingBill = Bill::where('reference_no', $referenceNo)->first();
            if ($existingBill && !empty($existingBill->hitpay_payment_id) && self::isHitpayEnabled()) {
                $this->deleteHitpayPaymentRequest($existingBill);
                $existingBill->update([
                    'hitpay_reference' => null,
                    'hitpay_payment_id' => null,
                    'initiated_at' => null,
                ]);
            }

            return [
                'url' => route('payments.qr-voided', ['reference_no' => $referenceNo]),
                'voided' => true,
            ];
        }

        if (!self::isHitpayEnabled()) {
            return [
                'url' => self::buildOfflinePaymentRequestUrl($referenceNo, $billData, $paymentPayload),
                'voided' => false,
            ];
        }

        $hitpayData = $this->createHitpayPaymentRequest($referenceNo, $paymentPayload);
        if ($hitpayData && !empty($hitpayData['url'])) {
            return [
                'url' => $hitpayData['url'],
                'voided' => false,
                'hitpay' => $hitpayData,
            ];
        }

        return [
            'url' => self::buildOfflinePaymentRequestUrl($referenceNo, $billData, $paymentPayload),
            'voided' => false,
        ];
    }

    public function showQrVoided(string $reference_no)
    {
        $result = $this->meterService->getBill($reference_no);
        $billData = null;
        $client = null;

        if (!isset($result['status']) || $result['status'] !== 'error') {
            $billData = $result['current_bill'] ?? null;
            $client = $result['client'] ?? null;
        }

        $bill = Bill::where('reference_no', $reference_no)->first();

        if ($billData && !empty($billData['isPaid'])) {
            if ($bill) {
                return redirect()->away($this->novuPayCheckoutService->completeUrlForBill($bill));
            }

            return view('payments.qr-voided', [
                'payload' => [
                    'title' => 'Bill Already Paid',
                    'message' => 'This bill has already been paid. No further online payment is required.',
                    'reference_no' => $reference_no,
                    'account_no' => $client['account_no'] ?? ($bill->account_no ?? '-'),
                    'account_name' => $client['name'] ?? '-',
                    'due_date' => !empty($billData['due_date'])
                        ? Carbon::parse($billData['due_date'])->timezone('Asia/Manila')->format('M d, Y')
                        : null,
                    'status' => 'paid',
                ],
            ]);
        }

        // Existing printed QRs may still point here after due date.
        // In penalty mode, continue to NovuPay hosted checkout with overdue amount instead of voiding.
        if ($billData && self::dueDateQrAllowsPenalty() && self::isPastDue($billData)) {
            return redirect()->route('payments.novupay.checkout', ['reference_no' => $reference_no]);
        }

        if ($billData && !self::isSoaQrVoided($billData)) {
            return redirect()->route('payments.novupay.checkout', ['reference_no' => $reference_no]);
        }

        return view('payments.qr-voided', [
            'payload' => [
                'title' => 'QR Code No Longer Valid',
                'message' => 'This payment QR has expired because the bill is past its due date. Penalties may apply. Please visit Bacolor Water District or request an updated Statement of Account (SOA) with a new QR code.',
                'reference_no' => $reference_no,
                'account_no' => $client['account_no'] ?? ($bill->account_no ?? '-'),
                'account_name' => $client['name'] ?? '-',
                'due_date' => !empty($billData['due_date'])
                    ? Carbon::parse($billData['due_date'])->timezone('Asia/Manila')->format('M d, Y')
                    : ($bill && $bill->due_date
                        ? Carbon::parse($bill->due_date)->timezone('Asia/Manila')->format('M d, Y')
                        : null),
                'status' => 'voided',
            ],
        ]);
    }

    public function index(Request $request)
    {
        $filter = $request->filter ?? 'unpaid';

        if (!in_array($filter, ['unpaid', 'paid', 'partial'], true)) {
            return redirect()->route('payments.index', ['filter' => 'unpaid']);
        }

        $zones = $this->meterService->getZones();
        $zone  = $request->zone ?? 'all';

        $paymentMethod = $request->payment_method ?? 'all';
        if (!in_array($paymentMethod, ['all', 'walk-in', 'online'], true)) {
            $paymentMethod = 'all';
        }

        $entries  = $request->entries ?? 10;
        $search   = trim($request->search ?? '');
        $date     = $request->date ?? $this->meterService->getLatestReadingMonth();

        $startDate = Carbon::parse($date)->startOfMonth()->format('Y-m-d 00:00:00');
        $endDate   = Carbon::parse($date)->endOfMonth()->format('Y-m-d 23:59:59');

        try {
            DB::statement('SET SESSION MAX_EXECUTION_TIME=8000');
        } catch (\Throwable $e) {
            // Ignore if the session variable is unavailable.
        }

        $query = Bill::query()
            ->select('bill.*')
            ->join('readings', 'bill.reading_id', '=', 'readings.id')
            ->leftJoin('concessioner_accounts as ca', 'readings.account_no', '=', 'ca.account_no')
            ->leftJoin('users', 'ca.user_id', '=', 'users.id')
            ->with(['reading.concessionaire.user'])
            ->whereBetween('bill.bill_period_to', [$startDate, $endDate]);

        if ($filter === 'paid') {
            $query->where('bill.isPaid', 1);
        } elseif ($filter === 'partial') {
            $query->where('bill.isPartial', 1);
        } else {
            $query->where('bill.isPaid', 0);
        }

        if ($zone !== 'all') {
            $query->where('readings.zone', $zone);
        }

        if ($paymentMethod !== 'all') {
            $query->where('bill.payment_method', $paymentMethod);
        }

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('bill.reference_no', 'like', $like)
                    ->orWhere('readings.account_no', 'like', $like)
                    ->orWhere('bill.payor_name', 'like', $like)
                    ->orWhere('users.name', 'like', $like);
            });
        }

        $data = $query
            ->orderByDesc('bill.created_at')
            ->paginate($entries)
            ->withQueryString();

        return view(
            'payments.index',
            compact(
                'data',
                'entries',
                'filter',
                'zones',
                'zone',
                'date',
                'paymentMethod'
            )
        )->with('toSearch', $search);
    }


    public function upload(Request $request)
    {
        if ($request->getMethod() !== 'POST') {
            return view('payments.upload');
        }

        if (!$request->hasFile('file')) {
            return response()->json([
                'status' => 'error',
                'message' => 'No file uploaded.',
            ]);
        }

        $file = $request->file('file');

        if (
            !$file->isValid() ||
            $file->getClientOriginalExtension() !== 'xlsx' ||
            $file->getMimeType() !== 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only Excel (.xlsx) files are allowed.',
            ]);
        }

        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheetNames = $spreadsheet->getSheetNames();

        $expectedHeaders = [
            'reference_no', 'account_no', 'billing_from', 'billing_to',
            'previous_reading', 'present_reading', 'consumption', 'penalty',
            'unpaid', 'arrears', 'current_bill', 'amount_paid',
            'date_paid', 'due_date', 'payor_name', 'payment_reference_no',
        ];

        $allMessages = [];
        $importedSheets = [];

        $headingData = (new HeadingRowImport(2))->toArray($file);

        $normalizeHeader = function ($header) {
            $h = (string)$header;
            $h = trim($h);
            $h = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $h));
            $h = preg_replace('/_+/', '_', $h);
            $h = trim($h, '_');
            return $h;
        };

        foreach ($sheetNames as $index => $sheetName) {
            $rawHeadersRow = $headingData[$index][0] ?? [];

            $normalizedHeaders = [];
            foreach ($rawHeadersRow as $h) {
                $n = $normalizeHeader($h);
                if (!empty($n)) {
                    $normalizedHeaders[] = $n;
                }
            }

            if (empty($normalizedHeaders) && !empty($headingData[$index])) {
                foreach ($headingData[$index] as $possibleRow) {
                    if (!empty($possibleRow) && is_array($possibleRow)) {
                        foreach ($possibleRow as $h) {
                            $n = $normalizeHeader($h);
                            if (!empty($n)) {
                                $normalizedHeaders[] = $n;
                            }
                        }
                        if (!empty($normalizedHeaders)) break;
                    }
                }
            }

            $missing = array_values(array_diff($expectedHeaders, $normalizedHeaders));

            if (!empty($missing)) {
                $allMessages[] = [
                    'sheet' => $sheetName,
                    'status' => 'error',
                    'message' => 'Missing headers in sheet.',
                    'missing_headers' => $missing,
                ];
                continue;
            }

            try {
                $importInstance = new PreviousBillingImport($sheetName);

                Excel::import(new class($importInstance, $sheetName) implements \Maatwebsite\Excel\Concerns\WithMultipleSheets {
                    private $importInstance;
                    private $sheetName;

                    public function __construct($importInstance, $sheetName)
                    {
                        $this->importInstance = $importInstance;
                        $this->sheetName = $sheetName;
                    }

                    public function sheets(): array
                    {
                        return [$this->sheetName => $this->importInstance];
                    }
                }, $file);

                $importedSheets[] = $sheetName;

                $failures = $importInstance->failures();
                $failureErrors = [];

                if ($failures->isNotEmpty()) {
                    foreach ($failures as $failure) {
                        $row = $failure->row();
                        foreach ($failure->errors() as $error) {
                            $failureErrors[] = "Row [$row]: $error";
                        }
                    }
                }

                $skippedRows = $importInstance->getSkippedRows();
                $rowCount = $importInstance->getRowCounter();
                $totalImported = max($rowCount - 2 - count($failureErrors) - count($skippedRows), 0);

                if (!empty($failureErrors) || !empty($skippedRows)) {
                    $message = [];
                    if (!empty($failureErrors)) {
                        $message[] = count($failureErrors) . ' skipped due to validation';
                    }
                    if (!empty($skippedRows)) {
                        $message[] = count($skippedRows) . ' skipped due to logic checks';
                    }

                    $allMessages[] = [
                        'sheet' => $sheetName,
                        'status' => 'warning',
                        'message' => "Total of <b>(".number_format($totalImported, 0).")</b> records partially imported. <br>" . implode(', ', $message),
                        'errors' => array_merge($failureErrors, $skippedRows),
                    ];
                } else {
                    $allMessages[] = [
                        'sheet' => $sheetName,
                        'status' => 'success',
                        'message' => "Total of <b>(".number_format($totalImported, 0).")</b> records imported successfully.",
                    ];
                }

            } catch (\Maatwebsite\Excel\Validators\ValidationException $e) {
                $failures = $e->failures();
                $messages = [];

                foreach ($failures as $failure) {
                    $row = $failure->row();
                    foreach ($failure->errors() as $error) {
                        $messages[] = "Row [$row]: $error";
                    }
                }

                $allMessages[] = [
                    'sheet' => $sheetName,
                    'status' => 'error',
                    'message' => 'Validation errors found during import.',
                    'errors' => $messages,
                ];
            } catch (\Exception $e) {
                $allMessages[] = [
                    'sheet' => $sheetName,
                    'status' => 'error',
                    'message' => 'An error occurred: ' . $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'status' => 'completed',
            'imported' => $importedSheets,
            'messages' => $allMessages,
        ]);
    }


    public function pay(Request $request, string $reference_no)
{
    if ($request->getMethod() == 'POST') {
        $payload = $request->all();

        switch ($payload['payment_type']) {
            case 'cash':
                return $this->processCashPayment($reference_no, $payload);
            case 'online':
                return $this->processOnlinePayment($reference_no, $payload);
        }
    }

    $data = $this->meterService::getBill($reference_no);

    if (isset($data['status']) && $data['status'] === 'error') {
        return redirect()->back()->with('alert', [
            'status' => 'error',
            'message' => $data['message']
        ]);
    }

    // ⚙️ Validate reading
    $currentBill = $data['current_bill'] ?? null;
    if (!$currentBill || !isset($currentBill['reading_id'])) {
        return redirect()->back()->with('alert', [
            'status' => 'error',
            'message' => 'No reading found for this bill.'
        ]);
    }

    $reading = \App\Models\Reading::find($currentBill['reading_id']);
    if (!$reading) {
        return redirect()->back()->with('alert', [
            'status' => 'error',
            'message' => 'Reading not found.'
        ]);
    }

    $arrearsReceiptReference = null;
    if (!empty($currentBill['isPartial'])) {
        $arrearsReceiptReference = Bill::where('paid_by_reference_no', $reference_no)
            ->orderByDesc('bill_period_from')
            ->value('reference_no');
    }

    // 🔹 Deduct previous partial payment (important new part)
    if (!empty($currentBill['isPartial']) && $currentBill['isPartial'] == 1) {
        $partialAmount = floatval($currentBill['partial_payment'] ?? 0);
        $remaining = floatval($currentBill['total'] ?? 0);

        if ($remaining < 0) $remaining = 0;

        // Update total due shown to user
        $data['current_bill']['total'] = $remaining;
    }

    // 🧾 Compute arrears stack
    $arrearsStack = collect();
    $previousUnpaid = (float)($currentBill['previous_unpaid'] ?? 0);
    $historicalBillChoices = [];
    $currentBillModel = !empty($currentBill['id']) ? Bill::query()->find($currentBill['id']) : null;
    $historicalFloorChoices = [];
    if ($currentBillModel) {
        $allocation = app(PartialPaymentAllocationService::class);
        $historicalBillChoices = $allocation->historicalBillingChoices($currentBillModel);
        $historicalFloorChoices = $allocation->historicalFloorChoices($currentBillModel);
    }
    if ($previousUnpaid > 0) {
        $arrearsMonth = \Carbon\Carbon::parse($currentBill['bill_period_to'])
            ->subMonth()
            ->format('F');
        $arrearsStack[$arrearsMonth] = $previousUnpaid;
    }

    // 🧮 Use dynamic penalty computation
    $amount = (float)($data['current_bill']['total'] ?? 0);
    $amount_afterDue = (float)($currentBill['amount_after_due'] ?? 0);
    $discount = (float)($currentBill['discount']['amount'] ?? 0);
    $tax = (float)($currentBill['tax'] ?? 0);
    $currentDay = now()->day;

    $penaltyEntry = \App\Models\PaymentBreakdownPenalty::where('due_from', '<=', $currentDay)
        ->where('due_to', '>=', $currentDay)
        ->first();

    $assumedPenalty = 0;
    $assumedAmountAfterDue = $amount_afterDue;

    if ($penaltyEntry) {
        $penaltyBase = $amount - $discount;
        if ($penaltyEntry->amount_type === 'percentage') {
            $assumedPenalty = $penaltyBase * floatval($penaltyEntry->amount);
        } elseif ($penaltyEntry->amount_type === 'fixed') {
            $assumedPenalty = floatval($penaltyEntry->amount);
        }
    } else {
        $assumedPenalty = $amount * 0.10; // fallback
    }

    $assumedAmountAfterDue = $amount + $previousUnpaid + $tax - $discount;

    $data['current_bill']['assumed_penalty'] = $assumedPenalty;
    $data['current_bill']['assumed_amount_after_due'] = $assumedAmountAfterDue;

    // 💰 Add service fees
    $hitpay_fee = 20;
    $novupay_fee = 10;
    $additional_service_fee = $hitpay_fee + $novupay_fee;
    $final_amount = $assumedAmountAfterDue + $additional_service_fee;

    // 🧾 Build payment payload
    $paymentPayload = [
        'reference_no' => $reference_no,
        'amount' => $final_amount,
        'customer' => [
            'name' => $data['client']['name'] ?? '',
            'account_no' => $data['client']['account_no'] ?? '',
            'address' => $data['client']['address'] ?? '',
        ],
    ];

    $qrResolved = $this->resolveSoaPaymentQrUrl(
        $reference_no,
        $data['current_bill'] ?? [],
        $paymentPayload
    );
    $url = $qrResolved['url'];

    $qr_code = $this->generateService::qr_code($url, 140);

    $user = \App\Models\User::whereHas('accounts', function ($q) use ($data) {
        $q->where('account_no', $data['client']['account_no']);
    })->first();

    return view('payments.pay', compact('data', 'reference_no', 'qr_code', 'arrearsStack', 'historicalBillChoices', 'historicalFloorChoices', 'user', 'arrearsReceiptReference'))
        ->with('systemFee', (float) config('payments.system_fee', 10));
}


    private function calculateTotalDue(array $currentBillData, ?array $payload = null, float $fullArrears = 0): array
    {
        // 1. amount -> total
        $currentBill = (float) ($currentBillData['total'] ?? 0);
        $arrears = $fullArrears ?: (float) ($currentBillData['previous_unpaid'] ?? 0);
        $penalty = (float) ($currentBillData['penalty'] ?? 0);

        $discount = 0;
        if (isset($payload['discount'])) {
            $discount = (float) $payload['discount'];
        } elseif (isset($currentBillData['discount'])) {
            if (is_array($currentBillData['discount'])) {
                $discount = collect($currentBillData['discount'])->sum('amount');
            } else {
                $discount = (float) $currentBillData['discount'];
            }
        }

        $advancePayment = (float) ($currentBillData['advances'] ?? 0);
        $partialPayment = (float) ($currentBillData['partial_payment'] ?? 0);
        $dueDatePenalty = 0;
        $tax = (float) ($currentBillData['tax'] ?? 0);

        // Penalty starts the calendar day after due date. today > due date is that day.
        $dueDate = isset($currentBillData['due_date'])
            ? \Carbon\Carbon::parse(trim($currentBillData['due_date']))
                ->timezone('Asia/Manila')
                ->startOfDay()
            : null;

        $today = \Carbon\Carbon::today('Asia/Manila');

        if ($dueDate && $today->gt($dueDate)) {
            $dueDatePenalty = (float) $penalty;
        }

        // 2. removed arrears
        $totalDue = $currentBill - $discount + $dueDatePenalty - $advancePayment - $partialPayment;
        $totalDue = max(0, round($totalDue, 2));

        return [
            'total_due' => $totalDue,
            'breakdown' => [
                'current_bill' => $currentBill,
                'arrears' => $arrears,
                //'previous_penalty' => $prevPenalty, // optional
                'discount' => $discount,
                'advance_payment' => $advancePayment,
                'due_date_penalty' => $dueDatePenalty,
                'tax' => $tax,
            ],
        ];
    }



        private function getBill(string $reference_no, $payload = null, bool $strictAmount = false)
    {
        $data = $this->meterService::getBill($reference_no);

        if (!$data || !isset($data['current_bill'])) {
            return ['error' => 'Bill not found'];
        }

        $readingId = $data['current_bill']['reading_id'] ?? null;

        if (!$readingId) {
            return ['error' => 'No reading found for this bill.'];
        }

        $reading = \App\Models\Reading::find($readingId);
        if (!$reading) {
            return ['error' => 'Reading not found.'];
        }

        $totalDueResult = $this->calculateTotalDue($data['current_bill'], $payload);
        $totalDue = $totalDueResult['total_due'];
        $breakdown = $totalDueResult['breakdown'];

        if ($strictAmount && $payload) {
            $validator = Validator::make($payload, [
                'payment_amount' => 'required|numeric|gte:' . $totalDue,
            ], [
                'payment_amount.gte' => 'Cash payment is insufficient. Total due is PHP ' . number_format($totalDue, 2)
            ]);

            if ($validator->fails()) {
                return ['error' => $validator->errors()->first()];
            }
        }

        $data['current_bill']['assumed_amount_after_due'] = $totalDue;
        $data['current_bill']['breakdown'] = $breakdown;

        return [
            'data' => $data,
            'total_due' => $totalDue,
            'breakdown' => $breakdown,
        ];
    }

    public function applyDiscount(Request $request, $reference_no)
    {
        $request->validate([
            'appliedDiscount' => 'required|numeric|min:0|max:100'
        ]);

        $bill = Bill::where('reference_no', $reference_no)
                    ->where('isPaid', 0)
                    ->firstOrFail();

        if ($bill->discount > 0) {
            return back()->with('alert', [
                'status' => 'error',
                'message' => 'Discount already applied.'
            ]);
        }

        $percentage = (float) $request->appliedDiscount;
        $baseAmount = (float) $bill->total;

        $computedDiscount = round(($baseAmount * $percentage) / 100, 2);

        if ($computedDiscount > $baseAmount) {
            $computedDiscount = $baseAmount;
        }

        \DB::transaction(function () use ($bill, $percentage, $computedDiscount) {

            $bill->discount         = $computedDiscount;
            $bill->penalty          = 0;
            $bill->amount           = $bill->total - $computedDiscount;
            $bill->amount_after_due = $bill->total - $computedDiscount;
            $bill->save();

            BillDiscount::create([
                'bill_id'     => $bill->id,
                'name'        => $percentage . '% discount',
                'description' => 'percentage',
                'amount'      => $computedDiscount,
            ]);
        });

        return back()->with('alert', [
            'status' => 'success',
            'message' => 'Discount applied successfully.'
        ]);
    }


    public function processCashPayment(string $reference_no, array $payload)
    {
        $result = $this->getBill($reference_no, $payload, false);

        if (isset($result['error'])) {
            return back()->with('alert', [
                'status' => 'error',
                'message' => $result['error']
            ]);
        }

        $data = $result['data'];
        $currentBill = Bill::find($data['current_bill']['id']);

        if (!$currentBill) {
            return back()->with('alert', [
                'status' => 'error',
                'message' => 'Bill not found.'
            ]);
        }


        $discount = isset($payload['discount'])
            ? (float) $payload['discount']
            : (float) $currentBill->discount;

        $discount = round($discount, 2);

        $now = now();
        $payArrearsOnly = !empty($payload['pay_arrears_only']);
        $paymentAmount = round((float) $payload['payment_amount'], 2);
        $payPartialOnly = !empty($payload['partial_payment']);
        $total = round((float)$currentBill->total - $discount, 2);
        $amount = round((float)$currentBill->amount - $discount, 2);
        $dueDate = \Carbon\Carbon::parse($currentBill->penalty_date);
        $isOverdue = now()->greaterThan($dueDate);
        $billAmount = round((float) $currentBill->amount_after_due - $discount, 2);

        $amountChange = $isOverdue
        ? $paymentAmount - $amount
        : $paymentAmount - $total;

        $change = 0;
        $isAdvance = 0;

        if ($amountChange > 0) {
            $change = $amountChange;

            if (!empty($payload['for_advances'])) {
                $isAdvance = 1;
            }
        }

        $account_no = optional($currentBill->reading)->account_no;

        $unpaidBills = Bill::whereHas('reading', function ($q) use ($account_no) {
                $q->where('account_no', $account_no);
            })
            ->where('isPaid', 0)
            ->orderBy('bill_period_from', 'asc')
            ->get();

        if ($unpaidBills->isEmpty()) {
            return back()->with('alert', [
                'status' => 'error',
                'message' => 'No unpaid bills found.'
            ]);
        }

        $remaining = $paymentAmount;

        $payBillId = $payload['pay_bill_id'] ?? null;
        $payBillId = is_numeric($payBillId) ? (int) $payBillId : 0;
        $payAtOrBelow = !empty($payload['pay_at_or_below']);
        $floorBillId = is_numeric($payload['pay_floor_bill_id'] ?? null) ? (int) $payload['pay_floor_bill_id'] : 0;
        if ($payAtOrBelow && ($payArrearsOnly || $payPartialOnly || $payBillId > 0 || !empty($payload['for_advances']))) {
            return back()->with('alert', [
                'status' => 'error',
                'message' => 'Choose only one payment allocation.',
            ]);
        }
        $arrearsCents = (int) round(((float) $currentBill->previous_unpaid) * 100);
        $paymentCents = (int) round($paymentAmount * 100);
        if ($payBillId > 0 && ! ($arrearsCents > 0 && $paymentCents === $arrearsCents)) {
            try {
                $paidBill = app(PartialPaymentAllocationService::class)
                    ->applyHistoricalBillingPayment($currentBill, $payBillId, $paymentAmount, 'cash');
            } catch (\InvalidArgumentException|\RuntimeException $e) {
                return back()->with('alert', [
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ]);
            }

            $paidPeriod = $paidBill->bill_period_to ?: $paidBill->bill_period_from;
            $paidLabel = $paidPeriod ? \Carbon\Carbon::parse($paidPeriod)->format('F') : 'Selected';

            app(AccountMailer::class)->notifyPaymentPosted($currentBill->fresh());

            return back()->with('alert', [
                'status' => 'success',
                'message' => $paidLabel.' billing paid. Later bills were updated.',
            ]);
        }

        if ($payAtOrBelow) {
            try {
                $floorResult = app(PartialPaymentAllocationService::class)
                    ->applyHistoricalFloorPayment($currentBill, $floorBillId, $paymentAmount, 'cash');
            } catch (\InvalidArgumentException|\RuntimeException $e) {
                return back()->with('alert', [
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ]);
            }

            $paidBill = $floorResult['bill'];
            $paidPeriod = $paidBill->bill_period_to ?: $paidBill->bill_period_from;
            $paidLabel = $paidPeriod ? \Carbon\Carbon::parse($paidPeriod)->format('F') : 'Selected';
            $partial = round((float) ($floorResult['partial'] ?? 0), 2);
            $laterCount = (int) ($floorResult['later_count'] ?? 0);
            $message = $paidLabel.' billing and earlier unpaid bills were paid.';
            if ($partial > 0 && $laterCount > 0) {
                $message .= ' PHP '.number_format($partial, 2).' was recorded as a partial on each later bill through the current bill.';
            }

            app(AccountMailer::class)->notifyPaymentPosted($currentBill->fresh());

            return back()->with('alert', [
                'status' => 'success',
                'message' => $message,
            ]);
        }

        if ($payArrearsOnly) {

            $arrearsAmount = round((float)$currentBill->previous_unpaid, 2);

            if ($paymentAmount < $arrearsAmount) {
                return back()->with('alert', [
                    'status' => 'error',
                    'message' => 'Payment does not fully cover arrears.'
                ]);
            }

            Bill::whereHas('reading', function ($q) use ($account_no) {
                    $q->where('account_no', $account_no);
                })
                ->where('bill_period_from', '<', $currentBill->bill_period_from)
                ->where('isPaid', 0)
                ->update([
                    'isPaid'        => 1,
                    'isPartial'     => 0,
                    'amount_paid'   => DB::raw('amount'),
                    'date_paid'     => now(),
                    'payment_method'=> 'cash',
                    'paid_by_reference_no' => $currentBill->reference_no,
                ]);

            $currentBill->update([
                'isPartial'         => 1,
                'partial_payment'   => $paymentAmount,
            ]);

            app(AccountMailer::class)->notifyPaymentPosted($currentBill->fresh());

            return back()->with('alert', [
                'status'  => 'success',
                'message' => 'Arrears successfully paid.'
            ]);
        }

        if ($payPartialOnly) {

            $newPartial = (float)$currentBill->partial_payment + $paymentAmount;

            $currentBill->update([
                'partial_payment'           => $newPartial,
                'amount_paid'               => (float)$currentBill->amount_paid + $paymentAmount,
                'isPaid'                    => 0,
                'isPartial'                 => 1,
                'change'                    => 0,
                'date_paid'                 => $now,
                'payment_method'            => 'cash',
                'isChangeForAdvancePayment' => 0,
            ]);

            PartialPayment::create([
                'reading_id'       => $currentBill->reading_id,
                'partial_payment'  => $paymentAmount,
                'remaining_balance'=> max($billAmount - $newPartial, 0),
            ]);

            return back()->with('alert', [
                'status'  => 'success',
                'message' => 'Partial payment recorded.'
            ]);
        }

        $isOverdue = self::isPastDue([
            'due_date' => $currentBill->due_date,
        ]);

        $baseCollectible = round(max((float) $currentBill->total - $discount, 0), 2);
        $storedPenalty = (float) $currentBill->penalty;
        $storedAfterDue = (float) $currentBill->amount_after_due;
        $collectible = $isOverdue ? $storedAfterDue : $baseCollectible;

        if (
            $isOverdue
            && $storedPenalty > 0
            && abs($storedAfterDue - round($baseCollectible + ($storedPenalty * 2), 2)) < 0.05
            && abs((float) $currentBill->amount - round($baseCollectible + $storedPenalty, 2)) < 0.05
        ) {
            $collectible = round($baseCollectible + $storedPenalty, 2);
        }

        $alreadyPaid = (float)$currentBill->amount_paid + (float)$currentBill->partial_payment;

        $balance = round(
            $collectible - $alreadyPaid,
            2
        );

        if ($paymentAmount < $balance) {
            return back()->with('alert', [
                'status'  => 'error',
                'message' => 'Full settlement required. Total payable is PHP ' .
                            number_format($balance, 2)
            ]);
        }

        $installment = \App\Models\Installment::where('status','active')
            ->whereHas('bill.reading', function ($q) use ($account_no) {
                $q->where('account_no',$account_no);
            })
            ->first();

        if ($installment || (bool) $currentBill->isInstallment) {
            Bill::whereHas('reading', function ($q) use ($account_no) {
                $q->where('account_no', $account_no);
            })
            ->where('isPaid', 0)
            ->where('bill_period_from', '<=', $currentBill->bill_period_from)
            ->update([
                'isPaid'        => 1,
                'isPartial'     => 0,
                'amount_paid'   => $paymentAmount,
                'date_paid'     => now(),
                'payment_method'=> 'cash',
            ]);
        } else {
            DB::transaction(function () use ($currentBill, $collectible) {
                $lockedCurrentBill = Bill::whereKey($currentBill->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $currentBillAmountPaid = BillSettlementService::cashCurrentBillAmountPaid($collectible);

                $this->billSettlementService->settlePaidBillChain(
                    $lockedCurrentBill,
                    [
                        'amount_paid' => $currentBillAmountPaid,
                        'date_paid' => now(),
                        'payment_method' => 'cash',
                    ],
                    [
                        'date_paid' => now(),
                        'payment_method' => 'cash',
                    ],
                    false,
                    true
                );
            });
        }

        app(AccountMailer::class)->notifyPaymentPosted($currentBill->fresh());

        if ($installment) {

            $schedule = \App\Models\InstallmentSchedule::where('installment_id', $installment->id)
                ->where('is_paid',0)
                ->orderBy('month_no')
                ->first();

            if ($schedule) {

                $schedule->update([
                    'is_paid' => 1,
                    'paid_at' => now()
                ]);

                // check if installment completed
                $remainingSchedules = \App\Models\InstallmentSchedule::where('installment_id',$installment->id)
                    ->where('is_paid',0)
                    ->count();

                if ($remainingSchedules == 0) {

                    $installment->update([
                        'status' => 'completed'
                    ]);

                    $installment->bill->update([
                        'isInstallment' => 0,
                        'isPaid' => 1,
                        'amount_paid' => $installment->bill_amount
                    ]);

                }

            }
        }

        // $currentBill->update([
        //     'isPaid'                    => 1,
        //     'isPartial'                 => 0,
        //     'amount_paid'               => $paymentAmount,
        //     'change'                    => $change,
        //     'isChangeForAdvancePayment' => $isAdvance,
        //     'date_paid'                 => now(),
        //     'payment_method'            => 'cash',
        // ]);

        return back()->with('alert', [
            'status'  => 'success',
            'message' => 'Payment applied successfully.'
        ]);
    }

    public function processOnlinePaymentOld(string $reference_no, array $payload)
    {
        $result = $this->getBill($reference_no, $payload, false);

        if (isset($result['error'])) {
            return redirect()->back()->with('alert', [
                'status' => 'error',
                'message' => $result['error']
            ]);
        }

        $url = env('NOVUPAY_URL') . '/payment/merchants/' . $reference_no;

        return redirect()->route('payments.pay', ['reference_no' => $reference_no])->with('alert', [
            'status' => 'success',
            'payment_request' => true,
            'redirect' => $url,
        ]);
    }

    public function processOnlinePayment(string $reference_no, array $payload)
    {
        $billResult = $this->getBill($reference_no, $payload, false);
        $billData = $billResult['data']['current_bill'] ?? null;
        if ($billData && !empty($billData['isPaid'])) {
            $completedId = $billData['hitpay_payment_id'] ?? $billData['hitpay_reference'] ?? null;
            return redirect()->back()->with('alert', [
                'status' => 'success',
                'message' => 'This bill has already been paid. No further online payment is required.',
                'redirect' => $completedId ? self::buildHitpayCompletedUrl($completedId) : null,
            ]);
        }

        if ($billData && self::isSoaQrVoided($billData)) {
            return redirect()->back()->with('alert', [
                'status' => 'error',
                'message' => 'Online payment is no longer available for this bill because it is past the due date. Please visit the district office or request an updated SOA.',
            ]);
        }

        if (!self::isHitpayEnabled()) {
            $customer = [
                'name' => $payload['payor'] ?? data_get($billResult, 'data.client.name') ?? 'Bacolor Customer',
                'email' => $payload['email'] ?? data_get($billResult, 'data.client.email') ?? 'srwdsystem2023@gmail.com',
                'contact' => $payload['contact'] ?? $payload['contact_no'] ?? data_get($billResult, 'data.client.contact_no'),
                'account_no' => $payload['account_no'] ?? data_get($billResult, 'data.client.account_no'),
            ];

            $checkout = $this->novuPayCheckoutService->startCheckout(
                $reference_no,
                $billData ?? [],
                $customer
            );

            if (!$checkout['ok'] || empty($checkout['checkout_url'])) {
                return redirect()->back()->with('alert', [
                    'status' => 'error',
                    'message' => $checkout['error'] ?? 'Failed to initiate NovuPay checkout.',
                ]);
            }

            return redirect()->away((string) $checkout['checkout_url']);
        }

        // 🔹 Call your existing helper method
        $hitpayData = $this->createHitpayPaymentRequest($reference_no, $payload);

        // 🔹 Handle error from HitPay
        if (!$hitpayData || empty($hitpayData['url'])) {
            return redirect()->back()->with('alert', [
                'status' => 'error',
                'message' => 'Failed to generate HitPay payment request.',
            ]);
        }

        if (!empty($hitpayData['already_paid'])) {
            return redirect()->back()->with('alert', [
                'status' => 'success',
                'message' => 'This bill has already been paid. No further online payment is required.',
                'redirect' => $hitpayData['url'],
            ]);
        }

        // 🔹 Update Bill record (optional, if you want to track the HitPay ID)
        $bill = \App\Models\Bill::where('reference_no', $reference_no)->first();
        if ($bill) {
            $bill->update([
                'payment_method' => 'online',
                'initiated_at' => now(),
                'hitpay_reference' => $hitpayData['reference'] ?? $hitpayData['reference_number'] ?? null,
                'hitpay_payment_id' => $hitpayData['id'] ?? null,
            ]);
        }

        // 🔹 Redirect with success message + payment link
        return redirect()->back()->with('alert', [
            'status' => 'success',
            'payment_request' => true,
            'redirect' => $hitpayData['url'],
        ]);

        if (!empty($result['already_paid']) && !empty($result['complete_url'])) {
            return redirect()->away($result['complete_url']);
        }

        if (empty($result['ok']) || empty($result['checkout_url'])) {
            return redirect()->back()->with('alert', [
                'status' => 'error',
                'message' => $result['message'] ?? 'Failed to generate NovuPay checkout.',
            ]);
        }

        return redirect()->away($result['checkout_url']);
    }



    /**
     * Create or reuse a HitPay payment request for a Sta. Rita bill.
     *
     * @param string $reference_no
     * @param array $payload
     * @return array<string, mixed>|null
     */
    public function createHitpayPaymentRequest(string $reference_no, array $payload): ?array
    {
        if (!self::isHitpayEnabled()) {
            \Log::info('HitPay request skipped: HITPAY_ENABLED=false', [
                'reference_no' => $reference_no,
            ]);

            return null;
        }

        try {
            $existingBill = Bill::where('reference_no', $reference_no)->first();

            $result = $this->getBill($reference_no, $payload, false);

            if (isset($result['error'])) {
                \Log::error('HitPay error: ' . $result['error']);
                return null;
            }

            $billData = $result['data']['current_bill'] ?? null;
            // dd($billData);
            if (!$billData) {
                \Log::error('Missing bill data for HitPay', ['reference_no' => $reference_no]);
                return null;
            }

            if (self::isSoaQrVoided($billData)) {
                \Log::info('HitPay request skipped: bill past due date (void mode)', ['reference_no' => $reference_no]);
                return null;
            }

            if (!empty($billData['isPaid']) || ($existingBill && $existingBill->isPaid)) {
                $completedId = $billData['hitpay_payment_id']
                    ?? $billData['hitpay_reference']
                    ?? $existingBill?->hitpay_payment_id
                    ?? $existingBill?->hitpay_reference
                    ?? null;

                \Log::info('HitPay request skipped: bill already paid', [
                    'reference_no' => $reference_no,
                    'hitpay_id' => $completedId,
                ]);

                if ($completedId) {
                    return [
                        'id' => $completedId,
                        'url' => self::buildHitpayCompletedUrl($completedId),
                        'reference' => $existingBill?->hitpay_reference ?? $completedId,
                        'reference_number' => $existingBill?->hitpay_reference ?? $completedId,
                        'already_paid' => true,
                    ];
                }

                return null;
            }

            $days_before_due = 15;
            if (!empty($billData['due_date'])) {
                try {
                    $billDueEnd = Carbon::parse($billData['due_date'])->timezone('Asia/Manila')->endOfDay();
                } catch (\Exception $e) {
                    $billDueEnd = Carbon::now('Asia/Manila')->addDays($days_before_due)->endOfDay();
                }
            } else {
                $billDueEnd = Carbon::now('Asia/Manila')->addDays($days_before_due)->endOfDay();
            }
            // HitPay requires expiry strictly after now; due-date-today / past-due need extension.
            $minExpiry = Carbon::now('Asia/Manila')->addDay()->endOfDay();
            $due_date = ($billDueEnd->greaterThan($minExpiry) ? $billDueEnd : $minExpiry)
                ->format('Y-m-d H:i:s');


            // dd($billData);
            $rateCode = $result['data']['client']['rate_code'] ?? null;
            $amount = self::resolveOnlinePayableAmount($billData);

            if (self::isPastDue($billData)) {
                \Log::info('HitPay: past-due payable amount (penalty mode)', [
                    'reference_no' => $reference_no,
                    'amount' => $amount,
                    'due_date' => $billData['due_date'] ?? null,
                ]);
            }

            // dd($amount, $discount);

            $payor = $result['data']['client']['name'] ?? ($payload['payor'] ?? 'Bacolor Customer');
            $email = $result['data']['client']['email'] ?? ($payload['email'] ?? 'srwdsystem2023@gmail.com');
            $account_no = $result['data']['client']['account_no'] ?? ($payload['account_no'] ?? '000000');

            // ⚙️ Default payment methods (include QRPH if allowed)
            // $paymentMethods = ["gcash","gcash_qr","qrph_netbank","upay_bayd","upay_ecpy","upay_instapay","upay_online","upay_pchc","upay_plwn","xpay_card"];
            $qrph_fee  = $amount <= 2000 ? 20 : ($amount * 0.01);
            $gcash_fee = $amount * 0.023;

            $novupay_fee = 25;
            if(Str::contains($rateCode, '12')){
                $novupay_fee = 10;
            }

            // Select fee based on amount
            if ($amount < 800) {
                $selected_fee = $gcash_fee;
                $paymentMethods = ['gcash'];
            } else {
                $selected_fee = $qrph_fee;
                $paymentMethods = ['qrph_netbank', 'upay_online'];
            }

            $hitpay_fee = round($selected_fee, 1);
            $additional_service_fee = $hitpay_fee + $novupay_fee;

            $final_amount = round($amount + $additional_service_fee, 2);
            if ($existingBill && !empty($existingBill->hitpay_payment_id)) {
                $existingRequest = $this->fetchHitpayPaymentRequest((string) $existingBill->hitpay_payment_id);

                if ($existingRequest && $this->canReuseHitpayRequest($existingRequest, $final_amount)) {
                    return [
                        'id' => $existingBill->hitpay_payment_id,
                        'url' => self::buildHitpayCheckoutUrl($existingBill->hitpay_payment_id),
                        'reference' => $existingBill->hitpay_reference,
                        'reference_number' => $existingBill->hitpay_reference,
                    ];
                }

                $this->deleteHitpayPaymentRequest($existingBill);
                $existingBill->update([
                    'hitpay_reference' => null,
                    'hitpay_payment_id' => null,
                    'initiated_at' => null,
                ]);
            }
            // 🧾 Purpose formatting
            $purpose = "Amount Due: PHP {$amount}\nConvenience Fee: PHP {$additional_service_fee}\nAccount #: {$account_no}";

            $hitpayPayload = [
                'amount' => $final_amount,
                'currency' => 'PHP',
                'email' => $email,
                'purpose' => $purpose,
                'reference_number' => $reference_no,
                'redirect_url' => env('HITPAY_REDIRECT_URL'),
                'webhook' => env('HITPAY_WEBHOOK_URL'),
                'send_email' => true,
                'send_sms' => true,
                'name' => $payor,
                'add_admin_fee' => true,
                'admin_fee' => '15.00',
                'payment_methods' => array_values($paymentMethods),
                'expiry_date' => $due_date,
            ];

            // dd($hitpayPayload);

            $response = \Http::withHeaders([
                'X-BUSINESS-API-KEY' => env('HITPAY_API_KEY'),
            ])->post(env('HITPAY_API_URL') . '/payment-requests', $hitpayPayload);

            // dd($response->body());
            if ($response->failed()) {
                \Log::error('HitPay API request failed', ['body' => $response->body()]);
                return null;
            }

            $data = $response->json();
            if ($existingBill) {
                $existingBill->update([
                    'hitpay_reference' => $data['reference'] ?? $data['reference_number'] ?? null,
                    'hitpay_payment_id' => $data['id'] ?? null,
                    'initiated_at' => now(),
                ]);
            }
            // dd($data);
            return [
                'id' => $data['id'] ?? null,
                'url' => $data['url'] ?? null,
                'reference' => $data['reference'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
            ];
        } catch (\Exception $e) {
            \Log::error('createHitpayPaymentRequest exception: ' . $e->getMessage());
            return null;
        }
    }




    private function fetchHitpayPaymentRequest(string $paymentRequestId): ?array
    {
        try {
            $response = \Http::withHeaders([
                'X-BUSINESS-API-KEY' => env('HITPAY_API_KEY'),
            ])->get(env('HITPAY_API_URL') . "/payment-requests/{$paymentRequestId}");

            if ($response->failed()) {
                return null;
            }

            return $response->json();
        } catch (\Throwable $e) {
            \Log::warning('Failed to fetch HitPay request for reuse check', [
                'payment_request_id' => $paymentRequestId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function canReuseHitpayRequest(array $existingRequest, float $expectedAmount): bool
    {
        $status = strtolower((string) ($existingRequest['status'] ?? ''));
        $nonReusableStatuses = ['completed', 'succeeded', 'success', 'cancelled', 'canceled', 'expired', 'failed'];
        if (in_array($status, $nonReusableStatuses, true)) {
            return false;
        }

        $existingAmount = round((float) ($existingRequest['amount'] ?? 0), 2);
        return abs($existingAmount - round($expectedAmount, 2)) < 0.01;
    }

    public function handleRedirect(Request $request)
    {
        \Log::info('HitPay redirect received in PaymentController', $request->all());

        $status = strtolower($request->query('status'));
        $hitpay_reference = $request->query('reference');

        if (!$hitpay_reference || !$status) {
            abort(404, 'Invalid payment reference.');
        }

        // ✅ Step 1: If already paid locally (walk-in), show paid receipt
        // HitPay redirect sends payment-request ID (UUID) as "reference" – match by hitpay_reference, reference_no, or hitpay_payment_id
        $localBill = \App\Models\Bill::where('hitpay_reference', $hitpay_reference)
            ->orWhere('reference_no', $hitpay_reference)
            ->orWhere('hitpay_payment_id', $hitpay_reference)
            ->first();

        if ($localBill && $localBill->isPaid) {
            return view('payments.status', [
                'payload' => [
                    'title' => 'Payment Successful',
                    'message' => 'Payment was already marked as paid.',
                    'reference_no' => $localBill->reference_no ?? $hitpay_reference,
                    'status' => 'paid',
                    'amount' => number_format((float) ($localBill->amount_paid ?? $localBill->amount ?? 0), 2),
                    'date_paid' => $localBill->date_paid ?? now()->format('M d, Y H:i:s'),
                    'payment_id' => $localBill->hitpay_payment_id
                        ?? $localBill->payment_id
                        ?? null,
                ]
            ]);
        }

        // ✅ Step 2: Verify payment details with HitPay
        $response = \Http::withHeaders([
            'X-BUSINESS-API-KEY' => env('HITPAY_API_KEY'),
        ])->get(env('HITPAY_API_URL') . "/payment-requests/{$hitpay_reference}");

        if ($response->failed()) {
            \Log::error('HitPay verify API failed', ['reference' => $hitpay_reference]);
            return view('payments.status', [
                'payload' => [
                    'title' => 'Payment Verification Failed',
                    'message' => 'Unable to verify payment from HitPay.',
                    'reference_no' => $hitpay_reference,
                    'status' => 'failed',
                    'amount' => '0.00',
                    'date_paid' => now()->format('M d, Y h:i A'),
                ]
            ]);
        }

        $payment = $response->json();
        \Log::info('HitPay verified payment', $payment);

        $status = $this->resolveHitpayStatus($payment, $status);
        $reference_number = $payment['reference_number'] ?? null;
        $amount = $this->parseHitpayAmount($payment['amount'] ?? 0);
        $paymentId = $payment['payment_id'] ?? $payment['id'] ?? null;

        // ✅ Step 2: Find bill (redirect "reference" is payment-request ID; also match by our reference_number from API response)
        $bill = \App\Models\Bill::where('hitpay_reference', $hitpay_reference)
            ->orWhere('hitpay_payment_id', $hitpay_reference)
            ->orWhere('reference_no', $reference_number)
            ->first();

        $payor = $this->resolvePayorFromHitpayPayload($payment, $bill);

        $days_before_due = 15;
        $due_date = !empty($bill['due_date'])
            ? Carbon::parse($bill['due_date'])->format('M d, Y H:i:s')
            : Carbon::now()->addDays($days_before_due)->format('M d, Y H:i:s');


        if (!$bill) {
            \Log::warning("HitPay verify: Bill not found for {$hitpay_reference}");
            return view('payments.status', [
                'payload' => [
                    'title' => 'Bill Not Found',
                    'message' => 'Payment verified, but no matching bill found.',
                    'reference_no' => $hitpay_reference,
                    'status' => 'error',
                    'amount' => $amount,
                    'date_paid' => now()->format('M d, Y h:i A'),
                ]
            ]);
        }

        // ✅ Step 3: Mark bill as paid if successful
        if (in_array($status, ['completed', 'succeeded', 'success'], true)) {
            $this->billSettlementService->settlePaidBillChain(
                $bill,
                [
                    'amount_paid' => $amount > 0 ? $amount : null,
                    'payor_name' => $payor,
                    'date_paid' => now(),
                    'payment_method' => 'online',
                ],
                [
                    'payor_name' => $payor,
                    'date_paid' => now(),
                    'payment_method' => 'online',
                ],
                true
            );
            \Log::info('HitPay redirect: bill marked as paid', [
                'bill_id' => $bill->id,
                'reference_no' => $bill->reference_no,
                'hitpay_reference' => $hitpay_reference,
                'amount' => $amount,
            ]);

            return view('payments.status', [
                'payload' => [
                    'title' => 'Payment Successful',
                    'message' => 'Your payment was verified and marked as paid.',
                    'reference_no' => $bill->reference_no,
                    'status' => $status,
                    'amount' => number_format($amount, 2),
                    'date_paid' => now()->format('M d, Y H:i:s'),
                    'payment_id' => $paymentId ?? uniqid('PAY-'),
                ]
            ]);
        } elseif ($status === 'pending' && !$bill->isPaid) {
            $pendingUpdate = [
                'isPaid' => 0,
            ];
            if (empty($bill->hitpay_reference)) {
                $pendingUpdate['hitpay_reference'] = $hitpay_reference;
            }
            if (!empty($paymentId) && empty($bill->hitpay_payment_id)) {
                $pendingUpdate['hitpay_payment_id'] = $paymentId;
            }
            if (empty($bill->initiated_at)) {
                $pendingUpdate['initiated_at'] = now();
            }
            if (empty($bill->payment_method)) {
                $pendingUpdate['payment_method'] = 'online';
            }
            $bill->update($pendingUpdate);
        }

        // ❌ Step 4: Failed or canceled
        return view('payments.status', [
            'payload' => [
                'title' => 'Payment Failed',
                'message' => 'Your payment was not completed or was canceled.',
                'reference_no' => $bill->reference_no,
                'status' => $status,
                'amount' => number_format($amount, 2),
                'date_paid' => now()->format('M d, Y H:i:s'),
                'payment_id' => $payment['id'] ?? uniqid('PAY-'),
                'expires_at' => $due_date ?? null,
            ]
        ]);
    }

    private function deleteHitpayPaymentRequest(Bill $bill): void
    {
        $paymentRequestId = $bill->hitpay_payment_id ?? null;
        if (empty($paymentRequestId)) {
            \Log::info('HitPay delete skipped (missing hitpay_payment_id)', [
                'bill_id' => $bill->id,
                'reference_no' => $bill->reference_no ?? null,
                'hitpay_reference' => $bill->hitpay_reference ?? null,
            ]);
            return;
        }

        try {
            $response = \Http::withHeaders([
                'X-BUSINESS-API-KEY' => env('HITPAY_API_KEY'),
            ])->delete(env('HITPAY_API_URL') . "/payment-requests/{$paymentRequestId}");

            if ($response->failed()) {
                \Log::warning('HitPay delete payment request failed', [
                    'bill_id' => $bill->id,
                    'hitpay_payment_id' => $paymentRequestId,
                    'body' => $response->body(),
                ]);
            } else {
                \Log::info('HitPay payment request deleted', [
                    'bill_id' => $bill->id,
                    'hitpay_payment_id' => $paymentRequestId,
                ]);
            }
        } catch (\Exception $e) {
            \Log::error('HitPay delete payment request error: ' . $e->getMessage(), [
                'bill_id' => $bill->id,
                'hitpay_payment_id' => $paymentRequestId,
            ]);
        }
    }

    public static function buildHitpayCompletedUrl(?string $paymentRequestId): ?string
    {
        if (empty($paymentRequestId)) {
            return null;
        }

        $slug = trim((string) env('HITPAY_BUSINESS_SLUG', ''));
        if ($slug !== '') {
            $slug = ltrim($slug, '@');
            return "https://securecheckout.hit-pay.com/payment-request/@{$slug}/{$paymentRequestId}/completed";
        }

        return "https://securecheckout.hit-pay.com/payment-request/{$paymentRequestId}/completed";
    }

    public static function buildHitpayCheckoutUrl(?string $paymentRequestId): ?string
    {
        if (empty($paymentRequestId)) {
            return null;
        }

        $slug = trim((string) env('HITPAY_BUSINESS_SLUG', ''));
        if ($slug !== '') {
            $slug = ltrim($slug, '@');
            return "https://securecheckout.hit-pay.com/payment-request/@{$slug}/{$paymentRequestId}/checkout";
        }

        return "https://securecheckout.hit-pay.com/payment-request/{$paymentRequestId}/checkout";
    }

    /**
     * HitPay webhook: update bill to paid when payment completes.
     * HitPay may send reference_number (our ref) or payment-request id – look up by both.
     */
    public function hitpayWebhook(Request $request)
    {
        $payload = $request->all();
        Log::info('HitPay Webhook received', $payload);

        $reference_number = $payload['reference_number'] ?? $payload['reference_no'] ?? null;
        $payment_request_id = $payload['payment_request_id'] ?? $payload['id'] ?? null;
        $payment_status = $this->resolveHitpayStatus($payload);
        $payment_amount = $this->parseHitpayAmount($payload['amount'] ?? 0);

        if (empty($reference_number) && empty($payment_request_id)) {
            Log::warning('HitPay webhook: missing reference_number and id');
            return response()->json(['status' => 'error', 'message' => 'Invalid payload'], 400);
        }

        $existingBill = Bill::query()
            ->with('reading')
            ->where(function ($q) use ($reference_number, $payment_request_id) {
                if (!empty($reference_number)) {
                    $q->where('reference_no', $reference_number)
                      ->orWhere('hitpay_reference', $reference_number)
                      ->orWhere('hitpay_payment_id', $reference_number);
                }
                if (!empty($payment_request_id)) {
                    $q->orWhere('hitpay_payment_id', $payment_request_id)
                      ->orWhere('hitpay_reference', $payment_request_id);
                }
            })
            ->orderBy('id')
            ->first();

        if (!$existingBill) {
            $nb = NovupayStaritaBill::query()
                ->where(function ($q) use ($reference_number, $payment_request_id) {
                    if (!empty($reference_number)) {
                        $q->where('reference_no', $reference_number)
                            ->orWhere('hitpay_reference', $reference_number);
                    }
                    if (!empty($payment_request_id)) {
                        $q->orWhere('hitpay_reference', $payment_request_id);
                    }
                })
                ->first();
            if ($nb) {
                $existingBill = $this->staritaNovupayBillService->resolveLocalBillForPayment($nb);
            }
        }

        if (!$existingBill) {
            Log::warning('HitPay webhook: bill not found', ['reference_number' => $reference_number, 'id' => $payment_request_id]);
            return response()->json(['status' => 'error', 'message' => 'Bill not found'], 404);
        }

        if ($existingBill->isPaid) {
            Log::info('HitPay webhook ignored; bill already paid', ['reference_no' => $existingBill->reference_no]);
            return response()->json(['status' => 'ignored', 'message' => 'Bill already paid'], 200);
        }

        $payor = $this->resolvePayorFromHitpayPayload($payload, $existingBill);

        if (!in_array($payment_status, ['completed', 'succeeded', 'success'], true)) {
            Log::info('HitPay webhook ignored; status not completed', ['status' => $payment_status]);
            return response()->json(['status' => 'ignored', 'message' => 'Payment not completed'], 200);
        }

        try {
            $this->billSettlementService->settlePaidBillChain(
                $existingBill,
                [
                    'amount_paid' => $payment_amount > 0 ? $payment_amount : null,
                    'payor_name' => $payor,
                    'date_paid' => now(),
                    'payment_method' => 'online',
                ],
                [
                    'payor_name' => $payor,
                    'date_paid' => now(),
                    'payment_method' => 'online',
                ],
                true
            );
            $existingBill->refresh();
            $this->staritaNovupayBillService->upsertFromLocalBill($existingBill);
            Log::info('HitPay webhook: bill marked as paid', [
                'bill_id' => $existingBill->id,
                'reference_no' => $existingBill->reference_no,
            ]);
            return response()->json(['status' => 'success', 'message' => 'Bill updated'], 200);
        } catch (\Exception $e) {
            Log::error('HitPay webhook exception: ' . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Server error'], 500);
        }
    }

    public function datatable($query) {
        return DataTables::of($query)
            ->addIndexColumn()
            ->editColumn('account_no', function($row) {
                return $row->reading->account_no ?? 'N/A';
            })
            ->editColumn('billing_period', function ($row) {
                return ($row->bill_period_from && $row->bill_period_to)
                    ? Carbon::parse($row->bill_period_from)->format('M d, Y') . ' TO ' . Carbon::parse($row->bill_period_to)->format('M d, Y')
                    : 'N/A';
            })
            ->editColumn('bill_date', function ($row) {
                return !empty($row->bill_period_to)
                    ? Carbon::parse($row->bill_period_to)->format('M d, Y')
                    : 'N/A';
            })
            ->editColumn('amount', function ($row) {
                return '₱' . number_format((float)($row->amount ?? 0), 2);
            })
            ->editColumn('due_date', function ($row) {
                return !empty($row->due_date)
                    ? Carbon::parse($row->due_date)->format('M d, Y')
                    : 'N/A';
            })
            ->editColumn('status', function ($row) {
                return $row->isPaid
                    ? '<div class="alert alert-primary mb-0 py-1 px-2 text-center">Paid</div>'
                    : '<div class="alert alert-danger mb-0 py-1 px-2 text-center">Unpaid</div>';
            })
            ->addColumn('actions', function ($row) {
                if(!$row->isPaid) {
                    return '
                    <div class="d-flex align-items-center gap-2">
                        <a href="' . route('payments.pay', ['reference_no' => $row->reference_no]) . '"
                            class="btn btn-primary text-white text-uppercase fw-bold">
                            <i class="bx bx-credit-card-alt" ></i>
                        </a>
                    </div>';
                } else {
                    return
                    '<div class="d-flex align-items-center gap-2">
                        <a target="_blank" href="' . route('reading.show', $row->reference_no) . '"
                            class="btn btn-primary text-white text-uppercase fw-bold"
                            id="show-btn" data-id="' . e($row->id) . '">
                            <i class="bx bx-receipt"></i>
                        </a>
                    </div>';
                }
            })
            ->rawColumns(['status', 'actions'])
            ->make(true);
    }

    private function resolvePayorFromHitpayPayload(array $payload, ?Bill $bill = null): ?string
    {
        $fromPayload = StaritaNovupayBillService::firstUsablePayor(
            $payload['customer']['name'] ?? null,
            $payload['name'] ?? null,
            $payload['customer_name'] ?? null,
            data_get($payload, 'payments.0.customer.name'),
            data_get($payload, 'payments.0.name')
        );
        if ($fromPayload) {
            return $fromPayload;
        }

        if ($bill) {
            $bill->loadMissing('reading.concessionaire.user');
            $fromBill = StaritaNovupayBillService::firstUsablePayor(
                $bill->payor_name ?? null,
                optional(optional(optional($bill->reading)->concessionaire)->user)->name
            );
            if ($fromBill) {
                return $fromBill;
            }
        }

        return null;
    }

    private function parseHitpayAmount($value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_numeric($value)) {
            return round((float) $value, 2);
        }

        $normalized = preg_replace('/[^0-9.\-]/', '', (string) $value);

        return round((float) ($normalized !== '' ? $normalized : 0), 2);
    }

    /**
     * HitPay may return top-level status "pending" while payments[] is already succeeded.
     */
    private function resolveHitpayStatus(array $payment, ?string $fallbackStatus = null): string
    {
        $payments = $payment['payments'] ?? [];
        if (is_array($payments)) {
            foreach ($payments as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $entryStatus = strtolower((string) ($entry['status'] ?? ''));
                if (in_array($entryStatus, ['completed', 'succeeded', 'success'], true)) {
                    return 'completed';
                }
            }
        }

        $status = strtolower((string) ($payment['status'] ?? $fallbackStatus ?? ''));
        $pendingStatuses = ['pending', 'processing', 'open', 'initiated'];

        return in_array($status, $pendingStatuses, true) ? 'pending' : $status;
    }

    public function applicationFees(Request $request)
    {
        $status = $request->status ?? 'unpaid';

        if (!in_array($status, ['unpaid', 'paid'], true)) {
            return redirect()->route('payments.application-fees.index', ['status' => 'unpaid']);
        }

        $entries = $request->entries ?? 10;
        $search  = trim($request->search ?? '');

        $query = ServiceApplication::query()->with('user');

        if ($status === 'paid') {
            $query->where('application_fee_status', 'paid');
        } else {
            $query->where('application_fee_status', '!=', 'paid');
        }

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('application_no', 'like', "%{$search}%")
                ->orWhere('applicant_name', 'like', "%{$search}%")
                ->orWhereHas('user', function ($uq) use ($search) {
                    $uq->where('name', 'like', "%{$search}%");
                });
            });
        }

        $data = $query->orderByDesc('created_at')->paginate($entries)->withQueryString();

        return view('payments.application-fees', compact('data', 'entries', 'status'))
            ->with('toSearch', $search);
    }

    public function payApplicationFee(Request $request, ServiceApplication $application)
    {
        if ($request->getMethod() === 'POST') {
            $request->validate([
                'payment_amount' => 'required|numeric|gte:' . (float) $application->application_fee_amount,
            ], [
                'payment_amount.gte' => 'Payment must cover the full application fee of PHP '
                    . number_format((float) $application->application_fee_amount, 2),
            ]);

            $application->update([
                'application_fee_status' => 'paid',
            ]);

            return redirect()
                ->route('payments.application-fees.index')
                ->with('alert', [
                    'status' => 'success',
                    'message' => 'Application fee for ' . $application->applicant_name . ' marked as paid.',
                ]);
        }

        if ($application->application_fee_status === 'paid') {
            return redirect()
                ->route('payments.application-fees.index', ['status' => 'paid'])
                ->with('alert', [
                    'status' => 'error',
                    'message' => 'This application fee has already been paid.',
                ]);
        }

        return view('payments.pay-application-fee', compact('application'));
    }

}
