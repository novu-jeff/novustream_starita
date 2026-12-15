<?php

use App\Services\DecimalColumnSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shadow DECIMAL columns for money and meter readings.
 *
 * The original string columns stay in place and remain what billing reads.
 * Rollback drops only the new columns.
 *
 * Before production:
 * 1. Back up the database.
 * 2. Run php artisan financial:audit and keep the counts.
 * 3. Run this migration.
 * 4. Run financial:audit again and confirm string/decimal mismatches are only invalid source values.
 *
 * Rollback drops only the *_decimal columns. String values are not modified by up() or down().
 *
 * Do not use `php artisan migrate:rollback` unless this migration is alone in its batch.
 * On the local bacolor database every migration is recorded in batch 1, so a one-step
 * rollback would try to reverse the whole schema. Drop the shadow columns listed in down()
 * instead, or invoke this migration's down() method directly.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->addBillColumns();
        $this->addReadingColumns();
        $this->addAmountColumn('bill_breakdown');
        $this->addAmountColumn('bill_discount');

        $this->backfill('bill', [
            'previous_unpaid' => 'previous_unpaid_decimal',
            'total' => 'total_decimal',
            'discount' => 'discount_decimal',
            'penalty' => 'penalty_decimal',
            'amount' => 'amount_decimal',
            'amount_after_due' => 'amount_after_due_decimal',
            'amount_paid' => 'amount_paid_decimal',
            'partial_payment' => 'partial_payment_decimal',
            'change' => 'change_decimal',
            'advances' => 'advances_decimal',
        ]);

        $this->backfill('readings', [
            'previous_reading' => 'previous_reading_decimal',
            'present_reading' => 'present_reading_decimal',
            'consumption' => 'consumption_decimal',
        ]);

        $this->backfill('bill_breakdown', [
            'amount' => 'amount_decimal',
        ]);

        $this->backfill('bill_discount', [
            'amount' => 'amount_decimal',
        ]);
    }

    public function down(): void
    {
        $this->dropColumns('bill', [
            'previous_unpaid_decimal',
            'total_decimal',
            'discount_decimal',
            'penalty_decimal',
            'amount_decimal',
            'amount_after_due_decimal',
            'amount_paid_decimal',
            'partial_payment_decimal',
            'change_decimal',
            'advances_decimal',
        ]);

        $this->dropColumns('readings', [
            'previous_reading_decimal',
            'present_reading_decimal',
            'consumption_decimal',
        ]);

        $this->dropColumns('bill_breakdown', ['amount_decimal']);
        $this->dropColumns('bill_discount', ['amount_decimal']);
    }

    private function addBillColumns(): void
    {
        if (! Schema::hasTable('bill')) {
            return;
        }

        Schema::table('bill', function (Blueprint $table) {
            $columns = [
                'previous_unpaid_decimal',
                'total_decimal',
                'discount_decimal',
                'penalty_decimal',
                'amount_decimal',
                'amount_after_due_decimal',
                'amount_paid_decimal',
                'partial_payment_decimal',
                'change_decimal',
                'advances_decimal',
            ];

            foreach ($columns as $column) {
                if (! Schema::hasColumn('bill', $column)) {
                    $table->decimal($column, 14, 2)->nullable();
                }
            }
        });
    }

    private function addReadingColumns(): void
    {
        if (! Schema::hasTable('readings')) {
            return;
        }

        Schema::table('readings', function (Blueprint $table) {
            foreach ([
                'previous_reading_decimal',
                'present_reading_decimal',
                'consumption_decimal',
            ] as $column) {
                if (! Schema::hasColumn('readings', $column)) {
                    $table->decimal($column, 14, 2)->nullable();
                }
            }
        });
    }

    private function addAmountColumn(string $tableName): void
    {
        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'amount_decimal')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) {
            $table->decimal('amount_decimal', 14, 2)->nullable();
        });
    }

    /**
     * @param  array<string, string>  $map
     */
    private function backfill(string $tableName, array $map): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        DecimalColumnSync::flushCache();
        $columns = array_map('strtolower', DecimalColumnSync::physicalColumns($tableName));
        $present = [];
        foreach ($map as $source => $destination) {
            if (in_array(strtolower($source), $columns, true) && in_array(strtolower($destination), $columns, true)) {
                $present[$source] = $destination;
            }
        }

        if ($present === []) {
            return;
        }

        DecimalColumnSync::flushCache();
        DecimalColumnSync::backfillTable($tableName, $present);
    }

    /**
     * @param  list<string>  $columns
     */
    private function dropColumns(string $tableName, array $columns): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($tableName, $columns) {
            $drop = [];
            foreach ($columns as $column) {
                if (Schema::hasColumn($tableName, $column)) {
                    $drop[] = $column;
                }
            }

            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
