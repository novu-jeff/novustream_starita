<?php

namespace App\Console\Commands;

use App\Services\SeniorCitizenDiscountService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ExpireSeniorDiscounts extends Command
{
    protected $signature = 'senior-discounts:expire {--date= : Record expirations as of this date}';

    protected $description = 'Record senior citizen discounts whose yearly term has ended. Existing bills are left unchanged.';

    public function handle(SeniorCitizenDiscountService $discounts): int
    {
        $asOf = $this->option('date')
            ? Carbon::parse($this->option('date'))
            : now();
        $backfilled = $discounts->backfillMissingHistory();
        $recorded = $discounts->expireDue($asOf);

        $this->info($backfilled.' existing senior citizen discount'.($backfilled === 1 ? '' : 's').' added to history.');
        $this->info($recorded.' senior citizen discount'.($recorded === 1 ? '' : 's').' recorded as expired. Existing bills were not changed.');

        return self::SUCCESS;
    }
}
