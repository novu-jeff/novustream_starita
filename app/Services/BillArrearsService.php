<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillBreakdown;
use App\Models\Installment;
use App\Models\PartialPayment;
use App\Models\Reading;
use Illuminate\Support\Facades\Schema;

class BillArrearsService
{
    /**
     * Find the newest bill with a positive ledger balance for an account.
     * Bills must be ordered newest first, matching the ledger's balance rule.
     *
     * @return array{bill: Bill, balance: float}|null
     */
    public function latestOutstandingBill(iterable $bills): ?array
    {
        $carriedBalanceFallback = null;
        $isLatestBill = true;

        foreach ($bills as $bill) {
            if ($isLatestBill && (int) $bill->isPaid === 1) {
                return null;
            }
            $isLatestBill = false;

            if ((int) $bill->isPaid === 1) {
                continue;
            }

            $amountAfterDue = (float) ($bill->amount_after_due ?? 0);
            $billAmount = (float) ($bill->amount ?? 0);
            $payableAmount = $amountAfterDue > 0 ? $amountAfterDue : $billAmount;
            $credit = round(max(
                (float) ($bill->amount_paid ?? 0) - (float) ($bill->change ?? 0),
                (float) ($bill->partial_payment ?? 0)
            ), 2);
            $balance = max(0, round($payableAmount - $credit, 2));

            if ($carriedBalanceFallback === null) {
                if ($balance > 0) {
                    $carriedBalanceFallback = [
                        'bill' => $bill,
                        'balance' => $balance,
                    ];
                }
            }

            if ($balance > 0) {
                return [
                    'bill' => $bill,
                    'balance' => $balance,
                ];
            }
        }

        return $carriedBalanceFallback;
    }

    public function updateReviewedArrears(Bill $bill, float $arrears, float $basicCharge): void
    {
        $arrears = round(max(0, $arrears), 2);
        $basicCharge = round(max(0, $basicCharge), 2);
        $penalty = round($basicCharge * 0.10, 2);
        $total = round($arrears + $basicCharge, 2);
        $amountAfterDue = round($total + $penalty, 2);

        $bill->fill([
            'previous_unpaid' => $arrears,
            'total' => $total,
            'penalty' => $penalty,
            'hasPenalty' => $penalty > 0,
            'amount' => $amountAfterDue,
            'amount_after_due' => $amountAfterDue,
        ]);

        if ($bill->exists) {
            $bill->save();

            BillBreakdown::updateOrCreate([
                'bill_id' => $bill->id,
                'name' => 'Basic Charge',
            ], [
                'amount' => number_format($basicCharge, 2, '.', ''),
                'description' => 'Updated during account activation',
            ]);
        }
    }

    /**
     * Remaining balance to carry into the next bill.
     *
     * Uses only the latest unpaid/partial bill and credits both
     * `bill.partial_payment` and the `partial_payments` table.
     *
     * @return array{remaining_unpaid: float, credited_partial: float, source_bill: ?Bill}
     */
    public function carriedArrearsForAccount(string $accountNo, array $options = []): array
    {
        if (!empty($options['force_zero_arrears'])) {
            return $this->emptyResult();
        }

        $readingIds = Reading::where('account_no', trim($accountNo))
            ->where('isReRead', 0)
            ->pluck('id');

        if ($readingIds->isEmpty()) {
            return $this->emptyResult();
        }

        $mostRecentBill = Bill::whereIn('reading_id', $readingIds)
            ->orderByDesc('bill_period_to')
            ->first();

        $latestUnpaidBill = null;
        $credited = 0.0;
        $remaining = 0.0;
        $mostRecentIsSettled = $mostRecentBill
            && (bool) $mostRecentBill->isPaid
            && !(bool) $mostRecentBill->isPartial;

        if (! $mostRecentIsSettled) {
            $latestUnpaidBill = Bill::whereIn('reading_id', $readingIds)
                ->where(function ($q) {
                    $q->where('isPaid', 0)
                        ->orWhere('isPartial', 1);
                })
                ->orderByDesc('bill_period_to')
                ->orderByDesc('id')
                ->first();

            if ($latestUnpaidBill) {
                $credited = $this->creditedPartial($latestUnpaidBill);
                $remaining = $this->remainingUnpaid($latestUnpaidBill, $credited);
            }
        }

        $remaining += $this->additionalInstallmentArrears($accountNo);

        return [
            'remaining_unpaid' => round($remaining, 2),
            'credited_partial' => round($credited, 2),
            'source_bill' => $latestUnpaidBill,
        ];
    }

    public function creditedPartial(Bill $bill): float
    {
        $fromColumns = $bill->creditedPartialAmount();
        $fromTable = 0.0;
        if ($bill->reading_id && Schema::hasTable('partial_payments')) {
            $fromTable = (float) PartialPayment::where('reading_id', $bill->reading_id)->sum('partial_payment');
        }

        return max($fromColumns, $fromTable, 0);
    }

    public function remainingUnpaid(Bill $bill, ?float $credited = null): float
    {
        if (
            filter_var($bill->isPaid, FILTER_VALIDATE_BOOLEAN)
            && !filter_var($bill->isPartial, FILTER_VALIDATE_BOOLEAN)
        ) {
            return 0.0;
        }

        $credited ??= $this->creditedPartial($bill);

        $amountAfterDue = (float) ($bill->amount_after_due ?? 0);

        $payableAmount = $amountAfterDue > 0
            ? $amountAfterDue
            : (float) ($bill->amount ?? 0);

        $advances = (float) ($bill->advances ?? 0);

        return max(
            round($payableAmount - $credited - $advances, 2),
            0
        );
    }

    /**
     * The next installment slice that is not already inside an existing bill.
     * The bill that starts the plan already holds the first monthly amount.
     * Each later bill adds one unpaid slice on top of the carried balance.
     */
    public function additionalInstallmentArrears(string $accountNo, ?string $beforePeriod = null, ?string $excludeReference = null): float
    {
        $installment = Installment::query()
            ->where('status', 'active')
            ->whereHas('bill.reading', function ($query) use ($accountNo) {
                $query->where('account_no', trim($accountNo));
            })
            ->with(['bill', 'schedules' => function ($query) {
                $query->orderBy('month_no');
            }])
            ->first();

        if (! $installment || ! $installment->bill || ! $installment->bill->bill_period_to) {
            return 0.0;
        }

        $consumed = Bill::query()
            ->whereHas('reading', function ($query) use ($accountNo) {
                $query->where('account_no', trim($accountNo));
            })
            ->where('bill_period_to', '>=', $installment->bill->bill_period_to);

        if ($beforePeriod) {
            $consumed->where('bill_period_to', '<', $beforePeriod);
        }

        if ($excludeReference) {
            $consumed->where('reference_no', '!=', $excludeReference);
        }

        $slotsConsumed = $consumed->count();

        $next = $installment->schedules->first(function ($schedule) use ($slotsConsumed) {
            return ! (bool) $schedule->is_paid && (int) $schedule->month_no > $slotsConsumed;
        });

        return $next ? round((float) $next->amount, 2) : 0.0;
    }

    private function emptyResult(): array
    {
        return [
            'remaining_unpaid' => 0.0,
            'credited_partial' => 0.0,
            'source_bill' => null,
        ];
    }
}
