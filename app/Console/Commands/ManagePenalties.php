<?php

namespace App\Console\Commands;

use App\Models\Bill;
use App\Services\BillSettlementService;
use App\Services\PaymentBreakdownService;
use App\Services\PenaltyComputationService;
use App\Services\PenaltyExemptionService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ManagePenalties extends Command
{
    protected $signature = 'app:manage-penalties
        {--execute : Write penalty amounts. Omit this for a dry run.}
        {--force : Required with --execute when APP_ENV is production.}
        {--as-of= : Date to treat as today, Y-m-d, in the application timezone.}';

    protected $description = 'Apply overdue penalties using the bill-posting formula. Dry-run unless --execute is passed.';

    public function handle(
        PenaltyComputationService $computation,
        PenaltyExemptionService $exemptions
    ): int {
        $execute = (bool) $this->option('execute');
        $asOf = $this->asOf();

        if ($execute && app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to write penalties in production without --force. Run a dry run first and review it.');

            return self::FAILURE;
        }

        $penalties = PaymentBreakdownService::getPenalty();
        if ($penalties === null || count($penalties) === 0) {
            $this->warn('No penalty schedule rows found. Nothing to do.');

            return self::SUCCESS;
        }

        $summary = [
            'examined' => 0,
            'would_apply' => 0,
            'applied' => 0,
            'skipped_paid' => 0,
            'skipped_already_penalized' => 0,
            'skipped_not_due' => 0,
            'skipped_exempt' => 0,
            'skipped_installment' => 0,
            'skipped_no_tier' => 0,
            'skipped_invalid_amount' => 0,
            'skipped_no_account' => 0,
            'skipped_covered_by_advance' => 0,
        ];

        $samples = [];

        Bill::query()
            ->with('reading')
            ->where('isPaid', false)
            ->orderBy('id')
            ->chunkById(100, function ($bills) use ($computation, $exemptions, $penalties, $asOf, $execute, &$summary, &$samples) {
                foreach ($bills as $bill) {
                    $summary['examined']++;
                    $decision = $this->decide($bill, $computation, $exemptions, $penalties, $asOf);

                    if ($decision['apply']) {
                        $summary['would_apply']++;
                        if (count($samples) < 25) {
                            $samples[] = $decision['sample'];
                        }
                        if ($execute) {
                            $bill->update([
                                'penalty' => number_format($decision['penalty'], 2, '.', ''),
                                'amount_after_due' => number_format($decision['amount_after_due'], 2, '.', ''),
                                'hasPenalty' => $decision['penalty'] > 0,
                            ]);
                            $summary['applied']++;
                        }
                    } else {
                        $summary[$decision['counter']]++;
                    }
                }
            });

        $mode = $execute ? 'execute' : 'dry-run';
        $this->info('Penalty '.$mode.' as of '.$asOf->toDateString().' ('.$asOf->timezoneName.').');
        foreach ($summary as $key => $value) {
            $this->line(str_replace('_', ' ', $key).': '.$value);
        }

        if ($samples !== []) {
            $this->newLine();
            $this->table(
                ['reference', 'due', 'days', 'old penalty', 'new penalty', 'old after due', 'new after due'],
                $samples
            );
        }

        if (! $execute) {
            $this->warn('Dry run only. No bills were updated. Pass --execute to write. Production also requires --force.');
        }

        Log::info('Penalty command finished', [
            'mode' => $mode,
            'as_of' => $asOf->toDateString(),
            'examined' => $summary['examined'],
            'would_apply' => $summary['would_apply'],
            'applied' => $summary['applied'],
            'skipped_exempt' => $summary['skipped_exempt'],
            'skipped_already_penalized' => $summary['skipped_already_penalized'],
        ]);

        return self::SUCCESS;
    }

    private function asOf(): Carbon
    {
        $timezone = (string) config('app.timezone', 'Asia/Manila');
        $given = $this->option('as-of');

        if ($given) {
            return Carbon::parse($given, $timezone)->startOfDay();
        }

        return Carbon::now($timezone)->startOfDay();
    }

    /**
     * @return array{apply: bool, counter: string, penalty?: float, amount_after_due?: float, sample?: array<int, string>}
     */
    private function decide(
        Bill $bill,
        PenaltyComputationService $computation,
        PenaltyExemptionService $exemptions,
        $penalties,
        Carbon $asOf
    ): array {
        if ($bill->isPaid) {
            return ['apply' => false, 'counter' => 'skipped_paid'];
        }

        if ($bill->isInstallment) {
            return ['apply' => false, 'counter' => 'skipped_installment'];
        }

        $existingPenalty = BillSettlementService::numericBillAttribute($bill, 'penalty');
        if ($bill->hasPenalty || $existingPenalty > 0) {
            return ['apply' => false, 'counter' => 'skipped_already_penalized'];
        }

        if (empty($bill->due_date)) {
            return ['apply' => false, 'counter' => 'skipped_not_due'];
        }

        try {
            $due = Carbon::parse($bill->due_date, $asOf->timezoneName)->startOfDay();
        } catch (\Throwable $e) {
            return ['apply' => false, 'counter' => 'skipped_invalid_amount'];
        }

        if ($asOf->lte($due)) {
            return ['apply' => false, 'counter' => 'skipped_not_due'];
        }

        $accountNo = trim((string) optional($bill->reading)->account_no);
        if ($accountNo === '') {
            return ['apply' => false, 'counter' => 'skipped_no_account'];
        }

        if ($exemptions->isExempt($accountNo, $asOf)) {
            return ['apply' => false, 'counter' => 'skipped_exempt'];
        }

        $total = BillSettlementService::numericBillAttribute($bill, 'total');
        $previous = BillSettlementService::numericBillAttribute($bill, 'previous_unpaid');
        $discount = BillSettlementService::numericBillAttribute($bill, 'discount');
        $advances = BillSettlementService::numericBillAttribute($bill, 'advances');
        $basicCharge = round($total - $previous, 2);
        if ($advances > $basicCharge) {
            return ['apply' => false, 'counter' => 'skipped_covered_by_advance'];
        }
        if ($this->storedMoneyIsInvalid($bill, 'total') || $this->storedMoneyIsInvalid($bill, 'previous_unpaid') || $this->storedMoneyIsInvalid($bill, 'discount')) {
            return ['apply' => false, 'counter' => 'skipped_invalid_amount'];
        }

        $dueCount = (int) $due->diffInDays($asOf);
        $tier = $this->findPenaltyForDueCount($penalties, $dueCount);
        if ($tier === null) {
            return ['apply' => false, 'counter' => 'skipped_no_tier'];
        }

        $penalty = $computation->penaltyAmount(
            $total,
            $previous,
            $discount,
            (string) $tier->amount_type,
            (float) $tier->amount
        );
        $amountAfterDue = $computation->amountAfterDue($total, $discount, $penalty);

        return [
            'apply' => true,
            'counter' => 'would_apply',
            'penalty' => $penalty,
            'amount_after_due' => $amountAfterDue,
            'sample' => [
                (string) $bill->reference_no,
                $due->toDateString(),
                (string) $dueCount,
                number_format($existingPenalty, 2, '.', ''),
                number_format($penalty, 2, '.', ''),
                number_format(BillSettlementService::numericBillAttribute($bill, 'amount_after_due'), 2, '.', ''),
                number_format($amountAfterDue, 2, '.', ''),
            ],
        ];
    }

    /**
     * A blank money column is zero. A non-numeric column is invalid.
     */
    private function storedMoneyIsInvalid(Bill $bill, string $key): bool
    {
        $raw = $bill->getAttributes()[$key] ?? null;
        if ($raw === null || trim((string) $raw) === '') {
            return false;
        }

        return ! is_numeric(str_replace([',', ' '], '', (string) $raw));
    }

    private function findPenaltyForDueCount($penalties, int $dueCount)
    {
        foreach ($penalties as $penalty) {
            $from = (int) $penalty->due_from;
            $to = $penalty->due_to === '*' ? PHP_INT_MAX : (int) $penalty->due_to;

            if ($dueCount >= $from && $dueCount <= $to) {
                return $penalty;
            }
        }

        return null;
    }
}
