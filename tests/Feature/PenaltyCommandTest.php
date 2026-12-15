<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\PaymentBreakdownPenalty;
use App\Models\PenaltyExemption;
use App\Models\Reading;
use Tests\Support\FinancialSchema;
use Tests\TestCase;

class PenaltyCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FinancialSchema::install();
        FinancialSchema::clear();

        PaymentBreakdownPenalty::create([
            'due_from' => '1',
            'due_to' => '*',
            'amount_type' => 'percentage',
            'amount' => 0.10,
        ]);
    }

    public function test_dry_run_does_not_write_and_execute_uses_the_posting_formula(): void
    {
        $bill = $this->overdueBill('3001', 'PEN-1');

        $this->artisan('app:manage-penalties', ['--as-of' => '2026-07-15'])
            ->assertSuccessful();

        $bill->refresh();
        $this->assertSame(0.0, (float) $bill->penalty);
        $this->assertSame(500.0, (float) $bill->amount_after_due);

        $this->artisan('app:manage-penalties', [
            '--as-of' => '2026-07-15',
            '--execute' => true,
        ])->assertSuccessful();

        $bill->refresh();
        $this->assertSame(30.0, (float) $bill->penalty);
        $this->assertSame(530.0, (float) $bill->amount_after_due);
        $this->assertSame(500.0, (float) $bill->amount);
        $this->assertTrue($bill->hasPenalty);
    }

    public function test_a_bill_is_not_penalized_before_the_due_date(): void
    {
        $bill = $this->overdueBill('3002', 'PEN-2');

        $this->artisan('app:manage-penalties', [
            '--as-of' => '2026-06-12',
            '--execute' => true,
        ])->assertSuccessful();

        $bill->refresh();
        $this->assertSame(0.0, (float) $bill->penalty);
    }

    public function test_exempt_accounts_and_already_penalized_bills_are_skipped(): void
    {
        $exempt = $this->overdueBill('3003', 'PEN-EXEMPT');
        PenaltyExemption::create([
            'account_no' => '3003',
            'penalty_exemption_type_id' => 2,
        ]);

        $already = $this->overdueBill('3004', 'PEN-DONE', [
            'penalty' => '15.00',
            'hasPenalty' => 1,
            'amount_after_due' => '515.00',
        ]);

        $this->artisan('app:manage-penalties', [
            '--as-of' => '2026-07-15',
            '--execute' => true,
        ])->assertSuccessful();

        $exempt->refresh();
        $already->refresh();
        $this->assertSame(0.0, (float) $exempt->penalty);
        $this->assertSame(15.0, (float) $already->penalty);
    }

    public function test_production_execute_requires_force(): void
    {
        $bill = $this->overdueBill('3005', 'PEN-PROD');
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('app:manage-penalties', [
            '--as-of' => '2026-07-15',
            '--execute' => true,
        ])->assertFailed();

        $bill->refresh();
        $this->assertSame(0.0, (float) $bill->penalty);
    }

    private function overdueBill(string $accountNo, string $reference, array $overrides = []): Bill
    {
        $reading = Reading::create([
            'account_no' => $accountNo,
            'previous_reading' => '0',
            'present_reading' => '5',
            'consumption' => '5',
        ]);

        return Bill::create(array_merge([
            'reading_id' => $reading->id,
            'reference_no' => $reference,
            'bill_period_from' => '2026-06-01',
            'bill_period_to' => '2026-06-30',
            'previous_unpaid' => '200.00',
            'total' => '500.00',
            'discount' => '0',
            'penalty' => '0',
            'amount' => '500.00',
            'amount_after_due' => '500.00',
            'due_date' => '2026-07-01',
            'isPaid' => 0,
            'isPartial' => 0,
            'isInstallment' => 0,
            'hasPenalty' => 0,
        ], $overrides));
    }
}
