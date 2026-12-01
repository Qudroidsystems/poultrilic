<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Budgets by account, enterprise and month; one-off items for the cash-flow forecast. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->unsignedSmallInteger('year');
            $table->string('status', 10)->default('draft');     // draft | approved
            $table->text('notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_id')->constrained('budgets')->cascadeOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts');
            $table->string('enterprise', 12)->nullable();
            $table->json('months');                              // 12 amounts, Jan..Dec
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('cash_forecast_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->date('expected_on');
            $table->string('direction', 3);                      // in | out
            $table->decimal('amount', 14, 2);
            $table->string('description');
            $table->boolean('done')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_forecast_items');
        Schema::dropIfExists('budget_lines');
        Schema::dropIfExists('budgets');
    }
};
