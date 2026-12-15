<?php

namespace Tests\Unit;

use App\Http\Controllers\PaymentController;
use App\Services\DecimalColumnSync;
use App\Services\PenaltyComputationService;
use App\Support\TestingDatabaseGuard;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class Phase1CalculationTest extends TestCase
{
    public function test_penalty_uses_current_charges_and_does_not_penalize_arrears_again(): void
    {
        $service = new PenaltyComputationService();

        $penalty = $service->penaltyAmount(500, 200, 0, 'percentage', 0.10);

        $this->assertSame(30.0, $penalty);
        $this->assertSame(530.0, $service->amountAfterDue(500, 0, $penalty));
        $this->assertSame(25.0, $service->penaltyAmount(500, 200, 50, 'percentage', 0.10));
        $this->assertSame(20.0, $service->penaltyAmount(500, 200, 0, 'fixed', 20));
    }

    public function test_percentage_discount_matches_the_cashier_formula(): void
    {
        $this->assertSame(50.0, PaymentController::percentageDiscount(500, 10));
        $this->assertSame(500.0, PaymentController::percentageDiscount(500, 150));
        $this->assertSame(0.0, PaymentController::percentageDiscount(0, 10));
    }

    public function test_decimal_parser_accepts_currency_text_and_rejects_words(): void
    {
        $this->assertSame('numeric', DecimalColumnSync::classify('1,234.50'));
        $this->assertSame('1234.50', DecimalColumnSync::parse('₱ 1,234.50'));
        $this->assertSame('blank', DecimalColumnSync::classify('  '));
        $this->assertSame('invalid', DecimalColumnSync::classify('N/A'));
        $this->assertNull(DecimalColumnSync::parse('N/A'));
        $this->assertSame('10.00', DecimalColumnSync::parse('10'));
    }

    public function test_backfill_copies_numeric_strings_and_leaves_invalid_values_null(): void
    {
        Schema::create('phase1_decimal_probe', function (Blueprint $table) {
            $table->id();
            $table->string('amount')->nullable();
            $table->decimal('amount_decimal', 14, 2)->nullable();
        });

        DB::table('phase1_decimal_probe')->insert([
            ['amount' => '10'],
            ['amount' => 'N/A'],
            ['amount' => null],
        ]);

        $updated = DecimalColumnSync::backfillTable('phase1_decimal_probe', [
            'amount' => 'amount_decimal',
        ]);

        $this->assertSame(1, $updated);
        $this->assertSame('10.00', number_format((float) DB::table('phase1_decimal_probe')->where('id', 1)->value('amount_decimal'), 2, '.', ''));
        $this->assertNull(DB::table('phase1_decimal_probe')->where('id', 2)->value('amount_decimal'));
        $this->assertNull(DB::table('phase1_decimal_probe')->where('id', 3)->value('amount_decimal'));
        $this->assertSame('10', DB::table('phase1_decimal_probe')->where('id', 1)->value('amount'));
    }

    public function test_phpunit_is_not_using_the_bacolor_database(): void
    {
        $connection = (string) config('database.default');
        $database = (string) config('database.connections.'.$connection.'.database');

        $this->assertSame('sqlite', $connection);
        $this->assertSame(':memory:', $database);
        TestingDatabaseGuard::assertIsolated($connection, $database);
    }

    public function test_guard_rejects_the_application_database_name(): void
    {
        $this->expectException(RuntimeException::class);
        TestingDatabaseGuard::assertIsolated('mysql', 'bacolor');
    }
}
