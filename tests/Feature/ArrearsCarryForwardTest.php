<?php

namespace Tests\Feature;

use App\Http\Controllers\LedgerController;
use App\Imports\PaymentUploadImport;
use App\Models\Bill;
use App\Models\PartialPayment;
use App\Models\Reading;
use App\Services\BillSettlementService;
use App\Services\PartialPaymentAllocationService;
use Illuminate\Support\Collection;
use ReflectionMethod;
use Tests\Support\FinancialSchema;
use Tests\TestCase;

class ArrearsCarryForwardTest extends TestCase
{
    private PartialPaymentAllocationService $allocator;

    protected function setUp(): void
    {
        parent::setUp();
        FinancialSchema::install();
        FinancialSchema::clear();
        $this->allocator = app(PartialPaymentAllocationService::class);
    }

    public function test_arrears_payment_settles_the_older_bill_and_clears_the_latest_previous_unpaid(): void
    {
        $olderReading = $this->reading('2001');
        $older = $this->bill($olderReading, [
            'reference_no' => 'BILL-OCT',
            'bill_period_from' => '2026-10-01',
            'bill_period_to' => '2026-10-31',
            'previous_unpaid' => '0',
            'total' => '200.00',
            'amount' => '200.00',
            'amount_after_due' => '200.00',
            'penalty' => '0',
            'due_date' => '2026-10-15',
        ]);

        $latestReading = $this->reading('2001');
        $latest = $this->bill($latestReading, [
            'reference_no' => 'BILL-DEC',
            'bill_period_from' => '2026-12-01',
            'bill_period_to' => '2026-12-31',
            'previous_unpaid' => '200.00',
            'total' => '500.00',
            'amount' => '530.00',
            'amount_after_due' => '530.00',
            'penalty' => '30.00',
            'due_date' => '2026-12-20',
        ]);

        $this->allocator->applyArrearsPayment($latest, 200);

        $older->refresh();
        $latest->refresh();

        $this->assertSame(1, (int) $older->isPaid);
        $this->assertSame(200.0, (float) $older->amount_paid);
        $this->assertSame('BILL-DEC', $older->paid_by_reference_no);

        $this->assertSame(0.0, (float) $latest->previous_unpaid);
        $this->assertSame(300.0, (float) $latest->total);
        $this->assertSame(330.0, (float) $latest->amount);
        $this->assertSame(330.0, (float) $latest->amount_after_due);
        $this->assertSame(0, (int) $latest->isPaid);
        $this->assertSame(0, (int) $latest->isPartial);
        $this->assertSame(0, PartialPayment::count());

        $metrics = $this->ledger($latest);
        $this->assertSame(300.0, $metrics['balance']);
        $this->assertSame(0.0, $metrics['carried_arrears']);
    }

    public function test_excess_over_arrears_is_a_partial_on_the_latest_bill_only(): void
    {
        $olderReading = $this->reading('2002');
        $this->bill($olderReading, [
            'reference_no' => 'BILL-OCT-2',
            'bill_period_from' => '2026-10-01',
            'bill_period_to' => '2026-10-31',
            'total' => '200.00',
            'amount' => '200.00',
            'amount_after_due' => '200.00',
            'due_date' => '2026-10-15',
        ]);

        $latestReading = $this->reading('2002');
        $latest = $this->bill($latestReading, [
            'reference_no' => 'BILL-DEC-2',
            'bill_period_from' => '2026-12-01',
            'bill_period_to' => '2026-12-31',
            'previous_unpaid' => '200.00',
            'total' => '500.00',
            'amount' => '530.00',
            'amount_after_due' => '530.00',
            'penalty' => '30.00',
            'due_date' => '2026-12-20',
        ]);

        $this->allocator->applyArrearsPayment($latest, 250.00);

        $latest->refresh();
        $this->assertSame(0.0, (float) $latest->previous_unpaid);
        $this->assertSame(300.0, (float) $latest->total);
        $this->assertSame(1, (int) $latest->isPartial);
        $this->assertSame(50.0, (float) $latest->partial_payment);

        $rows = PartialPayment::where('reading_id', $latestReading->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame(50.0, (float) $rows->first()->partial_payment);

        $metrics = $this->ledger($latest);
        $this->assertSame('PARTIAL', $metrics['status']);
        $this->assertSame(250.0, $metrics['balance']);
    }

    public function test_a_repeated_arrears_payment_does_not_create_another_credit(): void
    {
        $reading = $this->reading('2003');
        $latest = $this->bill($reading, [
            'reference_no' => 'BILL-ONLY',
            'previous_unpaid' => '80.00',
            'total' => '180.00',
            'amount' => '180.00',
            'amount_after_due' => '180.00',
        ]);

        $this->allocator->applyArrearsPayment($latest, 80);

        $this->expectException(\RuntimeException::class);
        $this->allocator->applyArrearsPayment($latest->fresh(), 80);
    }

    public function test_import_reduces_later_arrears_and_rejects_the_same_or_number(): void
    {
        $olderReading = $this->reading('2004');
        $older = $this->bill($olderReading, [
            'reference_no' => 'BILL-OLD-IMPORT',
            'bill_period_from' => '2026-10-01',
            'total' => '100.00',
            'amount' => '100.00',
            'amount_after_due' => '100.00',
        ]);

        $laterReading = $this->reading('2004');
        $later = $this->bill($laterReading, [
            'reference_no' => 'BILL-LATER-IMPORT',
            'bill_period_from' => '2026-12-01',
            'previous_unpaid' => '100.00',
            'total' => '250.00',
            'amount' => '250.00',
            'amount_after_due' => '250.00',
        ]);

        $import = new PaymentUploadImport();
        $import->collection($this->importRows('2004', 100, 'OR-100'));

        $older->refresh();
        $later->refresh();
        $this->assertSame(1, (int) $older->isPaid);
        $this->assertSame('OR-100', $older->or_no);
        $this->assertSame(0.0, (float) $later->previous_unpaid);
        $this->assertSame(150.0, (float) $later->total);
        $this->assertSame(0, (int) $later->isPaid);

        $import->collection($this->importRows('2004', 150, 'OR-100'));

        $later->refresh();
        $this->assertSame(150.0, (float) $later->total);
        $this->assertSame(0, (int) $later->isPaid);
        $this->assertNotEmpty($import->getSkippedRows());
        $this->assertStringContainsString('already imported', $import->getSkippedRows()[0]['reason']);
    }

    public function test_carried_balance_reduction_matches_the_import_formula(): void
    {
        $reading = $this->reading('2005');
        $bill = $this->bill($reading, [
            'previous_unpaid' => '40.00',
            'total' => '90.00',
            'amount' => '90.00',
            'amount_after_due' => '99.00',
        ]);

        app(BillSettlementService::class)->reduceCarriedBalance($bill, 40);
        $bill->refresh();

        $this->assertSame(0.0, (float) $bill->previous_unpaid);
        $this->assertSame(50.0, (float) $bill->total);
        $this->assertSame(50.0, (float) $bill->amount);
        $this->assertSame(59.0, (float) $bill->amount_after_due);
    }

    private function importRows(string $accountNo, float $amount, string $orNumber): Collection
    {
        return collect([
            collect([
                'account_no' => $accountNo,
                'amount_paid' => $amount,
                'or_number' => $orNumber,
                'date_paid' => '2026-12-01',
                'payor_name' => 'Test Payor',
            ]),
        ]);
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
            'reference_no' => 'REF-'.$reading->id.'-'.uniqid(),
            'bill_period_from' => '2026-11-01',
            'bill_period_to' => '2026-11-30',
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
