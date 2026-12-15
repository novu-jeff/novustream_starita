<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class FinancialSchema
{
    public static function install(): void
    {
        if (! Schema::hasTable('readings')) {
            Schema::create('readings', function (Blueprint $table) {
                $table->id();
                $table->string('account_no')->nullable();
                $table->string('previous_reading')->nullable();
                $table->string('present_reading')->nullable();
                $table->string('consumption')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('bill')) {
            Schema::create('bill', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reading_id')->nullable();
                $table->string('reference_no')->nullable();
                $table->string('or_no')->nullable();
                $table->string('bill_period_from')->nullable();
                $table->string('bill_period_to')->nullable();
                $table->string('previous_unpaid')->nullable();
                $table->string('total')->nullable();
                $table->string('discount')->nullable();
                $table->string('penalty')->nullable();
                $table->string('amount')->nullable();
                $table->string('amount_after_due')->nullable();
                $table->string('amount_paid')->nullable();
                $table->string('partial_payment')->nullable();
                $table->string('change')->nullable();
                $table->string('advances')->nullable();
                $table->boolean('isPaid')->default(false);
                $table->boolean('isPartial')->default(false);
                $table->boolean('isInstallment')->default(false);
                $table->boolean('hasPenalty')->default(false);
                $table->string('date_paid')->nullable();
                $table->string('due_date')->nullable();
                $table->string('payment_method')->nullable();
                $table->boolean('isChangeForAdvancePayment')->default(false);
                $table->string('paid_by_reference_no')->nullable();
                $table->string('payor_name')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('partial_payments')) {
            Schema::create('partial_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reading_id')->nullable();
                $table->decimal('partial_payment', 14, 2)->default(0);
                $table->decimal('remaining_balance', 14, 2)->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('bill_breakdown')) {
            Schema::create('bill_breakdown', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('bill_id')->nullable();
                $table->string('name')->nullable();
                $table->string('description')->nullable();
                $table->string('amount')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('penalty_exemptions')) {
            Schema::create('penalty_exemptions', function (Blueprint $table) {
                $table->id();
                $table->string('account_no')->nullable();
                $table->unsignedBigInteger('penalty_exemption_type_id')->nullable();
                $table->string('effective_date')->nullable();
                $table->string('expired_date')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payment_breakdown_penalty')) {
            Schema::create('payment_breakdown_penalty', function (Blueprint $table) {
                $table->id();
                $table->string('due_from')->nullable();
                $table->string('due_to')->nullable();
                $table->string('amount_type')->nullable();
                $table->float('amount')->nullable();
                $table->timestamps();
            });
        }
    }

    public static function clear(): void
    {
        foreach ([
            'partial_payments',
            'bill_breakdown',
            'bill',
            'readings',
            'penalty_exemptions',
            'payment_breakdown_penalty',
        ] as $table) {
            if (Schema::hasTable($table)) {
                \Illuminate\Support\Facades\DB::table($table)->delete();
            }
        }
    }
}
