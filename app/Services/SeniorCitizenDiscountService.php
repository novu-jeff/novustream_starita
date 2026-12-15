<?php

namespace App\Services;

use App\Models\Discount;
use App\Models\SeniorDiscountHistory;
use Carbon\Carbon;
use InvalidArgumentException;

/**
 * Senior citizen terms are yearly.
 * Adding, renewing, expiring, or removing a term writes history only.
 * Bills already created keep the discount they were given.
 */
class SeniorCitizenDiscountService
{
    public const TYPE_ID = 1;

    public function grant(string $accountNo, ?string $idNo = null, mixed $asOf = null): Discount
    {
        $asOf = $this->day($asOf);
        $existing = $this->find($accountNo);
        if ($existing) {
            if ($idNo !== null && $idNo !== '') {
                $existing->update(['id_no' => $idNo]);
            }

            return $existing->fresh();
        }

        $effective = $asOf->toDateString();
        $expired = $asOf->copy()->endOfYear()->toDateString();
        $discount = Discount::create([
            'account_no' => $accountNo,
            'id_no' => $idNo,
            'discount_type_id' => self::TYPE_ID,
            'effective_date' => $effective,
            'expired_date' => $expired,
        ]);
        $this->record($accountNo, 'added', $effective, $expired, $idNo);

        return $discount;
    }

    public function remove(string $accountNo, mixed $asOf = null): void
    {
        $asOf = $this->day($asOf);
        $existing = $this->find($accountNo);
        if (! $existing) {
            return;
        }

        $plannedEnd = $existing->expired_date
            ? $this->day($existing->expired_date)
            : null;
        $endedOn = ($plannedEnd && $plannedEnd->lt($asOf))
            ? $plannedEnd->toDateString()
            : $asOf->toDateString();

        $this->record(
            $accountNo,
            'removed',
            $existing->effective_date,
            $endedOn,
            $existing->id_no
        );
        $existing->delete();
    }

    public function renew(string $accountNo, mixed $asOf = null): Discount
    {
        $asOf = $this->day($asOf);
        $existing = $this->find($accountNo);
        if (! $existing) {
            throw new InvalidArgumentException('This account has no senior citizen discount to renew.');
        }

        $stillActive = Discount::isActiveOn($existing->effective_date, $existing->expired_date, $asOf);
        if ($stillActive && $existing->expired_date) {
            $effective = $this->day($existing->effective_date)->toDateString();
            $expired = $this->day($existing->expired_date)->addYear()->toDateString();
        } else {
            $effective = $asOf->toDateString();
            $expired = $asOf->copy()->addYear()->subDay()->toDateString();
        }

        $existing->update([
            'effective_date' => $effective,
            'expired_date' => $expired,
        ]);
        $this->record($accountNo, 'renewed', $effective, $expired, $existing->id_no);

        return $existing->fresh();
    }

    /**
     * Give an existing senior discount its first history row from the dates already stored.
     * Does not change the discount or any bill.
     */
    public function backfillMissingHistory(): int
    {
        $recorded = 0;

        Discount::query()
            ->where('discount_type_id', self::TYPE_ID)
            ->orderBy('id')
            ->each(function (Discount $discount) use (&$recorded) {
                $hasHistory = SeniorDiscountHistory::query()
                    ->where('account_no', $discount->account_no)
                    ->exists();
                if ($hasHistory) {
                    return;
                }

                SeniorDiscountHistory::create([
                    'account_no' => $discount->account_no,
                    'id_no' => $discount->id_no,
                    'action' => 'added',
                    'effective_date' => $discount->effective_date,
                    'expired_date' => $discount->expired_date,
                    'recorded_at' => $discount->created_at ?? now(),
                ]);
                $recorded++;
            });

        return $recorded;
    }

    /**
     * Record discounts whose end date has passed.
     * The discount row stays so it can be renewed. No bill is changed.
     */
    public function expireDue(mixed $asOf = null): int
    {
        $asOf = $this->day($asOf);
        $recorded = 0;

        Discount::query()
            ->where('discount_type_id', self::TYPE_ID)
            ->whereNotNull('expired_date')
            ->orderBy('id')
            ->each(function (Discount $discount) use ($asOf, &$recorded) {
                if ($this->day($discount->expired_date)->gte($asOf)) {
                    return;
                }
                if ($this->alreadyExpired($discount)) {
                    return;
                }

                $this->record(
                    $discount->account_no,
                    'expired',
                    $discount->effective_date,
                    $this->day($discount->expired_date)->toDateString(),
                    $discount->id_no
                );
                $recorded++;
            });

        return $recorded;
    }

    public function moveAccount(string $fromAccountNo, string $toAccountNo): void
    {
        if ($fromAccountNo === $toAccountNo) {
            return;
        }

        Discount::query()
            ->where('account_no', $fromAccountNo)
            ->where('discount_type_id', self::TYPE_ID)
            ->update(['account_no' => $toAccountNo]);

        SeniorDiscountHistory::query()
            ->where('account_no', $fromAccountNo)
            ->update(['account_no' => $toAccountNo]);
    }

    public function rememberImported(string $accountNo, ?string $idNo, ?string $effectiveDate, ?string $expiredDate, bool $created): void
    {
        $action = $created ? 'added' : 'renewed';
        $latest = SeniorDiscountHistory::query()
            ->where('account_no', $accountNo)
            ->latest('id')
            ->first();
        if (
            $latest
            && (string) $latest->effective_date === (string) $effectiveDate
            && (string) $latest->expired_date === (string) $expiredDate
        ) {
            return;
        }

        $this->record($accountNo, $action, $effectiveDate, $expiredDate, $idNo);
    }

    /**
     * @return array<int, array{id: int, action: string, effective_date: ?string, expired_date: ?string, recorded_at: ?string, id_no: ?string}>
     */
    public function history(string $accountNo): array
    {
        return SeniorDiscountHistory::query()
            ->where('account_no', $accountNo)
            ->orderByDesc('id')
            ->get()
            ->map(function (SeniorDiscountHistory $row) {
                return [
                    'id' => (int) $row->id,
                    'action' => $row->action,
                    'effective_date' => $row->effective_date,
                    'expired_date' => $row->expired_date,
                    'recorded_at' => optional($row->recorded_at)->toDateTimeString(),
                    'id_no' => $row->id_no,
                ];
            })
            ->all();
    }

    public function record(string $accountNo, string $action, mixed $effectiveDate, mixed $expiredDate, ?string $idNo = null): SeniorDiscountHistory
    {
        return SeniorDiscountHistory::create([
            'account_no' => $accountNo,
            'id_no' => $idNo,
            'action' => $action,
            'effective_date' => $effectiveDate ? $this->day($effectiveDate)->toDateString() : null,
            'expired_date' => $expiredDate ? $this->day($expiredDate)->toDateString() : null,
            'recorded_at' => now(),
        ]);
    }

    private function find(string $accountNo): ?Discount
    {
        return Discount::query()
            ->where('account_no', $accountNo)
            ->where('discount_type_id', self::TYPE_ID)
            ->first();
    }

    private function alreadyExpired(Discount $discount): bool
    {
        return SeniorDiscountHistory::query()
            ->where('account_no', $discount->account_no)
            ->where('action', 'expired')
            ->where('effective_date', $discount->effective_date ? $this->day($discount->effective_date)->toDateString() : null)
            ->where('expired_date', $this->day($discount->expired_date)->toDateString())
            ->exists();
    }

    private function day(mixed $value): Carbon
    {
        return Carbon::parse($value ?? now())->startOfDay();
    }
}
