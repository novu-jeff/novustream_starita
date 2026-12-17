<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\Bill;
use App\Models\BillAdjustment;
use App\Models\BillBreakdown;
use App\Models\BillDiscount;
use App\Models\PaymentBreakdownPenalty;
use App\Services\BillSettlementService;

class BillingAdjustmentController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'bill_history_search' => ['nullable', 'string', 'max:255'],
            'bill_history_deleted_date' => ['nullable', 'date_format:Y-m-d'],
            'bill_adjustment_search' => ['nullable', 'string', 'max:255'],
            'bill_adjustment_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = Bill::query()
            ->leftJoin('readings', 'bill.reading_id', '=', 'readings.id')
            ->leftJoin('concessioner_accounts as ca', 'readings.account_no', '=', 'ca.account_no')
            ->leftJoin('users', 'ca.user_id', '=', 'users.id')
            ->select(
                'bill.*',
                'readings.account_no',
                'users.name as concessioner_name'
            );

        if ($request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('readings.account_no', 'like', '%' . $request->search . '%')
                ->orWhere('users.name', 'like', '%' . $request->search . '%')
                ->orWhere('bill.reference_no', 'like', '%' . $request->search . '%');
            });
        }

        if ($request->month) {
            $month = $request->month;
        } else {
            $latest = DB::table('bill')->max('bill_period_to');
            $month = $latest ? date('Y-m', strtotime($latest)) : now()->format('Y-m');
        }

        $query->whereYear('bill.bill_period_to', date('Y', strtotime($month)))
            ->whereMonth('bill.bill_period_to', date('m', strtotime($month)));

        $bills = $query->orderByDesc('bill.created_at')
            ->paginate(10)
            ->withQueryString();

        $billAdjustmentQuery = DB::table('bill_adjustments as ba')
            ->leftJoin('bill as b', 'ba.bill_id', '=', 'b.id')
            ->leftJoin('readings', 'b.reading_id', '=', 'readings.id')
            ->leftJoin('concessioner_accounts as ca', 'readings.account_no', '=', 'ca.account_no')
            ->leftJoin('users', 'ca.user_id', '=', 'users.id')
            ->select(
                'ba.*',
                'b.reference_no',
                'readings.account_no',
                'users.name as concessioner_name'
            );

        if ($request->filled('bill_adjustment_search')) {
            $search = trim($request->input('bill_adjustment_search'));
            $billAdjustmentQuery->where(function ($query) use ($search) {
                $query->where('readings.account_no', 'like', '%' . $search . '%')
                    ->orWhere('users.name', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('bill_adjustment_date')) {
            $billAdjustmentQuery->whereDate('ba.created_at', $request->input('bill_adjustment_date'));
        }

        $billAdjustments = $billAdjustmentQuery
            ->orderByDesc('ba.created_at')
            ->paginate(10, ['*'], 'bill_adjustment_page')
            ->withQueryString();

        $deletionHistoryQuery = DB::table('bill_deletion_histories');

        if ($request->filled('bill_history_search')) {
            $search = trim($request->input('bill_history_search'));
            $deletionHistoryQuery->where(function ($query) use ($search) {
                $query->where('account_no', 'like', '%' . $search . '%')
                    ->orWhere('name', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('bill_history_deleted_date')) {
            $deletionHistoryQuery->whereDate('created_at', $request->input('bill_history_deleted_date'));
        }

        $deletionHistories = $deletionHistoryQuery
            ->orderByDesc('created_at')
            ->paginate(10, ['*'], 'bill_history_page')
            ->withQueryString();

        $penaltyBreakdown = $this->currentPenaltyBreakdown();

        return view('admins.billing-adjustments.index', compact(
            'bills',
            'month',
            'billAdjustments',
            'deletionHistories',
            'penaltyBreakdown'
        ));
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string',
            'previous_unpaid' => 'required|numeric|min:0',
            'basic_charge' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'amount_paid' => 'nullable|numeric|min:0',
            'change' => 'nullable|numeric|min:0',
            'partial_payment' => 'nullable|numeric|min:0',
            'advances' => 'nullable|numeric|min:0',
            'date_paid' => 'nullable|date',
            'created_at' => 'required|date',
            'due_date' => 'nullable|date',
            'amount_after_due' => 'required|numeric|min:0',
            'penalty' => 'nullable|numeric|min:0',
            'isPaid' => 'required|boolean',
            'isPartial' => 'nullable|boolean',
            'isChangeForAdvancePayment' => 'nullable|boolean',
        ]);

        DB::beginTransaction();

        try {
            $bill = Bill::findOrFail($id);
            $oldData = $bill->toArray();
            $oldData['basic_charge'] = round((float) ($bill->total ?? 0) - (float) ($bill->previous_unpaid ?? 0), 2);
            $previousUnpaid = round((float) $request->previous_unpaid, 2);
            $basicCharge = round((float) $request->basic_charge, 2);
            $total = round($previousUnpaid + $basicCharge, 2);
            $discount = $request->filled('discount')
                ? round((float) $request->discount, 2)
                : 0;
            $penalty = round((float) $request->penalty, 2);
            $amountAfterDue = round((float) $request->amount_after_due, 2);
            $amount = $amountAfterDue;

            $newData = $request->only([
                'bill_period_from',
                'bill_period_to',
                'previous_unpaid',
                'discount',
                'amount_paid',
                'change',
                'isPaid',
                'isPartial',
                'partial_payment',
                'advances',
                'date_paid',
                'created_at',
                'due_date',
                'isChangeForAdvancePayment'
            ]);

            $payment = $this->paymentFieldsFromRequest($request, $amount, $basicCharge);
            $newData['amount_paid'] = $payment['amount_paid'];
            $newData['change'] = $payment['change'];
            $newData['partial_payment'] = $payment['partial_payment'];
            $newData['isPaid'] = $payment['isPaid'];
            $newData['isPartial'] = $payment['isPartial'];
            $newData['isChangeForAdvancePayment'] = $payment['isChangeForAdvancePayment'];
            if ($payment['isPaid'] === 1 && empty($newData['date_paid'])) {
                $newData['date_paid'] = now()->toDateString();
            }
            $newData['discount'] = $discount;
            $newData['total'] = $total;
            $newData['penalty'] = $penalty;
            $newData['amount'] = $amount;
            $newData['amount_after_due'] = $amountAfterDue;

            $newDataForHistory = array_merge($newData, [
                'basic_charge' => $basicCharge,
            ]);

            BillAdjustment::create([
                'bill_id' => $bill->id,
                'old_amount' => $bill->amount,
                'new_amount' => $amount,
                'old_total' => $bill->total,
                'new_total' => $total,
                'old_data' => $oldData,
                'new_data' => $newDataForHistory,
                'reason' => $request->reason,
                'adjusted_by' => auth()->id(),
            ]);

            BillBreakdown::updateOrCreate([
                'bill_id' => $bill->id,
                'name' => 'Basic Charge',
            ], [
                'amount' => number_format($basicCharge, 2, '.', ''),
                'description' => 'Updated by billing adjustment',
            ]);

            $this->syncAdjustedDiscount($bill->id, $discount);

            $bill->update($newData);

            $bill->created_at = $request->date('created_at');
            $bill->saveQuietly();

            $netPaid = round((float) ($payment['amount_paid'] ?? 0) - (float) $payment['change'], 2);
            if ($payment['isPaid'] === 1 && $previousUnpaid > 0 && $netPaid + 0.009 >= $amount) {
                $bill->refresh();
                app(BillSettlementService::class)->settlePaidBillChain(
                    $bill,
                    [
                        'amount_paid' => $payment['amount_paid'],
                        'date_paid' => $newData['date_paid'],
                        'change' => $payment['change'],
                        'isChangeForAdvancePayment' => $payment['isChangeForAdvancePayment'],
                    ],
                    [
                        'date_paid' => $newData['date_paid'],
                        'payment_method' => 'cash',
                    ],
                    false,
                    true
                );
            }

            DB::commit();

            return back()->with('success', 'Bill updated successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors($e->getMessage());
        }
    }

    public function destroy(Request $request, $id)
    {
        $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $id) {
            $bill = Bill::findOrFail($id);
            $accountNo = optional($bill->reading)->account_no;
            $name = optional(optional($bill->reading)->concessionaire?->user)->name;

            DB::table('bill_deletion_histories')->insert([
                'bill_id' => $bill->id,
                'reference_no' => $bill->reference_no,
                'account_no' => $accountNo,
                'name' => $name,
                'bill_date' => $bill->created_at,
                'amount' => $bill->amount,
                'reason' => $request->reason,
                'deleted_by' => auth()->id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('bill_breakdown')->where('bill_id', $bill->id)->delete();
            if ((float) ($bill->discount ?? 0) > 0) {
                DB::table('bill_discount')->where('bill_id', $bill->id)->delete();
            }
            DB::table('bill_adjustments')->where('bill_id', $bill->id)->delete();
            $reading = $bill->reading()->first();
            $bill->delete();
            if ($reading) {
                DB::table('reading_deletion_histories')->insert([
                    'reading_id' => $reading->id,
                    'account_no' => $reading->account_no,
                    'name' => optional($reading->concessionaire?->user)->name,
                    'reading_date' => $reading->created_at,
                    'previous_reading' => $reading->previous_reading,
                    'present_reading' => $reading->present_reading,
                    'reason' => $request->reason,
                    'deleted_by' => auth()->id(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('reading_adjustments')->where('reading_id', $reading->id)->delete();
                $reading->delete();
            }
        });

        return back()->with('success', 'Bill was deleted successfully.');
    }

    public function deleteSelectedDeletionHistory(Request $request)
    {
        $payload = $request->validate([
            'selected_ids' => ['required', 'array', 'min:1'],
            'selected_ids.*' => ['required', 'integer', 'distinct', 'exists:bill_deletion_histories,id'],
        ]);

        DB::table('bill_deletion_histories')->whereIn('id', $payload['selected_ids'])->delete();

        return redirect()
            ->route('admins.billing-adjustments.index', array_merge(
                $request->only(['search', 'month', 'bill_history_search', 'bill_history_deleted_date']),
                ['bill_history_open' => 1]
            ))
            ->with('success', count($payload['selected_ids']) . ' bill deletion history record(s) permanently deleted.');
    }

    public function deleteSelectedAdjustments(Request $request)
    {
        $payload = $request->validate([
            'selected_ids' => ['required', 'array', 'min:1'],
            'selected_ids.*' => ['required', 'integer', 'distinct', 'exists:bill_adjustments,id'],
        ]);

        DB::table('bill_adjustments')->whereIn('id', $payload['selected_ids'])->delete();

        return redirect()
            ->route('admins.billing-adjustments.index', array_merge(
                $request->only(['search', 'month', 'bill_adjustment_search', 'bill_adjustment_date']),
                ['bill_adjustments_open' => 1]
            ))
            ->with('success', count($payload['selected_ids']) . ' bill adjustment history record(s) deleted.');
    }

    /**
     * Paid, partial, and change follow the amount entered and the due date.
     * Is Partial is always 0 or 1 so the column is never saved as null.
     *
     * @return array{amount_paid: ?float, change: float, partial_payment: float, isPaid: int, isPartial: int, isChangeForAdvancePayment: int}
     */
    private function paymentFieldsFromRequest(Request $request, float $amount, float $basicCharge): array
    {
        $amountPaid = $request->filled('amount_paid')
            ? round((float) $request->input('amount_paid'), 2)
            : null;
        $partialPayment = $request->filled('partial_payment')
            ? round((float) $request->input('partial_payment'), 2)
            : 0.0;

        $dueDate = $request->filled('due_date')
            ? \Carbon\Carbon::parse($request->input('due_date'))->startOfDay()
            : null;
        $pastDue = $dueDate && now()->startOfDay()->gt($dueDate);
        $collectible = $pastDue ? $amount : $basicCharge;

        $change = 0.0;
        $isPaid = 0;
        if ($amountPaid !== null && $amountPaid > 0) {
            $matchesAmount = abs($amountPaid - $amount) < 0.01;
            $matchesBasic = abs($amountPaid - $basicCharge) < 0.01;
            if ($amountPaid > $collectible + 0.009) {
                $change = round($amountPaid - $collectible, 2);
                $isPaid = 1;
            } elseif ($matchesAmount || $matchesBasic || abs($amountPaid - $collectible) < 0.01) {
                $isPaid = 1;
            }
        }

        $isPartial = 0;
        if (
            ! $isPaid
            && $partialPayment > 0
            && ($partialPayment < $amount - 0.009 || $partialPayment < $basicCharge - 0.009)
        ) {
            $isPartial = 1;
        }

        return [
            'amount_paid' => $amountPaid,
            'change' => $change,
            'partial_payment' => $partialPayment,
            'isPaid' => $isPaid,
            'isPartial' => $isPartial,
            'isChangeForAdvancePayment' => ($change > 0 && $request->boolean('isChangeForAdvancePayment')) ? 1 : 0,
        ];
    }

    /**
     * Keep bill_discount aligned with the discount saved on the bill.
     * One existing row keeps its name. Several rows are replaced by the new total.
     */
    private function syncAdjustedDiscount(int $billId, float $discount): void
    {
        $rows = BillDiscount::where('bill_id', $billId)->orderBy('id')->get();

        if ($discount <= 0) {
            if ($rows->isNotEmpty()) {
                BillDiscount::where('bill_id', $billId)->delete();
            }

            return;
        }

        $amount = number_format($discount, 2, '.', '');

        if ($rows->count() === 1) {
            $rows->first()->update(['amount' => $amount]);

            return;
        }

        if ($rows->isNotEmpty()) {
            BillDiscount::where('bill_id', $billId)->delete();
        }

        BillDiscount::create([
            'bill_id' => $billId,
            'name' => 'Discount',
            'description' => 'Updated by billing adjustment',
            'amount' => $amount,
        ]);
    }

    /**
     * Penalty rate for the current day. Null when the table is missing or empty
     * so the adjustment form can show a message instead of failing.
     */
    private function currentPenaltyBreakdown(): ?array
    {
        try {
            if (! Schema::hasTable('payment_breakdown_penalty')) {
                return null;
            }

            $currentDay = now()->day;
            $entry = PaymentBreakdownPenalty::query()
                ->where('due_from', '<=', $currentDay)
                ->where('due_to', '>=', $currentDay)
                ->orderBy('id')
                ->first();

            if (! $entry || ! is_numeric($entry->amount)) {
                return null;
            }

            return [
                'amount' => (float) $entry->amount,
                'amount_type' => strtolower((string) $entry->amount_type),
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }
}
