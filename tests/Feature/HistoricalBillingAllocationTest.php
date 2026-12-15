<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillBreakdown;
use App\Models\PartialPayment;
use App\Models\Reading;
use App\Services\BillSettlementService;
use App\Services\PartialPaymentAllocationService;
use Carbon\Carbon;
use RuntimeException;
use Tests\Support\FinancialSchema;
use Tests\TestCase;

class HistoricalBillingAllocationTest extends TestCase
{
    private PartialPaymentAllocationService $allocator;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:00:00');
        FinancialSchema::install();
        FinancialSchema::clear();
        $this->allocator = app(PartialPaymentAllocationService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_july_outstanding_matches_the_ledger_balance_and_excludes_paid_bills(): void
    {
        [$april, $july, $august, $december] = $this->exampleChain('3010');

        $this->assertMoney(1957.45, $this->allocator->ledgerOutstanding($april));
        $this->assertMoney(3988.49, $this->allocator->ledgerOutstanding($july));
        $this->assertMoney(2194.50, $this->allocator->ledgerOutstanding($august));
        $this->assertMoney(5004.60, $this->allocator->ledgerOutstanding($december));

        $choices = $this->allocator->historicalBillingChoices($december);
        $labels = array_column($choices, 'label');
        $this->assertContains('July', $labels);
        $this->assertNotContains('March', $labels);
        $this->assertMoney(3988.49, $choices[array_search('July', $labels, true)]['amount']);
    }

    public function test_payment_matching_july_settles_through_july_and_recalculates_later_bills(): void
    {
        [$april, $may, $june, $july, $august, $september, $october, $november, $december] = $this->exampleChain('3011', true);
        BillBreakdown::create([
            'bill_id' => $august->id,
            'name' => 'Previous Balance',
            'amount' => '3988.49',
        ]);
        BillBreakdown::create([
            'bill_id' => $december->id,
            'name' => 'Previous Balance',
            'amount' => '4424.20',
        ]);
        $october->update(['discount' => '15.00']);

        $this->allocator->applyHistoricalBillingPayment($december, $july->id, 3988.49);

        foreach ([$april, $may, $june, $july] as $settled) {
            $settled->refresh();
            $this->assertSame(1, (int) $settled->isPaid);
            $this->assertSame(0, (int) $settled->isPartial);
            $this->assertSame('DEC-3011', $settled->paid_by_reference_no);
        }
        $july->refresh();
        $this->assertMoney(3988.49, $july->amount_paid);

        $august->refresh();
        $this->assertSame(0, (int) $august->isPaid);
        $this->assertTrue((bool) $august->isPartial);
        $this->assertMoney(2595.89, $august->partial_payment);
        $this->assertMoney(72.9, $august->penalty);
        $this->assertMoney(0.0, $august->previous_unpaid);
        $this->assertMoney(729.0, $august->total);
        $this->assertMoney(801.9, $august->amount);
        $this->assertMoney(0.0, BillBreakdown::where('bill_id', $august->id)->where('name', 'Previous Balance')->value('amount'));

        $september->refresh();
        $this->assertMoney(0.0, $september->previous_unpaid);
        $this->assertMoney(633.0, $september->total);
        $this->assertMoney(63.30, $september->penalty);
        $this->assertSame(0, (int) $september->isPaid);

        $december->refresh();
        $this->assertSame(0, (int) $december->isPaid);
        $this->assertSame(0, (int) $december->isPartial);
        $this->assertNull($december->partial_payment);
        $this->assertMoney(2229.70, $december->previous_unpaid);
        $this->assertMoney(2810.10, $december->total);
        $this->assertMoney(2868.14, $december->amount);
        $this->assertMoney(58.04, $december->penalty);
        $this->assertMoney(2229.70, BillBreakdown::where('bill_id', $december->id)->where('name', 'Previous Balance')->value('amount'));

        $october->refresh();
        $november->refresh();
        $this->assertMoney(15.00, BillSettlementService::numericBillAttribute($october, 'discount'));
        $this->assertMoney(66.50, $october->penalty);
        $this->assertMoney(696.30, $october->previous_unpaid);
        $this->assertMoney(1427.80, $november->previous_unpaid);
        $this->assertSame(1, (int) Bill::where('reference_no', 'MAR-3011')->value('isPaid'));
        $this->assertSame(0, PartialPayment::where('reading_id', $december->reading_id)->count());
    }

    public function test_a_partial_bill_matches_its_remaining_balance_not_the_original_amount(): void
    {
        [, , , , $august, , , , $december] = $this->exampleChain('3012', true);

        $choices = collect($this->allocator->historicalBillingChoices($december));
        $match = $choices->firstWhere('id', $august->id);

        $this->assertNotNull($match);
        $this->assertMoney(2194.50, $match['amount']);
        $this->assertNotEquals(4790.39, round($match['amount'], 2));
    }

    public function test_a_slightly_different_amount_is_rejected_and_changes_nothing(): void
    {
        [$april, $july, $august, $december] = $this->exampleChain('3013');

        try {
            $this->allocator->applyHistoricalBillingPayment($december, $july->id, 3988.50);
            $this->fail('A one-cent difference was accepted.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('does not match', $e->getMessage());
        }

        $april->refresh();
        $july->refresh();
        $august->refresh();
        $this->assertSame(0, (int) $april->isPaid);
        $this->assertSame(0, (int) $july->isPaid);
        $this->assertMoney(3988.49, $august->previous_unpaid);
        $this->assertMoney(2595.89, $august->partial_payment);
    }

    public function test_the_current_arrears_amount_stays_on_the_previous_billing_option(): void
    {
        [, , , , , , , , $december] = $this->exampleChain('3014', true);
        $choices = $this->allocator->historicalBillingChoices($december);
        $amounts = array_map(fn ($choice) => $this->allocator->cents($choice['amount']), $choices);

        $this->assertNotContains($this->allocator->cents(4424.20), $amounts);

        $november = Bill::where('reference_no', 'NOV-3014')->first();
        $this->expectException(\InvalidArgumentException::class);
        $this->allocator->applyHistoricalBillingPayment($december, $november->id, 4424.20);
    }

    public function test_a_second_submission_does_not_apply_the_payment_again(): void
    {
        [, , , $july, $august, , , , $december] = $this->exampleChain('3015', true);

        $this->allocator->applyHistoricalBillingPayment($december, $july->id, 3988.49);
        $august->refresh();
        $remaining = (float) $august->previous_unpaid;

        try {
            $this->allocator->applyHistoricalBillingPayment($december->fresh(), $july->id, 3988.49);
            $this->fail('The same billing was settled twice.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already paid', $e->getMessage());
        }

        $august->refresh();
        $this->assertMoney($remaining, $august->previous_unpaid);
        $this->assertSame(1, (int) $july->fresh()->isPaid);
    }

    public function test_a_failed_allocation_rolls_back_every_bill(): void
    {
        [$april, $july, $august, $december] = $this->exampleChain('3016');
        $stop = true;
        Bill::updated(function () use (&$stop) {
            if ($stop) {
                throw new RuntimeException('stopped');
            }
        });

        try {
            $this->allocator->applyHistoricalBillingPayment($december, $july->id, 3988.49);
            $this->fail('The allocation continued after a failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('stopped', $e->getMessage());
        } finally {
            $stop = false;
        }

        $april->refresh();
        $july->refresh();
        $august->refresh();
        $december->refresh();
        $this->assertSame(0, (int) $april->isPaid);
        $this->assertSame(0, (int) $july->isPaid);
        $this->assertMoney(3988.49, $august->previous_unpaid);
        $this->assertMoney(2595.89, $august->partial_payment);
        $this->assertMoney(4424.20, $december->previous_unpaid);
    }

    private function assertMoney(float $expected, mixed $actual): void
    {
        $this->assertEqualsWithDelta($expected, (float) $actual, 0.001);
    }

    /**
     * @return array<int, Bill>
     */
    private function exampleChain(string $accountNo, bool $withMiddleMonths = false): array
    {
        $march = $this->bill($this->reading($accountNo), [
            'reference_no' => 'MAR-'.$accountNo,
            'bill_period_from' => '2026-02-04',
            'bill_period_to' => '2026-03-02',
            'previous_unpaid' => '1257.30',
            'total' => '1922.30',
            'amount' => '1922.30',
            'amount_after_due' => '1922.30',
            'amount_paid' => '1922.30',
            'isPaid' => 1,
            'due_date' => '2026-03-16',
        ]);

        $april = $this->bill($this->reading($accountNo), [
            'reference_no' => 'APR-'.$accountNo,
            'bill_period_from' => '2026-03-02',
            'bill_period_to' => '2026-04-04',
            'previous_unpaid' => '0',
            'total' => '1779.50',
            'amount' => '1957.45',
            'amount_after_due' => '1957.45',
            'penalty' => '177.95',
            'due_date' => '2026-04-17',
        ]);

        $may = null;
        $june = null;
        if ($withMiddleMonths) {
            $may = $this->bill($this->reading($accountNo), [
                'reference_no' => 'MAY-'.$accountNo,
                'bill_period_from' => '2026-04-04',
                'bill_period_to' => '2026-05-04',
                'previous_unpaid' => '1957.45',
                'total' => '2537.85',
                'amount' => '2595.89',
                'amount_after_due' => '2595.89',
                'penalty' => '58.04',
                'due_date' => '2026-05-18',
            ]);
            $june = $this->bill($this->reading($accountNo), [
                'reference_no' => 'JUN-'.$accountNo,
                'bill_period_from' => '2026-04-05',
                'bill_period_to' => '2026-06-01',
                'previous_unpaid' => '2595.89',
                'total' => '3228.89',
                'amount' => '3292.19',
                'amount_after_due' => '3292.19',
                'penalty' => '63.30',
                'due_date' => '2026-06-16',
            ]);
        }

        $julyPrevious = $withMiddleMonths ? '3292.19' : '1957.45';
        $july = $this->bill($this->reading($accountNo), [
            'reference_no' => 'JUL-'.$accountNo,
            'bill_period_from' => '2026-06-01',
            'bill_period_to' => '2026-07-01',
            'previous_unpaid' => $julyPrevious,
            'total' => '3925.19',
            'amount' => '3988.49',
            'amount_after_due' => '3988.49',
            'penalty' => '63.30',
            'due_date' => '2026-07-15',
        ]);

        $august = $this->bill($this->reading($accountNo), [
            'reference_no' => 'AUG-'.$accountNo,
            'bill_period_from' => '2026-07-01',
            'bill_period_to' => '2026-08-03',
            'previous_unpaid' => '3988.49',
            'total' => '4717.49',
            'amount' => '4790.39',
            'amount_after_due' => '4790.39',
            'amount_paid' => '2595.89',
            'partial_payment' => '2595.89',
            'penalty' => '72.90',
            'isPartial' => 1,
            'due_date' => '2026-08-18',
        ]);

        $september = $this->bill($this->reading($accountNo), [
            'reference_no' => 'SEP-'.$accountNo,
            'bill_period_from' => '2026-08-03',
            'bill_period_to' => '2026-09-01',
            'previous_unpaid' => '2194.50',
            'total' => '2827.50',
            'amount' => '2890.80',
            'amount_after_due' => '2890.80',
            'penalty' => '63.30',
            'due_date' => '2026-09-15',
        ]);

        $october = $this->bill($this->reading($accountNo), [
            'reference_no' => 'OCT-'.$accountNo,
            'bill_period_from' => '2026-09-01',
            'bill_period_to' => '2026-10-01',
            'previous_unpaid' => '2890.80',
            'total' => '3555.80',
            'amount' => '3622.30',
            'amount_after_due' => '3622.30',
            'penalty' => '66.50',
            'due_date' => '2026-10-15',
        ]);

        $november = $this->bill($this->reading($accountNo), [
            'reference_no' => 'NOV-'.$accountNo,
            'bill_period_from' => '2026-10-01',
            'bill_period_to' => '2026-11-03',
            'previous_unpaid' => '3622.30',
            'total' => '4351.30',
            'amount' => '4424.20',
            'amount_after_due' => '4424.20',
            'penalty' => '72.90',
            'due_date' => '2026-11-17',
        ]);

        $december = $this->bill($this->reading($accountNo), [
            'reference_no' => 'DEC-'.$accountNo,
            'bill_period_from' => '2026-11-03',
            'bill_period_to' => '2026-12-01',
            'previous_unpaid' => '4424.20',
            'total' => '5004.60',
            'amount' => '5062.64',
            'amount_after_due' => '5062.64',
            'penalty' => '58.04',
            'due_date' => '2026-12-15',
        ]);

        if (! $withMiddleMonths) {
            return [$april, $july, $august, $december];
        }

        return [$april, $may, $june, $july, $august, $september, $october, $november, $december];
    }

    private function reading(string $accountNo): Reading
    {
        return Reading::create([
            'account_no' => $accountNo,
            'previous_reading' => '1',
            'present_reading' => '2',
            'consumption' => '1',
        ]);
    }

    private function bill(Reading $reading, array $overrides): Bill
    {
        return Bill::create(array_merge([
            'reading_id' => $reading->id,
            'reference_no' => 'REF-'.$reading->id,
            'bill_period_from' => '2026-01-01',
            'bill_period_to' => '2026-01-31',
            'previous_unpaid' => '0',
            'total' => '0',
            'discount' => '0',
            'penalty' => '0',
            'amount' => '0',
            'amount_after_due' => '0',
            'isPaid' => 0,
            'isPartial' => 0,
            'isInstallment' => 0,
            'hasPenalty' => 0,
        ], $overrides));
    }
}
