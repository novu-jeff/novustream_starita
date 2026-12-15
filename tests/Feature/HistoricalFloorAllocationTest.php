<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillBreakdown;
use App\Models\PartialPayment;
use App\Models\Reading;
use App\Services\PartialPaymentAllocationService;
use Carbon\Carbon;
use RuntimeException;
use Tests\Support\FinancialSchema;
use Tests\TestCase;

class HistoricalFloorAllocationTest extends TestCase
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

    public function test_three_thousand_selects_may_and_applies_the_excess_to_june_first(): void
    {
        $bills = $this->referenceChain('4010');
        $may = $bills['may'];
        $june = $bills['june'];
        $december = $bills['december'];

        $choice = $this->allocator->selectHistoricalFloorTarget($december, 3000);
        $this->assertNotNull($choice);
        $this->assertSame($may->id, $choice['id']);
        $this->assertSame('May', $choice['label']);
        $this->assertMoney(2458.62, $choice['amount']);
        $this->assertNotSame($june->id, $choice['id']);

        BillBreakdown::create([
            'bill_id' => $december->id,
            'name' => 'Previous Balance',
            'amount' => '7586.82',
        ]);

        $result = $this->allocator->applyHistoricalFloorPayment($december, $may->id, 3000);

        $this->assertMoney(2458.62, $result['settled']);
        $this->assertMoney(0, $result['advance']);
        $this->assertMoney(3000, $result['partial']);
        $this->assertSame(7, $result['later_count']);
        $this->assertSame(1, (int) $bills['march']->fresh()->isPaid);
        $this->assertSame(1, (int) $bills['april']->fresh()->isPaid);
        $may->refresh();
        $this->assertSame(1, (int) $may->isPaid);
        $this->assertFalse((bool) $may->isPartial);
        $this->assertNull($may->partial_payment);
        $this->assertMoney(2458.62, $may->amount_paid);
        $this->assertSame('DEC-4010', $may->paid_by_reference_no);
        $this->assertSame(1, (int) $bills['february']->fresh()->isPaid);
        $this->assertMoney(550, $bills['february']->fresh()->amount_paid);

        $june->refresh();
        $this->assertSame(0, (int) $june->isPaid);
        $this->assertTrue((bool) $june->isPartial);
        $this->assertMoney(3000, $june->partial_payment);
        $this->assertMoney(3000, $june->amount_paid);
        $this->assertMoney(79.30, $june->penalty);
        $this->assertMoney(2458.62, $june->previous_unpaid);
        $this->assertMoney(3251.62, $june->total);
        $this->assertMoney(3330.92, $june->amount);
        $this->assertFalse((bool) $june->isChangeForAdvancePayment);
        $this->assertSame(1, PartialPayment::where('reading_id', $june->reading_id)->count());
        $this->assertMoney(3000, PartialPayment::where('reading_id', $june->reading_id)->value('partial_payment'));
        $this->assertSame(0, PartialPayment::where('reading_id', $may->reading_id)->count());
        $this->assertMoney(3000, $bills['july']->fresh()->partial_payment);
        $this->assertMoney(72.90, $bills['july']->fresh()->penalty);

        $december->refresh();
        $this->assertSame(0, (int) $december->isPaid);
        $this->assertMoney(7586.82, $december->previous_unpaid);
        $this->assertMoney(8411.82, $december->total);
        $this->assertMoney(8494.32, $december->amount);
        $this->assertMoney(82.50, $december->penalty);
        $this->assertTrue((bool) $december->isPartial);
        $this->assertMoney(3000, $december->partial_payment);
        $this->assertMoney(7586.82, BillBreakdown::where('bill_id', $december->id)->where('name', 'Previous Balance')->value('amount'));
        $this->assertSame(1, PartialPayment::where('reading_id', $december->reading_id)->count());
    }

    public function test_an_advance_that_covers_one_bill_continues_to_the_next(): void
    {
        $march = $this->bill($this->reading('4011'), [
            'reference_no' => 'MAR-4011',
            'bill_period_from' => '2026-02-01',
            'bill_period_to' => '2026-03-01',
            'previous_unpaid' => '0',
            'total' => '100',
            'amount' => '100',
            'amount_after_due' => '100',
            'due_date' => '2026-03-15',
        ]);
        $april = $this->bill($this->reading('4011'), [
            'reference_no' => 'APR-4011',
            'bill_period_from' => '2026-03-01',
            'bill_period_to' => '2026-04-01',
            'previous_unpaid' => '100',
            'total' => '130',
            'amount' => '180',
            'amount_after_due' => '180',
            'penalty' => '50',
            'due_date' => '2026-04-15',
        ]);
        $may = $this->bill($this->reading('4011'), [
            'reference_no' => 'MAY-4011',
            'bill_period_from' => '2026-04-01',
            'bill_period_to' => '2026-05-01',
            'previous_unpaid' => '180',
            'total' => '230',
            'amount' => '230',
            'amount_after_due' => '230',
            'due_date' => '2026-05-15',
        ]);

        $result = $this->allocator->applyHistoricalFloorPayment($may, $march->id, 150);

        $this->assertMoney(100, $result['settled']);
        $this->assertMoney(0, $result['advance']);
        $this->assertMoney(150, $result['partial']);
        $this->assertSame(2, $result['later_count']);
        $march->refresh();
        $april->refresh();
        $may->refresh();
        $this->assertSame(1, (int) $march->isPaid);
        $this->assertNull($march->partial_payment);
        $this->assertMoney(100, $march->amount_paid);
        $this->assertSame(0, (int) $april->isPaid);
        $this->assertTrue((bool) $april->isPartial);
        $this->assertMoney(150, $april->partial_payment);
        $this->assertMoney(50, $april->penalty);
        $this->assertMoney(100, $april->previous_unpaid);
        $this->assertSame(0, (int) $may->isPaid);
        $this->assertTrue((bool) $may->isPartial);
        $this->assertMoney(150, $may->partial_payment);
        $this->assertMoney(180, $may->previous_unpaid);
        $this->assertFalse((bool) $may->isChangeForAdvancePayment);
    }

    public function test_advance_left_after_the_latest_bill_stays_available(): void
    {
        $march = $this->bill($this->reading('4012'), [
            'reference_no' => 'MAR-4012',
            'bill_period_from' => '2026-02-01',
            'bill_period_to' => '2026-03-01',
            'previous_unpaid' => '0',
            'total' => '100',
            'amount' => '100',
            'amount_after_due' => '100',
            'due_date' => '2026-03-15',
        ]);
        $april = $this->bill($this->reading('4012'), [
            'reference_no' => 'APR-4012',
            'bill_period_from' => '2026-03-01',
            'bill_period_to' => '2026-04-01',
            'previous_unpaid' => '100',
            'total' => '150',
            'amount' => '155',
            'amount_after_due' => '155',
            'penalty' => '5',
            'due_date' => '2026-04-15',
        ]);

        $result = $this->allocator->applyHistoricalFloorPayment($april, $march->id, 180);

        $march->refresh();
        $april->refresh();
        $this->assertMoney(100, $result['settled']);
        $this->assertMoney(0, $result['advance']);
        $this->assertMoney(180, $result['partial']);
        $this->assertSame(1, $result['later_count']);
        $this->assertSame(1, (int) $march->isPaid);
        $this->assertNull($march->partial_payment);
        $this->assertMoney(100, $march->amount_paid);
        $this->assertSame(0, (int) $april->isPaid);
        $this->assertTrue((bool) $april->isPartial);
        $this->assertMoney(180, $april->partial_payment);
        $this->assertMoney(5, $april->penalty);
        $this->assertMoney(0, $april->change);
        $this->assertFalse((bool) $april->isChangeForAdvancePayment);
        $this->assertMoney(100, $april->previous_unpaid);
        $this->assertSame(1, PartialPayment::where('reading_id', $april->reading_id)->count());
    }

    public function test_a_partial_bill_is_matched_on_its_remaining_balance_and_paid_history_is_kept(): void
    {
        $march = $this->bill($this->reading('4013'), [
            'reference_no' => 'MAR-4013',
            'bill_period_from' => '2026-02-01',
            'bill_period_to' => '2026-03-01',
            'previous_unpaid' => '0',
            'total' => '100',
            'amount' => '100',
            'amount_after_due' => '100',
            'due_date' => '2026-03-15',
        ]);
        $april = $this->bill($this->reading('4013'), [
            'reference_no' => 'APR-4013',
            'bill_period_from' => '2026-03-01',
            'bill_period_to' => '2026-04-01',
            'previous_unpaid' => '100',
            'total' => '250',
            'amount' => '400',
            'amount_after_due' => '400',
            'partial_payment' => '150',
            'amount_paid' => '150',
            'isPartial' => 1,
            'due_date' => '2026-04-15',
        ]);
        $may = $this->bill($this->reading('4013'), [
            'reference_no' => 'MAY-4013',
            'bill_period_from' => '2026-04-01',
            'bill_period_to' => '2026-05-01',
            'previous_unpaid' => '250',
            'total' => '400',
            'amount' => '400',
            'amount_after_due' => '400',
            'partial_payment' => '25',
            'amount_paid' => '25',
            'isPartial' => 1,
            'due_date' => '2026-05-15',
        ]);

        $choice = $this->allocator->selectHistoricalFloorTarget($may, 260);
        $this->assertSame($april->id, $choice['id']);
        $this->assertMoney(250, $choice['amount']);
        $this->assertNotEquals(400.0, round($choice['amount'], 2));

        $this->allocator->applyHistoricalFloorPayment($may, $april->id, 260);

        $april->refresh();
        $may->refresh();
        $this->assertSame(1, (int) $march->fresh()->isPaid);
        $this->assertMoney(100, $march->fresh()->amount_paid);
        $this->assertSame(1, (int) $april->isPaid);
        $this->assertNull($april->partial_payment);
        $this->assertMoney(400, $april->amount_paid);
        $this->assertMoney(285, $may->partial_payment);
        $this->assertSame(0, (int) $may->isPaid);
        $this->assertMoney(250, $may->previous_unpaid);
    }

    public function test_exact_historical_payment_and_ordinary_partial_payment_stay_unchanged(): void
    {
        $exact = $this->referenceChain('4014');
        $this->allocator->applyHistoricalBillingPayment($exact['december'], $exact['may']->id, 2458.62);
        $this->assertSame(1, (int) $exact['may']->fresh()->isPaid);
        $this->assertSame(0, (int) $exact['june']->fresh()->isPaid);
        $this->assertNull($exact['june']->fresh()->partial_payment);
        $this->assertMoney(0, $exact['june']->fresh()->previous_unpaid);
        $this->assertSame(0, PartialPayment::count());

        $partial = $this->referenceChain('4015');
        $this->allocator->applyPartialPayment($partial['december'], 100);
        $partial['december']->refresh();
        $partial['march']->refresh();
        $this->assertSame(0, (int) $partial['march']->isPaid);
        $this->assertTrue((bool) $partial['december']->isPartial);
        $this->assertMoney(100, $partial['december']->partial_payment);
        $this->assertFalse((bool) $partial['december']->isChangeForAdvancePayment);
        $this->assertMoney(2458.62, $partial['june']->fresh()->previous_unpaid);
        $this->assertMoney(7586.82, $partial['december']->previous_unpaid);
    }

    public function test_a_second_submission_does_not_apply_the_payment_or_advance_again(): void
    {
        $bills = $this->referenceChain('4016');
        $this->allocator->applyHistoricalFloorPayment($bills['december'], $bills['may']->id, 3000);

        try {
            $this->allocator->applyHistoricalFloorPayment($bills['december']->fresh(), $bills['may']->id, 3000);
            $this->fail('The same billing was settled twice.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already paid', $e->getMessage());
        }

        $this->assertMoney(3000, $bills['june']->fresh()->partial_payment);
        $this->assertSame(1, PartialPayment::where('reading_id', $bills['june']->reading_id)->count());
        $this->assertSame(1, (int) $bills['may']->fresh()->isPaid);
        $this->assertNull($bills['may']->fresh()->partial_payment);
        $this->assertMoney(3000, $bills['december']->fresh()->partial_payment);
        $this->assertMoney(7586.82, $bills['december']->fresh()->previous_unpaid);
    }

    public function test_a_failed_allocation_rolls_back_bills_and_advances(): void
    {
        $bills = $this->referenceChain('4017');
        $stop = true;
        Bill::updated(function () use (&$stop) {
            if ($stop) {
                throw new RuntimeException('stopped');
            }
        });

        try {
            $this->allocator->applyHistoricalFloorPayment($bills['december'], $bills['may']->id, 3000);
            $this->fail('The allocation continued after a failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('stopped', $e->getMessage());
        } finally {
            $stop = false;
        }

        $this->assertSame(0, (int) $bills['march']->fresh()->isPaid);
        $this->assertSame(0, (int) $bills['may']->fresh()->isPaid);
        $this->assertNull($bills['june']->fresh()->partial_payment);
        $this->assertMoney(2458.62, $bills['june']->fresh()->previous_unpaid);
        $this->assertMoney(7586.82, $bills['december']->fresh()->previous_unpaid);
        $this->assertSame(0, PartialPayment::count());
    }

    public function test_equal_outstanding_balances_use_the_later_billing(): void
    {
        $older = $this->bill($this->reading('4018'), [
            'reference_no' => 'APR-4018',
            'bill_period_from' => '2026-03-01',
            'bill_period_to' => '2026-04-01',
            'previous_unpaid' => '0',
            'total' => '80',
            'amount' => '80',
            'amount_after_due' => '80',
            'due_date' => '2026-04-15',
        ]);
        $later = $this->bill($this->reading('4018'), [
            'reference_no' => 'MAY-4018',
            'bill_period_from' => '2026-04-01',
            'bill_period_to' => '2026-05-01',
            'previous_unpaid' => '0',
            'total' => '80',
            'amount' => '80',
            'amount_after_due' => '80',
            'due_date' => '2026-05-15',
        ]);
        $current = $this->bill($this->reading('4018'), [
            'reference_no' => 'JUN-4018',
            'bill_period_from' => '2026-05-01',
            'bill_period_to' => '2026-06-01',
            'previous_unpaid' => '80',
            'total' => '120',
            'amount' => '120',
            'amount_after_due' => '120',
            'due_date' => '2026-06-15',
        ]);

        $choice = $this->allocator->selectHistoricalFloorTarget($current, 100);
        $this->assertSame($later->id, $choice['id']);
        $this->assertNotSame($older->id, $choice['id']);
    }

    /**
     * @return array<string, Bill>
     */
    private function referenceChain(string $accountNo): array
    {
        $rows = [
            'february' => ['FEB', '2026-01-07', '2026-02-06', '0', '527.80', '580.58', '52.78', '2026-02-21', 1, '550'],
            'march' => ['MAR', '2026-02-07', '2026-03-05', '0', '475.20', '522.72', '47.52', '2026-03-18', 0, null],
            'april' => ['APR', '2026-03-04', '2026-04-07', '522.72', '1379.72', '1465.42', '85.70', '2026-04-21', 0, null],
            'may' => ['MAY', '2026-04-07', '2026-05-06', '1551.12', '2376.12', '2458.62', '82.50', '2026-05-20', 0, null],
            'june' => ['JUN', '2026-05-06', '2026-06-03', '2458.62', '3251.62', '3330.92', '79.30', '2026-06-18', 0, null],
            'july' => ['JUL', '2026-06-03', '2026-07-03', '3330.92', '4059.92', '4132.82', '72.90', '2026-07-17', 0, null],
            'august' => ['AUG', '2026-07-03', '2026-08-05', '4132.82', '4893.82', '4969.92', '76.10', '2026-08-20', 0, null],
            'september' => ['SEP', '2026-08-05', '2026-09-03', '4969.92', '5634.92', '5701.42', '66.50', '2026-09-20', 0, null],
            'october' => ['OCT', '2026-09-03', '2026-10-03', '5701.42', '6526.42', '6608.92', '82.50', '2026-10-19', 0, null],
            'november' => ['NOV', '2026-10-03', '2026-11-05', '6608.92', '7497.92', '7586.82', '88.90', '2026-11-19', 0, null],
            'december' => ['DEC', '2026-11-05', '2026-12-03', '7586.82', '8411.82', '8494.32', '82.50', '2026-12-17', 0, null],
        ];

        $bills = [];
        foreach ($rows as $name => $row) {
            [$prefix, $from, $to, $previous, $total, $amount, $penalty, $due, $paid, $amountPaid] = $row;
            $bills[$name] = $this->bill($this->reading($accountNo), [
                'reference_no' => $prefix.'-'.$accountNo,
                'bill_period_from' => $from,
                'bill_period_to' => $to,
                'previous_unpaid' => $previous,
                'total' => $total,
                'amount' => $amount,
                'amount_after_due' => $amount,
                'penalty' => $penalty,
                'due_date' => $due,
                'isPaid' => $paid,
                'amount_paid' => $amountPaid,
            ]);
        }

        return $bills;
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

    private function assertMoney(float $expected, mixed $actual): void
    {
        $this->assertEqualsWithDelta($expected, (float) $actual, 0.001);
    }
}
