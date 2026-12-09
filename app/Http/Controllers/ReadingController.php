<?php

namespace App\Http\Controllers;

use App\Services\PaymentBreakdownService;
use App\Models\PaymentServiceFee;
use App\Models\User;
use App\Models\Bill;
use App\Models\BillBreakdown;
use App\Models\Rates;
use App\Models\Reading;
use App\Services\AccountMailer;
use App\Services\GenerateService;
use App\Services\MeterService;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Facades\Log;
use App\Models\Zones; // make sure this is at the top
use App\Models\PaymentDiscount;
use App\Models\BillDiscount;
use App\Models\Discount;
use App\Models\DiscountType;
use App\Models\PaymentBreakdownPenalty;
use App\Models\PenaltyExemption;
use App\Models\InstallmentSchedule;
use App\Models\ReadingAdjustment;


class ReadingController extends Controller
{

    public $meterService;
    public $paymentBreakdownService;
    public $paymentServiceFee;
    public $generateService;
    public $isTesting = false;

    public function __construct(MeterService $meterService,
        PaymentBreakdownService $paymentBreakdownService,
        PaymentServiceFee $paymentServiceFee,
        GenerateService $generateService)
    {

        $this->middleware(function ($request, $next) {
            $method = $request->route()->getActionMethod();

            if (!in_array($method, ['show'])) {
                if (!Gate::any(['admin', 'technician', 'cashier'])) {
                    abort(403, 'Unauthorized');
                }
            }

            return $next($request);
        });

        $this->meterService = $meterService;
        $this->paymentBreakdownService = $paymentBreakdownService;
        $this->paymentServiceFee = $paymentServiceFee;
        $this->generateService = $generateService;

        $this->isTesting = env('IS_TEST_READING');
    }

    public function index(Request $request) {
    if ($request->ajax()) {
        $payload = $request->all();

        $user = auth()->user();
        if ($user->user_type === 'technician') {
            // zone_assigned = "2,3,5"
            $assignedZoneIds = explode(',', $user->zone_assigned);

            // Convert IDs to zone codes (e.g. 2 -> "021")
            $assignedZones = Zones::whereIn('id', $assignedZoneIds)->pluck('zone')->toArray();
            $payload['zones'] = $assignedZones;

            if (!empty($payload['zone']) && strtolower($payload['zone']) !== 'all') {
                if (in_array($payload['zone'], $assignedZones)) {
                    $payload['zones'] = [$payload['zone']];
                } else {
                    $payload['zones'] = [];
                }
            }
        }


        if (isset($payload['isGetPrevious']) && $payload['isGetPrevious'] == true) {
            try {
                $response = !empty($payload['is_missing_reading']) && !empty($payload['reading_month'])
                    ? $this->meterService->getPreviousReadingBefore($payload['account_no'], $payload['reading_month'])
                    : $this->meterService->getPreviousReading($payload['account_no']);
                return response()->json($response);
            } catch (\Exception $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unable to get previous reading.'
                ], 500);
            }
        }

        if (isset($payload['isGetPrevious']) && $payload['isGetPrevious'] == true) {
            try {
                $response = $this->meterService->getPreviousReading(
                    $payload['account_no']
                );
                return response()->json($response);

            } catch (\Exception $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unable to get previous reading.'
                ], 500);
            }
        }

        if(isset($payload['isReRead']) && $payload['isReRead'] == 'true') {
            $response = $this->meterService->getReRead($payload['reference_no']);
            return response()->json($response);
        }

        if(isset($payload['isGetRecentReading']) && $payload['isGetRecentReading'] == true) {
            $response = session('recent_reading') ?? null;
            return response()->json($response);
        }

        if(isset($payload['isGetReadUnread']) && $payload['isGetReadUnread'] == true) {
            $response = $this->meterService->getReadUnread($payload['targetDate']);
            return response()->json($response);
        }

        $response = $this->meterService->filterAccount($payload);
        return response()->json($response);
        }

        $isReRead = !empty($request->input('re-read')) && !empty($request->input('reference_no')) ? true : false;
        $reference_no = $request->input('reference_no') ?? null;

        if ($isReRead) {
            $bill = $this->meterService->getBill($reference_no);
            if (isset($bill['status']) && $bill['status'] == 'error') {
                return redirect()->route('reading.index');
            }
        }

        $user = auth()->user();

        if ($user->user_type === 'technician') {
            if (empty($user->zone_assigned)) {
                // Treat as admin if no zones assigned
                $zones = Zones::all();
                $showAllOption = true;
            } else {
                $assignedZoneIds = explode(',', $user->zone_assigned);
                $zones = Zones::whereIn('id', $assignedZoneIds)->get();
                $showAllOption = false;
            }
        } else {
            $zones = Zones::all();
            $showAllOption = true;
        }


        return view('reading.index', [
            'isReRead' => $isReRead,
            'reference_no' => $reference_no,
            'zones' => $zones,
            'showAllOption' => $showAllOption,
        ]);

    }


    public function show(string $reference_no)
    {
        $data = $this->meterService::getBill($reference_no);

        if (isset($data['status']) && $data['status'] == 'error') {
            if (empty($data['client']['account_no'])) {
                return redirect()->back()->with('alert', [
                    'status' => 'error',
                    'message' => 'No concessionaire found'
                ]);
            }

            return redirect()->route('reading.index')->with('alert', [
                'status' => 'error',
                'message' => 'Bill Not Found'
            ]);
        }

        // Get base amount from bill
        $amount = (float)($data['current_bill']['amount'] ?? 0);
        $discount = (float)($data['current_bill']['discount'] ?? 0);

        // Get today's penalty config
        $currentDay = now()->day;

        $penaltyEntry = \App\Models\PaymentBreakdownPenalty::where('due_from', '<', $currentDay)
            ->where('due_to', '>', $currentDay)
            ->first();

        $assumed_penalty = 0;

        if ($penaltyEntry) {
            $penaltyBase = $amount - $discount;

            if ($penaltyEntry->amount_type === 'percentage') {
                $assumed_penalty = $penaltyBase * floatval($penaltyEntry->amount);
            } elseif ($penaltyEntry->amount_type === 'fixed') {
                $assumed_penalty = floatval($penaltyEntry->amount);
            }
        } else {
            // fallback penalty if no match
            $assumed_penalty = $amount * 0.15;
        }

        $assumed_amount_after_due = $amount + $assumed_penalty;

        // Append to data array for Blade
        $data['current_bill']['assumed_penalty'] = $assumed_penalty;
        $data['current_bill']['assumed_amount_after_due'] = $assumed_amount_after_due;

        // 💰 Add service fees (same as pay())
        $hitpay_fee = 20;
        $novupay_fee = 10;
        $additional_service_fee = $hitpay_fee + $novupay_fee;

        $final_amount = $amount + $additional_service_fee;
        $final_amount_with_penalty = $assumed_amount_after_due + $additional_service_fee;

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


        $billData = $data['current_bill'] ?? [];
        $paymentController = app(\App\Http\Controllers\PaymentController::class);
        $qrResolved = $paymentController->resolveSoaPaymentQrUrl($reference_no, $billData, $paymentPayload);
        $url = $qrResolved['url'];

        if (!empty($qrResolved['hitpay']) && !empty($billData['id'])) {
            $bill = \App\Models\Bill::find($billData['id']);
            if ($bill) {
                $hitpayData = $qrResolved['hitpay'];
                $bill->update([
                    'initiated_at' => now(),
                    'hitpay_reference' => $hitpayData['reference'] ?? $hitpayData['reference_number'] ?? null,
                    'hitpay_payment_id' => $hitpayData['id'] ?? null,
                ]);
            }
        }

        $qr_code = $this->generateService::qr_code($url, 80);

        $isReRead = [
            'status' => $data['current_bill']['reading']['isReRead'] ?? false,
            'reference_no' => $data['current_bill']['reading']['reread_reference_no'] ?? null,
        ];

        return view('reading.show', compact('data', 'isReRead', 'reference_no', 'qr_code'));
    }

    public function orShow(string $reference_no)
    {
        // dd('HERE', auth()->user()->role);

        $data = $this->meterService::getBill($reference_no);

        if (isset($data['status']) && $data['status'] == 'error') {
            if (empty($data['client']['account_no'])) {
                return redirect()->back()->with('alert', [
                    'status' => 'error',
                    'message' => 'No concessionaire found'
                ]);
            }

            return redirect()->route('reading.index')->with('alert', [
                'status' => 'error',
                'message' => 'Bill Not Found'
            ]);
        }

        // Get base amount from bill
        $amount = (float)($data['current_bill']['amount'] ?? 0);
        $discount = (float)($data['current_bill']['discount'] ?? 0);

        // Get today's penalty config
        $currentDay = now()->day;

        $penaltyEntry = \App\Models\PaymentBreakdownPenalty::where('due_from', '<', $currentDay)
            ->where('due_to', '>', $currentDay)
            ->first();

        $assumed_penalty = 0;

        if ($penaltyEntry) {
            $penaltyBase = $amount - $discount;

            if ($penaltyEntry->amount_type === 'percentage') {
                $assumed_penalty = $penaltyBase * floatval($penaltyEntry->amount);
            } elseif ($penaltyEntry->amount_type === 'fixed') {
                $assumed_penalty = floatval($penaltyEntry->amount);
            }
        } else {
            // fallback penalty if no match
            $assumed_penalty = $amount * 0.15;
        }

        $assumed_amount_after_due = $amount + $assumed_penalty;

        // Append to data array for Blade
        $data['current_bill']['assumed_penalty'] = $assumed_penalty;
        $data['current_bill']['assumed_amount_after_due'] = $assumed_amount_after_due;

        // 💰 Add service fees (same as pay())
        $hitpay_fee = 20;
        $novupay_fee = 10;
        $additional_service_fee = $hitpay_fee + $novupay_fee;

        $final_amount = $amount + $additional_service_fee;
        $final_amount_with_penalty = $assumed_amount_after_due + $additional_service_fee;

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


        $billData = $data['current_bill'] ?? [];
        $paymentController = app(\App\Http\Controllers\PaymentController::class);
        $qrResolved = $paymentController->resolveSoaPaymentQrUrl($reference_no, $billData, $paymentPayload);
        $url = $qrResolved['url'];

        if (!empty($qrResolved['hitpay']) && !empty($billData['id'])) {
            $bill = \App\Models\Bill::find($billData['id']);
            if ($bill) {
                $hitpayData = $qrResolved['hitpay'];
                $bill->update([
                    'initiated_at' => now(),
                    'hitpay_reference' => $hitpayData['reference'] ?? $hitpayData['reference_number'] ?? null,
                    'hitpay_payment_id' => $hitpayData['id'] ?? null,
                ]);
            }
        }

        $qr_code = $this->generateService::qr_code($url, 80);

        $isReRead = [
            'status' => $data['current_bill']['reading']['isReRead'] ?? false,
            'reference_no' => $data['current_bill']['reading']['reread_reference_no'] ?? null,
        ];

        return view('reading.orshow', compact('data', 'isReRead', 'reference_no', 'qr_code'));
    }



    public function report(Request $request)
    {
        $zone     = $request->zone ?? 'all';
        $entries  = $request->entries ?? 10;
        $toSearch = trim($request->search ?? '');
        $date     = $request->date ?? $this->meterService->getLatestReadingMonth();
        $user     = auth()->user();

        $month = \Carbon\Carbon::parse($date)->month;
        $year  = \Carbon\Carbon::parse($date)->year;

        $assignedZones = [];

        if ($user->user_type === 'technician' && !empty($user->zone_assigned)) {
            $assignedZoneIds = explode(',', $user->zone_assigned);
            $assignedZones = Zones::whereIn('id', $assignedZoneIds)
                ->pluck('zone')
                ->toArray();
        }

        $zonesRaw = DB::table('concessioner_accounts')
            ->when(!empty($assignedZones), fn($q) =>
                $q->whereIn('zone', $assignedZones)
            )
            ->select('zone', DB::raw('COUNT(*) as total_accounts'))
            ->groupBy('zone')
            ->get();

        $readingsPerZone = DB::table('readings')
            ->join('bill', 'bill.reading_id', '=', 'readings.id')
            ->join('concessioner_accounts', 'readings.account_no', '=', 'concessioner_accounts.account_no')
            ->whereMonth('bill.bill_period_to', $month)
            ->whereYear('bill.bill_period_to', $year)
            ->when(!empty($assignedZones), fn($q) =>
                $q->whereIn('concessioner_accounts.zone', $assignedZones)
            )
            ->select('concessioner_accounts.zone', DB::raw('COUNT(*) as read_count'))
            ->groupBy('concessioner_accounts.zone')
            ->pluck('read_count', 'zone');

        $zoneAreas = DB::table('zones')->pluck('area', 'zone');

        $zones = $zonesRaw->map(function ($z) use ($readingsPerZone, $zoneAreas) {
            $z->read_count = $readingsPerZone[$z->zone] ?? 0;
            $z->area       = $zoneAreas[$z->zone] ?? 'Unknown';
            return $z;
        })->values();

        $tokens = $toSearch ? preg_split('/\s+/', $toSearch) : [];

        $accountsQuery = \App\Models\ConcessionerAccount::query();

        if (!empty($assignedZones)) {
            $accountsQuery->whereIn('zone', $assignedZones);
        }

        if ($zone !== 'all') {
            $accountsQuery->where('zone', $zone);
        }

        if (!empty($toSearch)) {
            $accountsQuery->where(function ($q) use ($toSearch, $tokens) {

                $q->where('account_no', 'like', "%{$toSearch}%")
                ->orWhereHas('user', function ($uq) use ($tokens) {
                    foreach ($tokens as $token) {
                        $uq->where('name', 'like', "%{$token}%");
                    }
                });
            });
        }

        $accountNos = $accountsQuery->pluck('account_no');

        $query = Reading::with(['bill', 'concessionaire.user'])
            ->whereHas('bill', function ($q) use ($month, $year) {
                $q->whereMonth('bill_period_to', $month)
                    ->whereYear('bill_period_to', $year);
            });

        if ($accountNos->isNotEmpty()) {
            $query->whereIn('account_no', $accountNos);
        } else {
            $query->whereRaw('1 = 0');
        }

        $data = $query
            ->orderByDesc('created_at')
            ->paginate($entries);

        if ($request->ajax()) {
            return response()->json([
                'data' => $data->items(),
                'zones' => $zones,
                'pagination' => [
                    'current_page' => $data->currentPage(),
                    'last_page'    => $data->lastPage(),
                    'per_page'     => $data->perPage(),
                    'total'        => $data->total(),
                    'next_page_url'=> $data->nextPageUrl(),
                    'prev_page_url'=> $data->previousPageUrl(),
                ],
            ]);
        }

        return view('reading.report', compact(
            'data',
            'entries',
            'zones',
            'zone',
            'date',
            'toSearch'
        ));
    }


    public function store(Request $request) {

        $payload = $request->all();
        if(isset($payload['isClearRecent']) && $payload['isClearRecent'] == true) {
            session()->forget('recent_reading');
            return response()->json([
                'status' => 'success',
                'message' => 'recent reading cleared'
            ]);
        }

        $validator = Validator::make($payload, [
        'reading_month' => [
            'nullable',
            'date',
            function ($attribute, $value, $fail) {
                if (!empty(request('is_missing_reading')) && empty($value)) {
                    return $fail('Reading month is required.');
                }
            }
        ],
        'account_no' => [
            'required',
            function ($attribute, $value, $fail) {
                if (!DB::table('concessioner_accounts')->where('account_no', $value)->exists()) {
                    $fail('The meter no. or account no. does not exist.');
                }
            },
        ],
        'previous_reading' => 'required|integer|min:0',
        'present_reading' => 'required|integer|min:0',
        'is_high_consumption' => 'required|in:yes,no',
        'isReRead' => 'required|in:true,false',
        'reference_no' => [
            'nullable',
            function ($attribute, $value, $fail) use ($payload) {
                if (!empty($payload['from_offline']) && !str_starts_with($value, 'NST-SRWD')) {
                    $fail('Invalid offline reference format.');
                }
            },
        ],
        'high_consumption_note' => 'nullable|string|max:255',
        'is_missing_reading' => 'nullable|boolean',
        'missing_reading_reason' => filter_var($payload['is_missing_reading'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ? 'required|string|max:1000'
            : 'nullable',
        'missing_bill_period_from' => 'required_if:is_missing_reading,true|date',
        'missing_bill_period_to' => 'required_if:is_missing_reading,true|date',
        'missing_previous_unpaid' => 'required_if:is_missing_reading,true|numeric|min:0',
        'missing_basic_charge' => 'required_if:is_missing_reading,true|numeric|min:0',
        'missing_total' => 'nullable|numeric|min:0',
        'missing_discount' => 'required_if:is_missing_reading,true|numeric|min:0',
        'missing_penalty' => 'nullable|numeric|min:0',
        'missing_amount' => 'nullable|numeric|min:0',
        'missing_amount_after_due' => 'nullable|numeric|min:0',
        'missing_amount_paid' => 'required_if:is_missing_reading,true|numeric|min:0',
        'missing_change' => 'required_if:is_missing_reading,true|numeric|min:0',
        'missing_partial_payment' => 'required_if:is_missing_reading,true|numeric|min:0',
        'missing_advances' => 'required_if:is_missing_reading,true|numeric|min:0',
        'missing_date_paid' => 'nullable|date',
        'missing_due_date' => 'required_if:is_missing_reading,true|date',
        'missing_is_paid' => 'required_if:is_missing_reading,true|boolean',
        'missing_is_partial' => 'required_if:is_missing_reading,true|boolean',
        'missing_is_change_for_advance' => 'required_if:is_missing_reading,true|boolean',
    ], [
        'missing_reading_reason.required_if' => 'Reason for adding the missing reading is required.',
        'missing_bill_period_from.required_if' => 'Bill From is required.',
        'missing_bill_period_to.required_if' => 'Bill To is required.',
        'missing_previous_unpaid.required_if' => 'Previous Unpaid is required.',
        'missing_basic_charge.required_if' => 'Basic Charge is required.',
        'missing_total.required_if' => 'Total is required.',
        'missing_discount.required_if' => 'Discount is required.',
        'missing_penalty.required_if' => 'Penalty is required.',
        'missing_amount.required_if' => 'Amount is required.',
        'missing_amount_after_due.required_if' => 'Amount After Due is required.',
        'missing_amount_paid.required_if' => 'Amount Paid is required.',
        'missing_change.required_if' => 'Change is required.',
        'missing_partial_payment.required_if' => 'Partial Payment is required.',
        'missing_advances.required_if' => 'Advances is required.',
        'missing_is_paid.required_if' => 'Is Paid is required.',
        'missing_is_partial.required_if' => 'Is Partial is required.',
        'missing_is_change_for_advance.required_if' => 'Change for Advance is required.',
        'missing_due_date.required_if' => 'Due Date is required.',
    ]);


    if ($validator->fails()) {
        return response()->json([
            'status' => 'error',
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors()
        ], 422);
    }

    try {
        if (!empty($payload['reading_month'])) {
            $parsed = null;
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $payload['reading_month'])) {
                $parsed = Carbon::createFromFormat('Y-m-d', $payload['reading_month']);
            } elseif (preg_match('/^\d{4}-\d{2}$/', $payload['reading_month'])) {
                $parsed = Carbon::createFromFormat('Y-m', $payload['reading_month'])->startOfMonth();
            }
            $date = $parsed ?: app(\App\Services\BillingPeriodService::class)->activePeriod();
        } else {
            $date = app(\App\Services\BillingPeriodService::class)->activePeriod();
        }
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Invalid reading month format.'
        ], 400);
    }

    $account_no = $payload['account_no'];
    $isReRead = $payload['isReRead'] === 'true' ? true : false;
    $isMissingReading = filter_var($payload['is_missing_reading'] ?? false, FILTER_VALIDATE_BOOLEAN);

    $account = $this->meterService->getAccount($account_no);
    if (!$account) {
        return response()->json([
            'status' => 'error',
            'message' => 'Account not found.',
        ], 404);
    }

    $zone = \App\Models\Zone::where('zone', $account->zone)->first();
    $readingDate = null;
    if ($zone) {
        $readingDate = \App\Models\ReadingDate::where('zone_id', $zone->id)
            ->where('is_active', 1)
            ->first();
    }

    if ($readingDate && empty($payload['reading_month'])) {
        $date = Carbon::parse($readingDate->bill_period_to);
    }

    $month = $date->month;
    $year = $date->year;

    if (!$isReRead) {
        $mergeDates = app(\App\Services\MergeBillReadingDatesService::class);
        $existing = $mergeDates->existingReadingForMergePeriod($account_no, $date);
        if ($existing) {
            return response()->json([
                'status' => 'error',
                'message' => "Reading already exists for {$date->format('F Y')}."
            ], 409);
        }
    }


    DB::beginTransaction();

    try {
        $account = $this->meterService->getAccount($account_no);

        $zone = \App\Models\Zone::where('zone', $account->zone)->first();

        $readingDate = null;

        if ($zone && !$isMissingReading) {
            $readingDate = \App\Models\ReadingDate::where('zone_id', $zone->id)
                ->where('is_active', 1)
                ->first();
        }

        $present_reading = $payload['present_reading'];
        $previous_reading = $payload['previous_reading'];
        $consumption = $present_reading - $previous_reading;

        if ($consumption < 0) {
            throw new \Exception('Present reading must be greater than or equal to previous reading.');
        }

        $propertyTypeId = DB::table('property_types')
            ->whereRaw("
                LOWER(REPLACE(REPLACE(name, '''', ''), '\"', '')) = ?
            ", [
                strtolower(str_replace(['"', "'"], '', $account->property_type))
            ])
            ->value('id');


        if (!$propertyTypeId) {
            return response()->json([
                'status' => 'error',
                'message' => "No property type found for '{$account->property_type}'."
            ], 400);
        }

        $referenceBefore = $payload['reference_no'] ?? null;
        $billExisted = $referenceBefore
            ? Bill::where('reference_no', $referenceBefore)->exists()
            : false;

        $computed = $this->meterService->create_breakdown([
            'account_no' => $account_no,
            'property_types_id' => $propertyTypeId,
            'present_reading' => $present_reading,
            'previous_reading' => $previous_reading,
            'consumption' => $consumption,
            'date' => $date,
            'is_high_consumption' => $payload['is_high_consumption'],
            'isReRead' => $isReRead,
            'reference_no' => $payload['reference_no'] ?? null,
            'is_missing_reading' => $isMissingReading,
            'force_zero_arrears' => $isMissingReading,
        ]);

        if ($computed['status'] !== 'success') {
            DB::rollBack();
            return response()->json($computed, 400);
        }

        $billData = $computed['bill'];
        $reference_no = $billData['reference_no'];
        $amount = $billData['amount'];

        if ($isMissingReading && !empty($billData['reading_id'])) {
            \App\Models\ReadingAdjustment::create([
                'reading_id' => $billData['reading_id'],
                'old_present_reading' => 0,
                'new_present_reading' => $present_reading,
                'old_consumption' => 0,
                'new_consumption' => $consumption,
                'reason' => $payload['missing_reading_reason'],
                'adjusted_by' => auth()->id(),
            ]);
        }

        $basicCharge = $computed['basic_charge'];
        $totalAmount = $computed['bill']['amount'];

        $remainingUnpaid = round(max((float) ($billData['previous_unpaid'] ?? 0), 0), 2);

        $installmentArrears = InstallmentSchedule::where('is_paid', false)
            ->whereHas('installment.bill.reading', function ($query) use ($payload) {
                $query->where('account_no', $payload['account_no']);
            })
            ->orderBy('month_no')
            ->value('amount') ?? 0;

        $installmentArrears = (float) $installmentArrears;

        // $partialPaymentTotal = PartialPayment::whereHas('reading.bill', function ($query) use ($payload) {
        //     $query->where('account_no', $payload['account_no'])
        //         ->where('isPaid', false);
        // })->sum('partial_payment');

        // $unpaidAmount = Bill::with('reading')
        //     ->where('isPaid', false)
        //     ->where('isInstallment', false)
        //     ->whereNotNull('amount')
        //     ->whereHas('reading', function ($query) use ($payload) {
        //         $query->where('account_no', $payload['account_no'])
        //             ->where('isReRead', false);
        //     })
        //     ->sum('amount') ?? 0;

        // $installmentArrears = InstallmentSchedule::where('is_paid', false)
        //     ->whereHas('installment.bill.reading', function ($query) use ($payload) {
        //         $query->where('account_no', $payload['account_no']);
        //     })
        //     ->orderBy('month_no')
        //     ->value('amount') ?? 0;

        // $installmentArrears = (float) $installmentArrears;

        // $totalArrears = ($unpaidAmount - $installmentArrears) - $partialPaymentTotal;

        // $remainingUnpaid = max($totalArrears, 0);


        // $penaltyRate = 0.15;
        // $penaltyAmount = ($amount - $computed['bill']['discount']) * $penaltyRate;

        // $currentDay = now()->day;

        // // Get the applicable penalty entry
        // $penaltyEntry = PaymentBreakdownPenalty::where('due_from', '<', $currentDay)
        //     ->where('due_to', '>', $currentDay)
        //     ->first();

        // $penaltyAmount = 0;

        $billPeriodFrom = null;
        $billPeriodTo = null;
        $billDate = $isMissingReading ? $date->copy() : now();
        $dueDate = null;
        $penaltyDate = null;
        $disconnectionDate = null;

        if ($readingDate) {

            $billPeriodFrom = Carbon::parse($readingDate->bill_period_from);
            $billPeriodTo   = Carbon::parse($readingDate->bill_period_to);

            $billDate = $billPeriodTo->copy();

            $dueDate = Carbon::parse($readingDate->due_date);

            $penaltyDate = $dueDate->copy()->addDay();
            $disconnectionDate = $dueDate->copy()->addDays(7);
        }

        $penaltyAmount = 0;
        $penaltyEntry = null;

        $isAfterDueDate = false;

        if ($dueDate) {
            $isAfterDueDate = $date->copy()
                ->startOfDay()
                ->gt($dueDate->copy()->startOfDay());
        }

        if ($isAfterDueDate) {

            $currentDay = $date->day;

            $penaltyEntry = PaymentBreakdownPenalty::where('due_from', '<=', $currentDay)
                ->where('due_to', '>=', $currentDay)
                ->first();
        }

        // Save bill — preserve existing HitPay data when updating
        $existingBill = Bill::where('reference_no', $reference_no)->first();
        $hitpayReference = $existingBill->hitpay_reference ?? null;
        $hitpayPaymentId = $existingBill->hitpay_payment_id ?? null;
        $hitpayInitiatedAt = $existingBill->initiated_at ?? null;
        $payorName = optional($account->user)->name ?? optional($existingBill)->payor_name ?? null;

        $bill = Bill::updateOrCreate(
            ['reference_no' => $reference_no],
            array_filter([
                'account_no' => $account_no,
                'amount' => $amount + $penaltyAmount,
                'penalty' => $penaltyAmount,
                'discount' => $computed['bill']['discount'] ?? 0,
                'amount_after_due' => $amount + $penaltyAmount,
                'high_consumption_note' => $payload['high_consumption_note'] ?? null,
                'hitpay_reference' => $hitpayReference,
                'hitpay_payment_id' => $hitpayPaymentId,
                'initiated_at' => $hitpayInitiatedAt,
                'payor_name' => $payorName,
                'previous_unpaid' => $remainingUnpaid,
                'bill_period_from' => $billPeriodFrom,
                'bill_period_to' => $billPeriodTo,
                'created_at' => $billDate,
                'due_date' => $dueDate,
                'penalty_date' => $penaltyDate,
                'disconnection_date' => $disconnectionDate,
            ])
        );

        $bill->created_at = $billDate;
        $bill->saveQuietly();

        $today = Carbon::today();

        $discountRecord = Discount::where('account_no', $account->account_no)
            // ->whereDate('effective_date', '<=', $today)
            // ->whereDate('expired_date', '>=', $today)
            ->first();

        // 1. Apply discount if account is eligible
        $totalDiscount = 0;
        $discountRecord = Discount::where('account_no', $account->account_no)->first();


        $ruling = DB::table('global_ruling')->first();
        $consumptionLimit = $ruling->snr_dc_rule ?? 0;

        if ($discountRecord && $discountRecord->discount_type_id) {

            // Only apply senior discount if consumption <= snr_dc_rule
            if (
                $discountRecord->discount_type_id == 1
                && Discount::isActiveOn($discountRecord->effective_date, $discountRecord->expired_date, $date)
                && $consumption <= $consumptionLimit
            ) {
                $seniorDiscount = PaymentDiscount::where('eligible', 'senior')->first();

                if ($seniorDiscount) {
                    $baseAmount = $seniorDiscount->percentage_of === 'basic_charge' ? $basicCharge : $totalAmount;

                    $seniorAmount = $seniorDiscount->type === 'fixed'
                        ? round(floatval($seniorDiscount->amount), 2)
                        : round($baseAmount * floatval($seniorDiscount->amount), 2);

                    BillDiscount::create([
                        'bill_id' => $bill->id,
                        'name' => $seniorDiscount->name,
                        'description' => $seniorDiscount->type ?? null,
                        'amount' => $seniorAmount,
                    ]);

                    $totalDiscount += $seniorAmount;
                }
            }

            // Franchise Discount
            if ($discountRecord->discount_type_id == 2) {
                $franchiseDiscount = PaymentDiscount::where('eligible', 'franchise')->first();

                if ($franchiseDiscount) {
                    $baseAmount = $franchiseDiscount->percentage_of === 'basic_charge' ? $basicCharge : $totalAmount;

                    $franchiseAmount = $franchiseDiscount->type === 'fixed'
                        ? round(floatval($franchiseDiscount->amount), 2)
                        : round($baseAmount * floatval($franchiseDiscount->amount), 2);

                    BillDiscount::create([
                        'bill_id' => $bill->id,
                        'name' => $franchiseDiscount->name,
                        'description' => $franchiseDiscount->type ?? null,
                        'amount' => $franchiseAmount,
                    ]);

                    $totalDiscount += $franchiseAmount;

                }
            }

        }


        $penaltyAmount = 0;
        $today = Carbon::today();

        $hasActivePenaltyExemption = PenaltyExemption::where('account_no', $account_no)
            ->where(function ($query) use ($today) {
                $query->where('penalty_exemption_type_id', 2)
                    ->orWhere(function ($subQuery) use ($today) {
                        $subQuery->where('penalty_exemption_type_id', 1)
                            ->whereDate('effective_date', '<=', $today)
                            ->where(function ($dateQuery) use ($today) {
                                $dateQuery->whereNull('expired_date')
                                    ->orWhereDate('expired_date', '>=', $today);
                            });
                    });
            })
            ->exists();

        if (
            !$hasActivePenaltyExemption &&
            $installmentArrears <= 0
        ) {

            $penalties = PaymentBreakdownPenalty::query()->get();
            $penaltyBase = max(
                (float) $basicCharge - (float) $totalDiscount,
                0
            );

            foreach ($penalties as $penalty) {

                if (strtolower($penalty->amount_type) === 'percentage') {

                    $penaltyAmount = round(
                        $penaltyBase * (float) $penalty->amount,
                        2
                    );

                } elseif (strtolower($penalty->amount_type) === 'fixed') {

                    $penaltyAmount = round(
                        (float) $penalty->amount,
                        2
                    );

                }

                break;
            }
        }

        if ((float) ($billData['advances'] ?? 0) > (float) $basicCharge) {
            $penaltyAmount = 0;
        }

        $total = (float) ($billData['total'] ?? 0);
        $amountDue = round(
            max($total - $totalDiscount, 0),
            2
        );

        $amountAfterDue = round(
            $amountDue + $penaltyAmount,
            2
        );

        $bill->update([
            'penalty' => $penaltyAmount,
            'amount' => $amountAfterDue,
            'discount' => $totalDiscount,
            'amount_after_due' => $amountAfterDue,
            'hasPenalty' => $penaltyAmount > 0,
        ]);

        $advanceAmount = (float) ($billData['advances'] ?? 0);
        $canApplyAdvance = !$existingBill
            || (!(bool) $existingBill->isPaid
                && (float) ($existingBill->amount_paid ?? 0) <= 0
                && !(bool) $existingBill->isPartial);

        if ($advanceAmount > 0 && $canApplyAdvance && !$isMissingReading) {
            $advanceAllocation = MeterService::resolveAdvanceAllocation($amountDue, $advanceAmount);

            if ($advanceAllocation['isPaid']) {
                $advanceAllocation['date_paid'] = now();
            } elseif ($advanceAllocation['amount_paid'] > 0) {
                $advanceAllocation['isPartial'] = true;
                \App\Models\PartialPayment::create([
                    'reading_id' => $bill->reading_id,
                    'partial_payment' => $advanceAllocation['amount_paid'],
                    'remaining_balance' => max($amountDue - $advanceAllocation['amount_paid'], 0),
                ]);
            }

            $bill->update($advanceAllocation);
        }

        if ($isMissingReading) {
            $this->applyMissingBillOverrides($bill, $payload);
            $bill->update([
                'missing_reading_reason' => $payload['missing_reading_reason'],
            ]);
            $bill->refresh();
            if (!$bill->isPaid) {
                $this->appendMissingBillToNextUnpaidBill($account_no, $date, $bill);
            }
        }

        // NovuPay hosted checkout is created when the customer pays, not when the SOA is printed.
        $baseAmount = (float) $bill->amount - (float) ($bill->penalty ?? 0);

        // Generate payment QR (use base amount so Novupay/HitPay shows normal amount, not overdue)
        $paymentPayload = [
            'reference_no' => $reference_no,
            'amount' => $baseAmount,
            'customer' => [
                'name' => $account->user->name ?? '',
                'account_no' => $account->account_no,
                'address' => $account->address ?? ''
            ]
        ];

        $qrResponse = $this->generatePaymentQR($reference_no, $paymentPayload);

                if (!$qrResponse) {
                    DB::rollBack();
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Failed to save this transaction. Please try again later.'
                    ], 500);
                }

                if ($isMissingReading) {
                    DB::table('missing_reading_histories')->insert([
                        'reading_id' => $bill->reading_id,
                        'bill_id' => $bill->id,
                        'reference_no' => $reference_no,
                        'account_no' => $account->account_no,
                        'name' => optional($account->user)->name,
                        'reading_date' => $date->toDateString(),
                        'previous_reading' => $previous_reading,
                        'present_reading' => $present_reading,
                        'consumption' => $consumption,
                        'previous_unpaid' => $bill->previous_unpaid,
                        'total' => $bill->total,
                        'amount' => $bill->amount,
                        'penalty' => $bill->penalty,
                        'reason' => $payload['missing_reading_reason'],
                        'created_by' => auth()->id(),
                        'created_by_name' => auth()->user()->name ?? null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }


                session(['recent_reading' => [
                    'name' => $account->user->name ?? '',
                    'address' => $account->address ?? '',
                    'account_no' => $account->account_no ?? '',
                    'timestamp' => Carbon::now()
                ]]);

                DB::commit();

                if (empty($billExisted) && !$bill->isPaid) {
                    app(AccountMailer::class)->notifyBillDue($bill);
                }

                return response()->json([
                    'status' => 'success',
                    'message' => 'Bill has been created, redirecting...',
                    'redirect_url' => route('reading.show', ['reference_no' => $reference_no]),
                    'data' => [
                        'reference_no' => $reference_no,
                        'amount' => $amount,
                        'customer' => $paymentPayload['customer']
                    ]
                ], 201);

            } catch (\Exception $e) {
                DB::rollBack();

                return response()->json([
                    'status' => 'error',
                    'message' => 'Error occurred1: ' . $e->getMessage()
                ], 500);
            }
        }


    private function appendMissingBillToNextUnpaidBill(string $accountNo, Carbon $missingDate, Bill $missingBill): void
    {
        $nextBill = Bill::where('isPaid', false)
            ->where('id', '!=', $missingBill->id)
            ->whereHas('reading', function ($query) use ($accountNo, $missingDate) {
                $query->where('account_no', $accountNo)
                    ->where('isReRead', false)
                    ->where('created_at', '>', $missingDate->copy()->endOfMonth());
            })
            ->orderBy('bill_period_to')
            ->first();

        if (!$nextBill) {
            return;
        }

        $createdAmount = (float) $missingBill->amount;
        $previousBalance = BillBreakdown::firstOrNew([
            'bill_id' => $nextBill->id,
            'name' => 'Previous Balance',
        ]);
        $previousBalance->amount = round((float) ($previousBalance->amount ?? $nextBill->previous_unpaid ?? 0) + $createdAmount, 2);
        $previousBalance->description = $previousBalance->description ?: 'Updated from missing historical bill';
        $previousBalance->save();

        $nextBill->update([
            'previous_unpaid' => $previousBalance->amount,
            'total' => round((float) $nextBill->total + $createdAmount, 2),
            'amount' => round((float) $nextBill->amount + $createdAmount, 2),
            'amount_after_due' => round((float) $nextBill->amount_after_due + $createdAmount, 2),
        ]);
    }

    private function applyMissingBillOverrides(Bill $bill, array $payload): void
    {
        $fields = [
            'bill_period_from' => 'missing_bill_period_from',
            'bill_period_to' => 'missing_bill_period_to',
            'previous_unpaid' => 'missing_previous_unpaid',
            'total' => 'missing_total',
            'discount' => 'missing_discount',
            'penalty' => 'missing_penalty',
            'amount' => 'missing_amount',
            'amount_after_due' => 'missing_amount_after_due',
            'amount_paid' => 'missing_amount_paid',
            'change' => 'missing_change',
            'partial_payment' => 'missing_partial_payment',
            'advances' => 'missing_advances',
            'date_paid' => 'missing_date_paid',
            'due_date' => 'missing_due_date',
            'isPaid' => 'missing_is_paid',
            'isPartial' => 'missing_is_partial',
            'isChangeForAdvancePayment' => 'missing_is_change_for_advance',
        ];

        $updates = [];
        foreach ($fields as $billField => $payloadField) {
            if (!array_key_exists($payloadField, $payload) || $payload[$payloadField] === '') {
                continue;
            }

            $updates[$billField] = in_array($billField, ['isPaid', 'isPartial', 'isChangeForAdvancePayment'], true)
                ? (int) filter_var($payload[$payloadField], FILTER_VALIDATE_BOOLEAN)
                : $payload[$payloadField];
        }

        if (array_key_exists('missing_basic_charge', $payload)
            && $payload['missing_basic_charge'] !== ''
            && (!array_key_exists('missing_total', $payload) || $payload['missing_total'] === '')
        ) {
            $previousUnpaid = array_key_exists('missing_previous_unpaid', $payload)
                ? (float) $payload['missing_previous_unpaid']
                : (float) $bill->previous_unpaid;
            $updates['total'] = round($previousUnpaid + (float) $payload['missing_basic_charge'], 2);
        }

        $previousUnpaid = array_key_exists('missing_previous_unpaid', $payload) && $payload['missing_previous_unpaid'] !== ''
            ? (float) $payload['missing_previous_unpaid']
            : (float) ($bill->previous_unpaid ?? 0);
        $basicCharge = array_key_exists('missing_basic_charge', $payload) && $payload['missing_basic_charge'] !== ''
            ? (float) $payload['missing_basic_charge']
            : max((float) ($bill->total ?? 0) - $previousUnpaid, 0);
        $discount = array_key_exists('missing_discount', $payload) && $payload['missing_discount'] !== ''
            ? (float) $payload['missing_discount']
            : (float) ($bill->discount ?? 0);
        $advances = array_key_exists('missing_advances', $payload) && $payload['missing_advances'] !== ''
            ? (float) $payload['missing_advances']
            : (float) ($bill->advances ?? 0);
        $penalty = round($basicCharge * 0.10, 2);
        if ($advances > $basicCharge) {
            $penalty = 0;
        }
        $total = round(max($basicCharge + $previousUnpaid - $discount - $advances, 0), 2);
        $amount = round(max($basicCharge + $previousUnpaid - $discount + $penalty - $advances, 0), 2);

        $updates['previous_unpaid'] = $previousUnpaid;
        $updates['penalty'] = $penalty;
        $updates['total'] = $total;
        $updates['amount'] = $amount;
        $updates['amount_after_due'] = $amount;

        if ($updates) {
            $bill->update($updates);
        }
    }

    private function convertAmount(float $amount): string
    {
        $amountFloat = floatval(str_replace(',', '', $amount));

        if (fmod($amountFloat, 1) === 0.0) {
            return number_format($amountFloat, 2, '', '');
        } else {

            $amountNoDot = str_replace('.', '', number_format($amountFloat, 2, '.', ''));
            return $amountNoDot;
        }
    }

    // Temporary payment QR generator for testing
    private function generatePaymentQR(string $reference_no, array $payload)
    {

        return [
            'status' => 'success',
            'reference_no' => $reference_no,
            'qr_code' => 'TEST_QR_CODE_' . $reference_no
        ];
    }


    public function datatable($query)
{
    $user = auth()->user();

    if ($user->user_type === 'technician' && !empty($user->zone_assigned)) {
        $assignedZones = explode(',', $user->zone_assigned);
        $query->whereHas('account', function ($q) use ($assignedZones) {
            $q->whereIn('zone', $assignedZones);
        });
    }

    return DataTables::of($query)
        ->addIndexColumn()
        ->editColumn('account_no', function ($row) {
            return $row->account_no;
        })
        ->editColumn('created_at', function ($row) {
            return Carbon::parse($row->created_at)->format('F d, Y');
        })
        ->addColumn('actions', function ($row) {
            return
                '<div class="d-flex align-items-center gap-2">
                    <a href="' . route('reading.show', $row->bill->reference_no) . '"
                        class="btn btn-primary text-white text-uppercase fw-bold"
                        id="show-btn" data-id="' . e($row->id) . '">
                        <i class="bx bx-receipt"></i>
                    </a>
                </div>';
        })
        ->rawColumns(['actions'])
        ->make(true);
    }


    public function create_breakdown(array $data) {
        try {

            $rate = Rates::where('property_types_id', $data['property_types_id'])
            ->where('cu_m', '<=', $data['consumption'])
            ->orderBy('cu_m', 'desc')
            ->first();

        if (!$rate) {

            $rate = Rates::where('property_types_id', $data['property_types_id'])
                ->orderBy('cu_m', 'desc')
                ->first();

            if (!$rate) {
                return [
                    'status' => 'error',
                    'message' => "No valid rates found for property type {$data['property_types_id']}. Please configure the rate table."
                ];
            }
        }


        return [
            'status' => 'success',
            'bill' => [
                'reference_no' => 'REF' . now()->timestamp,
                'amount' => $rate->amount,
                'penalty' => 0
            ]
        ];
        } catch (\Exception $e) {

            return [
                'status' => 'error',
                'message' => 'An unexpected error occurred during billing.'
            ];
        }
    }

    public function orWalkinShow(string $reference_no)
    {
        $data = $this->meterService::getBill($reference_no);

        if (isset($data['status']) && $data['status'] === 'error') {
            return redirect()->route('reading.index')->with('alert', [
                'status' => 'error',
                'message' => 'Bill Not Found'
            ]);
        }

        // 🔑 Property type from concessioner_accounts
        $propertyType = strtoupper(
            $data['current_bill']['reading']['concessioner_account']['property_type'] ?? ''
        );

        // 🧮 Walk-in fee logic
        $isResidential = str_contains($propertyType, 'RESIDENTIAL 1/2');

        $walkInFee = $isResidential ? 8.00 : 23.00;

        return view('reading.orwalkin', [
            'data'         => $data,
            'reference_no' => $reference_no,
            'walkInFee'    => $walkInFee,
            'propertyType' => $propertyType,
        ]);
    }


}
