<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillDiscount;
use App\Models\Discount;
use App\Models\SeniorDiscountHistory;
use App\Services\SeniorCitizenDiscountService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\FinancialSchema;
use Tests\TestCase;

class SeniorCitizenDiscountTest extends TestCase
{
    private SeniorCitizenDiscountService $discounts;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-01 09:00:00');
        FinancialSchema::install();
        FinancialSchema::clear();
        $this->installDiscountTables();
        $this->discounts = app(SeniorCitizenDiscountService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_adding_a_senior_records_when_it_started_and_when_the_year_ends(): void
    {
        $discount = $this->discounts->grant('SC-100', 'SC-55');

        $this->assertSame('2026-06-01', $discount->effective_date);
        $this->assertSame('2026-12-31', $discount->expired_date);

        $history = $this->discounts->history('SC-100');
        $this->assertCount(1, $history);
        $this->assertSame('added', $history[0]['action']);
        $this->assertSame('2026-06-01', $history[0]['effective_date']);
        $this->assertSame('2026-12-31', $history[0]['expired_date']);
        $this->assertNotEmpty($history[0]['recorded_at']);

        $this->discounts->grant('SC-100', 'SC-55');
        $this->assertCount(1, SeniorDiscountHistory::where('account_no', 'SC-100')->get());
    }

    public function test_expiring_or_removing_a_discount_does_not_change_the_bill(): void
    {
        $this->discounts->grant('SC-200', 'SC-9');
        $bill = $this->billedDiscount('SC-200');

        Carbon::setTestNow('2027-01-02 09:00:00');
        $recorded = $this->discounts->expireDue();

        $this->assertSame(1, $recorded);
        $this->assertSame(0, $this->discounts->expireDue());
        $this->assertTrue(Discount::where('account_no', 'SC-200')->exists());
        $this->assertSame('expired', SeniorDiscountHistory::where('account_no', 'SC-200')->latest('id')->value('action'));
        $this->assertSame('2026-12-31', SeniorDiscountHistory::where('account_no', 'SC-200')->latest('id')->value('expired_date'));
        $this->assertBillUnchanged($bill);

        $this->discounts->remove('SC-200');
        $removed = SeniorDiscountHistory::where('account_no', 'SC-200')->where('action', 'removed')->first();
        $this->assertNotNull($removed);
        $this->assertSame('2026-12-31', $removed->expired_date);
        $this->assertFalse(Discount::where('account_no', 'SC-200')->exists());
        $this->assertBillUnchanged($bill);
    }

    public function test_removing_an_active_discount_records_the_day_it_ended(): void
    {
        $this->discounts->grant('SC-300', null);
        $bill = $this->billedDiscount('SC-300');

        Carbon::setTestNow('2026-08-15 09:00:00');
        $this->discounts->remove('SC-300');

        $removed = SeniorDiscountHistory::where('account_no', 'SC-300')->where('action', 'removed')->first();
        $this->assertSame('2026-06-01', $removed->effective_date);
        $this->assertSame('2026-08-15', $removed->expired_date);
        $this->assertBillUnchanged($bill);
    }

    public function test_backfill_records_an_existing_discount_without_changing_its_bill(): void
    {
        Discount::create([
            'account_no' => 'SC-500',
            'id_no' => 'SC-7',
            'discount_type_id' => SeniorCitizenDiscountService::TYPE_ID,
            'effective_date' => '2026-01-15',
            'expired_date' => '2026-12-31',
        ]);
        $bill = $this->billedDiscount('SC-500');

        $this->assertSame(1, $this->discounts->backfillMissingHistory());
        $this->assertSame(0, $this->discounts->backfillMissingHistory());
        $history = $this->discounts->history('SC-500');
        $this->assertSame('added', $history[0]['action']);
        $this->assertSame('2026-01-15', $history[0]['effective_date']);
        $this->assertSame('2026-12-31', $history[0]['expired_date']);
        $this->assertBillUnchanged($bill);
    }

    public function test_renewal_extends_an_active_year_and_starts_a_new_year_after_expiry(): void
    {
        $this->discounts->grant('SC-400', 'SC-1');
        $bill = $this->billedDiscount('SC-400');

        Carbon::setTestNow('2026-11-01 09:00:00');
        $renewed = $this->discounts->renew('SC-400');
        $this->assertSame('2026-06-01', $renewed->effective_date);
        $this->assertSame('2027-12-31', $renewed->expired_date);
        $this->assertSame('renewed', SeniorDiscountHistory::where('account_no', 'SC-400')->latest('id')->value('action'));
        $this->assertBillUnchanged($bill);

        Carbon::setTestNow('2028-02-01 09:00:00');
        $this->discounts->expireDue();
        $next = $this->discounts->renew('SC-400');
        $this->assertSame('2028-02-01', $next->effective_date);
        $this->assertSame('2029-01-31', $next->expired_date);
        $this->assertBillUnchanged($bill);
    }

    private function billedDiscount(string $accountNo): Bill
    {
        $bill = Bill::create([
            'reference_no' => 'BILL-'.$accountNo,
            'bill_period_from' => '2026-06-01',
            'bill_period_to' => '2026-07-01',
            'previous_unpaid' => '0',
            'total' => '500.00',
            'discount' => '50.00',
            'penalty' => '0',
            'amount' => '450.00',
            'amount_after_due' => '450.00',
            'isPaid' => 0,
        ]);
        BillDiscount::create([
            'bill_id' => $bill->id,
            'name' => 'Senior Citizen',
            'description' => 'percentage',
            'amount' => '50.00',
        ]);

        return $bill;
    }

    private function assertBillUnchanged(Bill $bill): void
    {
        $fresh = $bill->fresh();
        $this->assertSame('50.00', (string) $fresh->discount);
        $this->assertSame('450.00', (string) $fresh->amount);
        $this->assertSame('500.00', (string) $fresh->total);
        $this->assertSame('50.00', (string) BillDiscount::where('bill_id', $bill->id)->value('amount'));
    }

    private function installDiscountTables(): void
    {
        if (! Schema::hasTable('discount')) {
            Schema::create('discount', function (Blueprint $table) {
                $table->id();
                $table->string('account_no');
                $table->string('id_no')->nullable();
                $table->unsignedBigInteger('discount_type_id')->nullable();
                $table->string('effective_date')->nullable();
                $table->string('expired_date')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('bill_discount')) {
            Schema::create('bill_discount', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('bill_id')->nullable();
                $table->string('name')->nullable();
                $table->string('description')->nullable();
                $table->string('amount')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('senior_discount_histories')) {
            Schema::create('senior_discount_histories', function (Blueprint $table) {
                $table->id();
                $table->string('account_no');
                $table->string('id_no')->nullable();
                $table->string('action');
                $table->string('effective_date')->nullable();
                $table->string('expired_date')->nullable();
                $table->timestamp('recorded_at')->nullable();
                $table->timestamps();
            });
        }

        Discount::query()->delete();
        SeniorDiscountHistory::query()->delete();
        if (Schema::hasTable('bill_discount')) {
            BillDiscount::query()->delete();
        }
    }
}
