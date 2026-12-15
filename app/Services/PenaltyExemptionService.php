<?php

namespace App\Services;

use App\Models\PenaltyExemption;
use Carbon\Carbon;

/**
 * Same exemption rule used when a bill is posted.
 *
 * Type id 2 applies with no date window (permanent in the current data).
 * Type id 1 applies only from effective_date through expired_date.
 * The ids are what bill posting checks. The type name is not re-read here.
 */
class PenaltyExemptionService
{
    public function isExempt(string $accountNo, $asOf = null): bool
    {
        $accountNo = trim($accountNo);
        if ($accountNo === '') {
            return false;
        }

        $asOf = $asOf instanceof Carbon
            ? $asOf->copy()->startOfDay()
            : ($asOf ? Carbon::parse($asOf)->startOfDay() : Carbon::today());

        return PenaltyExemption::query()
            ->where('account_no', $accountNo)
            ->where(function ($query) use ($asOf) {
                $query->where('penalty_exemption_type_id', 2)
                    ->orWhere(function ($query) use ($asOf) {
                        $query->where('penalty_exemption_type_id', 1)
                            ->whereDate('effective_date', '<=', $asOf->toDateString())
                            ->where(function ($query) use ($asOf) {
                                $query->whereNull('expired_date')
                                    ->orWhereDate('expired_date', '>=', $asOf->toDateString());
                            });
                    });
            })
            ->exists();
    }
}
