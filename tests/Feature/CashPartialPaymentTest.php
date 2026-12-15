<?php

namespace Tests\Feature;

use App\Http\Controllers\LedgerController;
use App\Models\Bill;
use App\Models\PartialPayment;
use App\Models\Reading;
use App\Services\PartialPaymentAllocationService;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\Support\FinancialSchema;
use Tests\TestCase;

class CashPartialPaymentTest extends TestCase
{
    private PartialPaymentAllocationService $allocator;

    protected function setUp(): void
    {
        parent::setUp();
        FinancialSchema::install();
        FinancialSchema::clear();
        $this->allocator = app(PartialPaymentAllocationService::class);
    }

    public function test_partial_payment_is_recorded_on_the_selected_bill_and_the_ledger(): void
    {
        $reading = $this->reading('1001');
        $bill = $this->bill($reading, [
            'reference_no' => 'BILL-CURRENT',
            'bill_period_from' => '2026-12-01',
            'bill_period_to' => '2026-12-31',
            'previous_unpaid' => '0',
            'total' => '500.00',
            'amount' => '500.00',
            'amount_after_due' => '500.00',
            'due_date' => '2026-12-20',
        ]);

        $this->allocator->applyPartialPayment($bill, 150);

        $bill->refresh();
        $this->assertSame(0, (int) $bill->isPaid);
        $this->assertSame(1, (int) $bill->isPartial);
        $this->assertSame(150.0, (float) $bill->partial_payment);
        $this->assertSame(150.0, (float) $bill->amount_paid);
        $this->assertSame(500.0, (float) $bill->previous_unpaid + (float) $bill->total - (float) $bill->previous_unpaid);

        $rows = PartialPayment::where('reading_id', $reading->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame(150.0, (float) $rows->first()->partial_payment);
        $this->assertSame(350.0, (float) $rows->first()->remaining_balance);

        $metrics = $this->ledger($bill);
        $this->assertSame('PARTIAL', $metrics['status']);
        $this->assertSame(350.0, $metrics['balance']);
    }

    public function test_a_second_partial_adds_to_the_same_bill_without_a_second_formula(): void
    {
        $reading = $this->reading('1002');
        $bill = $this->bill($reading, [
            'reference_no' => 'BILL-STACK',
            'total' => '500.00',
            'amount' => '500.00',
            'amount_after_due' => '500.00',
            'due_date' => '2026-12-20',
        ]);

        $this->allocator->applyPartialPayment($bill, 100);
        $this->allocator->applyPartialPayment($bill->fresh(), 50);

        $bill->refresh();
        $this->assertSame(150.0, (float) $bill->partial_payment);
        $this->assertSame(2, PartialPayment::where('reading_id', $reading->id)->count());
        $this->assertSame(150.0, (float) PartialPayment::where('reading_id', $reading->id)->sum('partial_payment'));
    }

    public function test_partial_payment_rejects_a_non_positive_amount(): void
    {
        $reading = $this->reading('1003');
        $bill = $this->bill($reading, [
            'reference_no' => 'BILL-ZERO',
            'total' => '100.00',
            'amount' => '100.00',
            'amount_after_due' => '100.00',
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->allocator->applyPartialPayment($bill, 0);
    }

    public function test_arrears_payment_rejects_a_bill_with_no_account_number(): void
    {
        $reading = $this->reading('');
        $bill = $this->bill($reading, [
            'reference_no' => 'BILL-NO-ACCOUNT',
            'previous_unpaid' => '10.00',
            'total' => '10.00',
            'amount' => '10.00',
            'amount_after_due' => '10.00',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->allocator->applyArrearsPayment($bill, 10);
    }

    private function reading(string $accountNo): Reading
    {
        return Reading::create([
            'account_no' => $accountNo,
            'previous_reading' => '0',
            'present_reading' => '10',
            'consumption' => '10',
        ]);
    }

    private function bill(Reading $reading, array $overrides): Bill
    {
        return Bill::create(array_merge([
            'reading_id' => $reading->id,
            'reference_no' => 'REF-'.$reading->id,
            'bill_period_from' => '2026-12-01',
            'bill_period_to' => '2026-12-31',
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

    private function ledger(Bill $bill): array
    {
        $controller = app(LedgerController::class);
        $method = new ReflectionMethod(LedgerController::class, 'buildLedgerMetrics');
        $method->setAccessible(true);

        return $method->invoke($controller, $bill->fresh());
    }
}
