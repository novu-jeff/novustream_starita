<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\PartialPayment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Cash partial and arrears allocation.
 *
 * Full settlement still goes through BillSettlementService::settlePaidBillChain.
 * This service owns the two cash branches that used to live in PaymentController.
 */
class PartialPaymentAllocationService
{
    public function __construct(private BillSettlementService $billSettlementService)
    {
    }

    /**
     * Apply a tender that must cover the latest bill's previous_unpaid.
     *
     * Older unpaid bills are marked paid for their own settled amount.
     * The latest bill's previous_unpaid is reduced to zero, and total, amount,
     * and amount_after_due move by the same delta. Only money above the arrears
     * is stored as a partial on the latest bill, so the arrears are not credited twice.
     */
    public function applyArrearsPayment(Bill $currentBill, float $paymentAmount, string $paymentMethod = 'cash'): void
    {
        $paymentAmount = round($paymentAmount, 2);
        if ($paymentAmount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }

        DB::transaction(function () use ($currentBill, $paymentAmount, $paymentMethod) {
            $bill = self::lockRows(Bill::query()->whereKey($currentBill->id))->firstOrFail();
            $bill->load('reading');

            $accountNo = optional($bill->reading)->account_no;
            if ($accountNo === null || trim((string) $accountNo) === '') {
                throw new RuntimeException('Bill has no account number.');
            }

            if ($bill->isPaid && ! $bill->isPartial) {
                throw new RuntimeException('This bill is already paid.');
            }

            $arrears = round((float) ($bill->previous_unpaid ?? 0), 2);
            if ($paymentAmount + 0.001 < $arrears) {
                throw new InvalidArgumentException('Payment does not fully cover arrears.');
            }

            $priorBills = self::lockRows(Bill::query()
                ->where('id', '!=', $bill->id)
                ->whereHas('reading', function ($query) use ($accountNo) {
                    $query->where('account_no', $accountNo);
                })
                ->where('bill_period_from', '<', $bill->bill_period_from)
                ->where('isPaid', 0)
                ->where('isInstallment', 0)
                ->orderBy('bill_period_from'))
                ->get();

            if ($arrears <= 0 && $priorBills->isEmpty()) {
                throw new RuntimeException('No arrears to apply.');
            }

            $paidAt = now();
            foreach ($priorBills as $priorBill) {
                $priorBill->update([
                    'isPaid' => 1,
                    'isPartial' => 0,
                    'partial_payment' => null,
                    'amount_paid' => $this->billSettlementService->inferSettledAmount($priorBill, $paidAt),
                    'date_paid' => $paidAt,
                    'payment_method' => $paymentMethod,
                    'paid_by_reference_no' => $bill->reference_no,
                ]);
            }

            if ($arrears > 0) {
                $this->billSettlementService->rewritePreviousUnpaid($bill, 0);
                $bill->refresh();
            }

            $excess = round(max($paymentAmount - $arrears, 0), 2);
            if ($excess > 0) {
                $newPartial = round((float) ($bill->partial_payment ?? 0) + $excess, 2);
                $bill->update([
                    'isPartial' => 1,
                    'isPaid' => 0,
                    'partial_payment' => number_format($newPartial, 2, '.', ''),
                    'amount_paid' => number_format(round((float) ($bill->amount_paid ?? 0) + $excess, 2), 2, '.', ''),
                    'change' => 0,
                    'date_paid' => $paidAt,
                    'payment_method' => $paymentMethod,
                    'isChangeForAdvancePayment' => 0,
                ]);

                PartialPayment::create([
                    'reading_id' => $bill->reading_id,
                    'partial_payment' => $excess,
                    'remaining_balance' => max(round((float) $bill->amount_after_due - $newPartial, 2), 0),
                ]);

                return;
            }

            $bill->update([
                'date_paid' => $paidAt,
                'payment_method' => $paymentMethod,
            ]);
        });
    }

    /**
     * Add a partial tender to the selected bill. This is the cashier "partial" path.
     * It does not move the payment onto an older bill.
     */
    public function applyPartialPayment(Bill $currentBill, float $paymentAmount, float $discount = 0, string $paymentMethod = 'cash'): void
    {
        $paymentAmount = round($paymentAmount, 2);
        if ($paymentAmount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }

        $discount = round($discount, 2);

        DB::transaction(function () use ($currentBill, $paymentAmount, $discount, $paymentMethod) {
            $bill = self::lockRows(Bill::query()->whereKey($currentBill->id))->firstOrFail();
            $this->recordPartialPayment($bill, $paymentAmount, $discount, $paymentMethod);
        });
    }

    /**
     * Older unpaid bills whose ledger outstanding balance can be paid exactly.
     * The current bill's previous_unpaid match stays on Apply to Previous Billing Only.
     *
     * @return array<int, array{id: int, label: string, amount: float}>
     */
    public function historicalBillingChoices(Bill $currentBill): array
    {
        $currentBill->loadMissing('reading');
        $accountNo = optional($currentBill->reading)->account_no;
        if ($accountNo === null || trim((string) $accountNo) === '' || empty($currentBill->bill_period_from)) {
            return [];
        }

        $currentArrears = $this->cents((float) ($currentBill->previous_unpaid ?? 0));
        $bills = Bill::query()
            ->with('reading')
            ->where('id', '!=', $currentBill->id)
            ->whereHas('reading', function ($query) use ($accountNo) {
                $query->where('account_no', $accountNo);
            })
            ->where('bill_period_from', '<', $currentBill->bill_period_from)
            ->where('isPaid', 0)
            ->where(function ($query) {
                $query->where('isInstallment', 0)->orWhereNull('isInstallment');
            })
            ->orderBy('bill_period_from')
            ->orderBy('id')
            ->get();

        $rows = [];
        foreach ($bills as $bill) {
            $amount = $this->ledgerOutstanding($bill);
            if ($this->cents($amount) <= 0 || $this->cents($amount) === $currentArrears) {
                continue;
            }

            $period = $this->billingPeriod($bill);
            $rows[] = [
                'id' => (int) $bill->id,
                'month' => $period ? $period->format('F') : 'Billing',
                'year' => $period ? $period->format('Y') : '',
                'amount' => $amount,
            ];
        }

        $monthCounts = array_count_values(array_column($rows, 'month'));
        $choices = [];
        $usedLabels = [];
        foreach ($rows as $row) {
            $label = ($monthCounts[$row['month']] ?? 0) > 1 && $row['year'] !== ''
                ? $row['month'].' '.$row['year']
                : $row['month'];
            if (isset($usedLabels[$label])) {
                $label .= ' '.$row['id'];
            }
            $usedLabels[$label] = true;
            $choices[] = [
                'id' => $row['id'],
                'label' => $label,
                'amount' => $row['amount'],
            ];
        }

        return $choices;
    }

    /**
     * Settle every unpaid bill from the oldest through the selected older bill,
     * then rebuild previous_unpaid on every later unpaid bill, including the latest.
     */
    public function applyHistoricalBillingPayment(Bill $currentBill, int $targetBillId, float $paymentAmount, string $paymentMethod = 'cash'): Bill
    {
        $paymentAmount = round($paymentAmount, 2);
        if ($paymentAmount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }
        if ($targetBillId <= 0) {
            throw new InvalidArgumentException('Select the billing this payment settles.');
        }

        return DB::transaction(function () use ($currentBill, $targetBillId, $paymentAmount, $paymentMethod) {
            $current = self::lockRows(Bill::query()->whereKey($currentBill->id))->firstOrFail();
            $current->load('reading');
            $accountNo = optional($current->reading)->account_no;
            if ($accountNo === null || trim((string) $accountNo) === '') {
                throw new RuntimeException('Bill has no account number.');
            }

            $currentArrears = $this->cents((float) ($current->previous_unpaid ?? 0));
            if ($currentArrears > 0 && $this->cents($paymentAmount) === $currentArrears) {
                throw new InvalidArgumentException('Use Apply to Previous Billing Only for the current arrears balance.');
            }

            $olderBills = self::lockRows(Bill::query()
                ->where('id', '!=', $current->id)
                ->whereHas('reading', function ($query) use ($accountNo) {
                    $query->where('account_no', $accountNo);
                })
                ->where('bill_period_from', '<', $current->bill_period_from)
                ->where('isPaid', 0)
                ->where(function ($query) {
                    $query->where('isInstallment', 0)->orWhereNull('isInstallment');
                })
                ->orderBy('bill_period_from')
                ->orderBy('id'))
                ->get();

            $target = $olderBills->firstWhere('id', $targetBillId);
            if (! $target) {
                $existing = Bill::query()->whereKey($targetBillId)->first();
                if ($existing && (int) $existing->isPaid === 1) {
                    throw new RuntimeException('That billing is already paid.');
                }

                throw new InvalidArgumentException('That billing is not an older unpaid bill on this account.');
            }

            if ($this->cents($this->ledgerOutstanding($target)) !== $this->cents($paymentAmount)) {
                throw new InvalidArgumentException('Payment does not match that billing.');
            }

            $covered = $olderBills
                ->filter(fn (Bill $bill) => $bill->bill_period_from <= $target->bill_period_from)
                ->values();
            if ($covered->isEmpty()) {
                throw new RuntimeException('No unpaid billings to settle.');
            }

            $this->settleCoveredBills($covered, $current, $paymentMethod);

            return $target->fresh();
        });
    }

    /**
     * Highest older outstanding balance that the tender can cover.
     * Equal balances settle the later billing period, then the higher bill id.
     *
     * @return array{id: int, label: string, amount: float, period: string}|null
     */
    public function selectHistoricalFloorTarget(Bill $currentBill, float $paymentAmount): ?array
    {
        $paymentAmount = round($paymentAmount, 2);
        $bills = $this->olderUnpaidBills($currentBill);
        $target = $this->chooseFloorTarget($bills, $paymentAmount);
        if (! $target) {
            return null;
        }

        return $this->floorChoice($target);
    }

    /**
     * Pay the highest older bill the tender covers, and every unpaid bill before it.
     * Each later bill through the one being paid receives the same partial for the
     * full tender. Statement amounts on those later bills are left unchanged.
     *
     * @return array{bill: Bill, settled: float, advance: float, partial: float, later_count: int}
     */
    public function applyHistoricalFloorPayment(Bill $currentBill, int $targetBillId, float $paymentAmount, string $paymentMethod = 'cash'): array
    {
        $paymentAmount = round($paymentAmount, 2);
        if ($paymentAmount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }
        if ($targetBillId <= 0) {
            throw new InvalidArgumentException('No previous billing balance is covered by this payment.');
        }

        return DB::transaction(function () use ($currentBill, $targetBillId, $paymentAmount, $paymentMethod) {
            $current = self::lockRows(Bill::query()->whereKey($currentBill->id))->firstOrFail();
            $current->load('reading');
            $accountNo = optional($current->reading)->account_no;
            if ($accountNo === null || trim((string) $accountNo) === '') {
                throw new RuntimeException('Bill has no account number.');
            }

            $currentArrears = $this->cents((float) ($current->previous_unpaid ?? 0));
            if ($currentArrears > 0 && $this->cents($paymentAmount) === $currentArrears) {
                throw new InvalidArgumentException('Use Apply to Previous Billing Only for the current arrears balance.');
            }

            $olderBills = $this->lockOlderUnpaidBills($current, $accountNo);
            $posted = $olderBills->firstWhere('id', $targetBillId);
            if (! $posted) {
                $existing = Bill::query()->whereKey($targetBillId)->first();
                if ($existing && filter_var($existing->isPaid, FILTER_VALIDATE_BOOLEAN)) {
                    throw new RuntimeException('That billing is already paid.');
                }

                throw new InvalidArgumentException('That billing is not an older unpaid bill on this account.');
            }

            $target = $this->chooseFloorTarget($olderBills, $paymentAmount);
            if (! $target || (int) $target->id !== (int) $posted->id) {
                throw new InvalidArgumentException('That billing is not the previous bill covered by this payment.');
            }

            $settled = $this->ledgerOutstanding($target);
            $covered = $olderBills
                ->filter(fn (Bill $bill) => $bill->bill_period_from <= $target->bill_period_from)
                ->values();
            if ($covered->isEmpty()) {
                throw new RuntimeException('No unpaid billings to settle.');
            }

            $this->settleCoveredBills($covered, $current, $paymentMethod, false);
            $laterCount = $this->copySamePartialThroughPresent($target->fresh(), $current, $paymentAmount, $paymentMethod);

            return [
                'bill' => $target->fresh(),
                'settled' => $settled,
                'advance' => 0.0,
                'partial' => $paymentAmount,
                'later_count' => $laterCount,
            ];
        });
    }

    /**
     * Record the same tender as a partial on every unpaid bill after the paid
     * month, through the bill the cashier is paying. Totals are not rewritten.
     */
    private function copySamePartialThroughPresent(Bill $settledBill, Bill $current, float $paymentAmount, string $paymentMethod): int
    {
        $settledBill->loadMissing('reading');
        $accountNo = optional($settledBill->reading)->account_no;
        if ($accountNo === null || trim((string) $accountNo) === '' || empty($settledBill->bill_period_from) || empty($current->bill_period_from)) {
            return 0;
        }

        $laterBills = self::lockRows(Bill::query()
            ->where('id', '!=', $settledBill->id)
            ->whereHas('reading', function ($query) use ($accountNo) {
                $query->where('account_no', $accountNo);
            })
            ->where('bill_period_from', '>', $settledBill->bill_period_from)
            ->where('bill_period_from', '<=', $current->bill_period_from)
            ->where('isPaid', 0)
            ->where(function ($query) {
                $query->where('isInstallment', 0)->orWhereNull('isInstallment');
            })
            ->orderBy('bill_period_from')
            ->orderBy('id'))
            ->get();

        foreach ($laterBills as $bill) {
            $discount = BillSettlementService::numericBillAttribute($bill, 'discount');
            $this->recordPartialPayment($bill, $paymentAmount, $discount, $paymentMethod);
        }

        return $laterBills->count();
    }

    private function recordPartialPayment(Bill $bill, float $paymentAmount, float $discount, string $paymentMethod): void
    {
        if ($bill->isPaid && ! $bill->isPartial) {
            throw new RuntimeException('This bill is already paid.');
        }

        $newPartial = round((float) ($bill->partial_payment ?? 0) + $paymentAmount, 2);
        $newAmountPaid = round((float) ($bill->amount_paid ?? 0) + $paymentAmount, 2);
        $billAmount = round((float) ($bill->amount_after_due ?? 0) - $discount, 2);

        $bill->update([
            'partial_payment' => number_format($newPartial, 2, '.', ''),
            'amount_paid' => number_format($newAmountPaid, 2, '.', ''),
            'isPaid' => 0,
            'isPartial' => 1,
            'change' => 0,
            'date_paid' => now(),
            'payment_method' => $paymentMethod,
            'isChangeForAdvancePayment' => 0,
        ]);

        PartialPayment::create([
            'reading_id' => $bill->reading_id,
            'partial_payment' => $paymentAmount,
            'remaining_balance' => max(round($billAmount - $newPartial, 2), 0),
        ]);
    }

    /**
     * @return array<int, array{id: int, label: string, amount: float, period: string}>
     */
    public function historicalFloorChoices(Bill $currentBill): array
    {
        $choices = [];
        foreach ($this->olderUnpaidBills($currentBill) as $bill) {
            $amount = $this->ledgerOutstanding($bill);
            if ($this->cents($amount) <= 0) {
                continue;
            }
            $choices[] = $this->floorChoice($bill, $amount);
        }

        return $choices;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Bill>  $covered
     */
    private function settleCoveredBills($covered, Bill $current, string $paymentMethod, bool $refreshLaterBills = true): void
    {
        $paidAt = now();
        foreach ($covered as $bill) {
            $bill->update([
                'isPaid' => 1,
                'isPartial' => 0,
                'partial_payment' => null,
                'amount_paid' => $this->billSettlementService->inferSettledAmount($bill, $paidAt),
                'date_paid' => $paidAt,
                'payment_method' => $paymentMethod,
                'paid_by_reference_no' => $current->reference_no,
            ]);
        }

        if ($refreshLaterBills) {
            $this->billSettlementService->refreshCarriedArrearsOnLaterBills($covered->first()->fresh());
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, Bill>
     */
    private function olderUnpaidBills(Bill $currentBill)
    {
        $currentBill->loadMissing('reading');
        $accountNo = optional($currentBill->reading)->account_no;
        if ($accountNo === null || trim((string) $accountNo) === '' || empty($currentBill->bill_period_from)) {
            return collect();
        }

        return Bill::query()
            ->with('reading')
            ->where('id', '!=', $currentBill->id)
            ->whereHas('reading', function ($query) use ($accountNo) {
                $query->where('account_no', $accountNo);
            })
            ->where('bill_period_from', '<', $currentBill->bill_period_from)
            ->where('isPaid', 0)
            ->where(function ($query) {
                $query->where('isInstallment', 0)->orWhereNull('isInstallment');
            })
            ->orderBy('bill_period_from')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Bill>
     */
    private function lockOlderUnpaidBills(Bill $current, string $accountNo)
    {
        return self::lockRows(Bill::query()
            ->where('id', '!=', $current->id)
            ->whereHas('reading', function ($query) use ($accountNo) {
                $query->where('account_no', $accountNo);
            })
            ->where('bill_period_from', '<', $current->bill_period_from)
            ->where('isPaid', 0)
            ->where(function ($query) {
                $query->where('isInstallment', 0)->orWhereNull('isInstallment');
            })
            ->orderBy('bill_period_from')
            ->orderBy('id'))
            ->get();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Bill>  $bills
     */
    private function chooseFloorTarget($bills, float $paymentAmount): ?Bill
    {
        $paymentCents = $this->cents($paymentAmount);
        $best = null;
        $bestCents = -1;
        foreach ($bills as $bill) {
            $cents = $this->cents($this->ledgerOutstanding($bill));
            if ($cents <= 0 || $cents > $paymentCents) {
                continue;
            }

            $laterPeriod = $best !== null && (
                (string) $bill->bill_period_from > (string) $best->bill_period_from
                || ((string) $bill->bill_period_from === (string) $best->bill_period_from && (int) $bill->id > (int) $best->id)
            );
            if ($best === null || $cents > $bestCents || ($cents === $bestCents && $laterPeriod)) {
                $best = $bill;
                $bestCents = $cents;
            }
        }

        return $best;
    }

    /**
     * @return array{id: int, label: string, amount: float, period: string}
     */
    private function floorChoice(Bill $bill, ?float $amount = null): array
    {
        $period = $this->billingPeriod($bill);

        return [
            'id' => (int) $bill->id,
            'label' => $period ? $period->format('F') : 'Billing',
            'amount' => $amount ?? $this->ledgerOutstanding($bill),
            'period' => (string) $bill->bill_period_from,
        ];
    }

    private function applyAdvanceToLaterBills(Bill $settledBill, float $advance, Bill $current, string $paymentMethod): void
    {
        $remaining = round($advance, 2);
        if ($this->cents($remaining) <= 0) {
            return;
        }

        $settledBill->loadMissing('reading');
        $accountNo = optional($settledBill->reading)->account_no;
        if ($accountNo === null || trim((string) $accountNo) === '' || empty($settledBill->bill_period_from)) {
            return;
        }

        $laterBills = self::lockRows(Bill::query()
            ->where('id', '!=', $settledBill->id)
            ->whereHas('reading', function ($query) use ($accountNo) {
                $query->where('account_no', $accountNo);
            })
            ->where('bill_period_from', '>', $settledBill->bill_period_from)
            ->where('isPaid', 0)
            ->where(function ($query) {
                $query->where('isInstallment', 0)->orWhereNull('isInstallment');
            })
            ->orderBy('bill_period_from')
            ->orderBy('id'))
            ->get();

        foreach ($laterBills as $bill) {
            if ($this->cents($remaining) <= 0) {
                break;
            }
            $remaining = $this->creditAdvance($bill->fresh(), $remaining, $current, $paymentMethod);
        }

        if ($this->cents($remaining) <= 0) {
            return;
        }

        $holder = ($laterBills->last() ?? $current)->fresh();
        $holder->update([
            'change' => number_format($remaining, 2, '.', ''),
            'isChangeForAdvancePayment' => 1,
        ]);
    }

    private function creditAdvance(Bill $bill, float $remaining, Bill $source, string $paymentMethod): float
    {
        $discount = BillSettlementService::numericBillAttribute($bill, 'discount');
        $basic = max(round((float) ($bill->total ?? 0) - (float) ($bill->previous_unpaid ?? 0), 2), 0);
        $penalty = (float) ($bill->penalty ?? 0);
        if ($remaining > $basic + 0.001 && $penalty > 0) {
            $bill->update([
                'penalty' => 0,
                'hasPenalty' => 0,
                'amount' => max(round((float) ($bill->amount ?? 0) - $penalty, 2), 0),
                'amount_after_due' => max(round((float) ($bill->amount_after_due ?? $bill->amount ?? 0) - $penalty, 2), 0),
            ]);
            $bill->refresh();
        }

        $amountDue = max(round((float) ($bill->total ?? 0) - $discount - $bill->creditedPartialAmount(), 2), 0);
        if ($this->cents($amountDue) <= 0) {
            return $remaining;
        }

        $allocation = MeterService::resolveAdvanceAllocation($amountDue, $remaining);
        $paidAt = now();
        if ($allocation['isPaid']) {
            $bill->update([
                'isPaid' => 1,
                'isPartial' => 0,
                'amount_paid' => number_format(round((float) ($bill->amount_paid ?? 0) + $allocation['amount_paid'], 2), 2, '.', ''),
                'change' => 0,
                'isChangeForAdvancePayment' => 0,
                'date_paid' => $paidAt,
                'payment_method' => $paymentMethod,
                'paid_by_reference_no' => $source->reference_no,
            ]);
            $this->billSettlementService->refreshCarriedArrearsOnLaterBills($bill->fresh());

            return (float) $allocation['change'];
        }

        $credit = round((float) $allocation['amount_paid'], 2);
        $newPartial = round((float) ($bill->partial_payment ?? 0) + $credit, 2);
        $bill->update([
            'partial_payment' => number_format($newPartial, 2, '.', ''),
            'amount_paid' => number_format(round((float) ($bill->amount_paid ?? 0) + $credit, 2), 2, '.', ''),
            'isPaid' => 0,
            'isPartial' => 1,
            'change' => 0,
            'isChangeForAdvancePayment' => 0,
            'date_paid' => $paidAt,
            'payment_method' => $paymentMethod,
        ]);
        PartialPayment::create([
            'reading_id' => $bill->reading_id,
            'partial_payment' => $credit,
            'remaining_balance' => max(round($amountDue - $credit, 2), 0),
        ]);
        $this->billSettlementService->refreshCarriedArrearsOnLaterBills($bill->fresh());

        return 0.0;
    }

    /**
     * The outstanding balance shown for a bill on the concessionaire ledger.
     * Partially paid bills use the remaining balance, not the original amount.
     */
    public function ledgerOutstanding(Bill $bill): float
    {
        if (filter_var($bill->isPaid, FILTER_VALIDATE_BOOLEAN)) {
            return 0.0;
        }

        $amount = (float) ($bill->amount ?? 0);
        $previousUnpaid = (float) ($bill->previous_unpaid ?? 0);
        $total = (float) ($bill->total ?? 0);
        $penalty = (float) ($bill->penalty ?? 0);
        $partialPayment = (float) ($bill->partial_payment ?? 0);
        $amountPaid = (float) ($bill->amount_paid ?? 0);
        $change = (float) ($bill->change ?? 0);
        $discount = BillSettlementService::numericBillAttribute($bill, 'discount');
        $advances = (float) ($bill->advances ?? 0);
        $basicCharge = round($total - $previousUnpaid, 2);
        if ($advances > $basicCharge) {
            $penalty = 0.0;
            $amount = round(max($total - $discount, 0), 2);
        }

        $dueDate = ! empty($bill->due_date) ? Carbon::parse($bill->due_date)->startOfDay() : null;
        $today = Carbon::today();
        $debit = max(0, round($total - $discount - $advances, 2));
        $credit = round(max($amountPaid - $change, $partialPayment - $discount - $advances), 2);
        $balance = round(max(0, $debit - $credit), 2);

        if ((int) $bill->isPartial === 1 || $partialPayment > 0) {
            $balance = ($dueDate && $dueDate->gt($today))
                ? round($total - $credit, 2)
                : round($amount - $partialPayment - $penalty, 2);
        }

        if ($dueDate && $today->gt($dueDate)) {
            $balance += round($penalty, 2);
        }

        return round(max($balance, 0), 2);
    }

    public function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }

    private function billingPeriod(Bill $bill): ?Carbon
    {
        $period = $bill->bill_period_to ?: $bill->bill_period_from;
        if (empty($period)) {
            return null;
        }

        return Carbon::parse($period);
    }

    /**
     * MySQL row locks serialize concurrent allocations.
     * SQLite, used by the isolated test database, rejects FOR UPDATE.
     *
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @return Builder<\Illuminate\Database\Eloquent\Model>
     */
    public static function lockRows(Builder $query): Builder
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $query->lockForUpdate();
        }

        return $query;
    }
}
