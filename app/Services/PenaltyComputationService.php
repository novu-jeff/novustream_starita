<?php

namespace App\Services;

/**
 * Penalty math used when a bill is posted.
 *
 * Percentage rates are stored as a fraction (0.10 means 10 percent) and are
 * multiplied, not divided by 100. The base is the current charge only:
 * total minus arrears minus discount. Arrears are not penalized again.
 */
class PenaltyComputationService
{
    public function penaltyAmount(
        float $total,
        float $previousUnpaid,
        float $discount,
        string $amountType,
        float $rate
    ): float {
        if (strtolower($amountType) === 'percentage') {
            $base = max(round($total - $previousUnpaid - $discount, 2), 0);

            return round($base * $rate, 2);
        }

        return round($rate, 2);
    }

    public function amountAfterDue(float $total, float $discount, float $penalty): float
    {
        return round(max($total - $discount, 0) + $penalty, 2);
    }
}
