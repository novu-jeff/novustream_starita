<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('senior_discount_histories')) {
            return;
        }

        Schema::create('senior_discount_histories', function (Blueprint $table) {
            $table->id();
            $table->string('account_no');
            $table->string('id_no')->nullable();
            $table->string('action');
            $table->string('effective_date')->nullable();
            $table->string('expired_date')->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamps();

            $table->index(['account_no', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('senior_discount_histories');
    }
};
