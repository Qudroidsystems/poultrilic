<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Labour and payroll: pay details on the staff list, attendance (roll call / QR card), task rates, work tickets from the diary,
 * salary advances, pay runs with deductions, payments and payslips.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->string('pay_type', 20)->default('monthly')->after('kind');   // monthly | daily | piece | none
            $table->decimal('monthly_salary', 12, 2)->nullable()->after('pay_type');
            $table->decimal('daily_rate', 10, 2)->nullable()->after('monthly_salary');
            $table->string('enterprise', 20)->default('general')->after('daily_rate');
            $table->string('pay_method', 20)->default('cash')->after('enterprise');  // cash | transfer | mobile_money
            $table->string('bank_name')->nullable()->after('pay_method');
            $table->string('account_name')->nullable()->after('bank_name');
            $table->string('account_number', 30)->nullable()->after('account_name');
            $table->decimal('paye_monthly', 10, 2)->default(0)->after('account_number');
            $table->decimal('pension_pct', 5, 2)->default(0)->after('paye_monthly');
            $table->decimal('other_deduction', 10, 2)->default(0)->after('pension_pct');
            $table->string('other_deduction_label')->nullable()->after('other_deduction');
            $table->string('card_token', 40)->nullable()->unique()->after('other_deduction_label');
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->date('day');
            $table->string('status', 10)->default('present');    // present | half | absent | leave | sick | off
            $table->time('clock_in')->nullable();
            $table->time('clock_out')->nullable();
            $table->string('method', 10)->default('roll');        // roll | card | app
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['worker_id', 'day']);
        });

        Schema::create('task_rates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('activity_type', 30)->nullable();
            $table->string('unit', 20);                            // hour | day | crate | kg | bag | plot | row | stand | job
            $table->decimal('rate', 10, 2);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('pay_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('number', 20)->unique();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('status', 10)->default('draft');      // draft | approved | paid
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->date('deductions_remitted_on')->nullable();
            $table->foreignId('remittance_expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('work_tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->foreignId('diary_entry_worker_id')->nullable()->unique()->constrained('diary_entry_workers')->nullOnDelete();
            $table->foreignId('diary_entry_id')->nullable()->constrained('diary_entries')->nullOnDelete();
            $table->date('worked_on')->index();
            $table->foreignId('task_rate_id')->nullable()->constrained('task_rates')->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 10, 2);
            $table->string('unit', 20);
            $table->decimal('rate', 10, 2);
            $table->decimal('amount', 12, 2);
            $table->string('enterprise', 20)->default('general');
            $table->foreignId('crop_season_id')->nullable()->constrained('crop_seasons')->nullOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained('flocks')->nullOnDelete();
            $table->decimal('area_m2', 14, 2)->nullable();
            $table->string('status', 10)->default('pending');    // pending | approved | rejected
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('pay_run_id')->nullable()->constrained('pay_runs')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('worker_advances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->date('given_on');
            $table->decimal('amount', 12, 2);
            $table->decimal('deducted', 12, 2)->default(0);
            $table->string('method', 20)->default('cash');
            $table->string('reference')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('pay_run_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pay_run_id')->constrained('pay_runs')->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained('workers');
            $table->decimal('days_worked', 6, 1)->default(0);
            $table->decimal('salary', 12, 2)->default(0);
            $table->decimal('day_pay', 12, 2)->default(0);
            $table->decimal('ticket_pay', 12, 2)->default(0);
            $table->decimal('bonus', 12, 2)->default(0);
            $table->string('bonus_note')->nullable();
            $table->decimal('gross', 12, 2)->default(0);
            $table->decimal('advances', 12, 2)->default(0);
            $table->decimal('paye', 12, 2)->default(0);
            $table->decimal('pension', 12, 2)->default(0);
            $table->decimal('other_deductions', 12, 2)->default(0);
            $table->decimal('net', 12, 2)->default(0);
            $table->json('split')->nullable();                     // net pay by enterprise / crop season for the expense
            $table->json('advance_ids')->nullable();
            $table->string('method', 20)->default('cash');
            $table->string('reference')->nullable();
            $table->boolean('paid')->default(false);
            $table->date('paid_on')->nullable();
            $table->boolean('signed')->default(false);             // cash: worker signed or thumbprinted the pay sheet
            $table->json('expense_ids')->nullable();
            $table->timestamps();
            $table->unique(['pay_run_id', 'worker_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_run_lines');
        Schema::dropIfExists('worker_advances');
        Schema::dropIfExists('work_tickets');
        Schema::dropIfExists('pay_runs');
        Schema::dropIfExists('task_rates');
        Schema::dropIfExists('attendances');
        Schema::table('workers', fn (Blueprint $t) => $t->dropColumn(['pay_type', 'monthly_salary', 'daily_rate', 'enterprise', 'pay_method', 'bank_name', 'account_name', 'account_number',
            'paye_monthly', 'pension_pct', 'other_deduction', 'other_deduction_label', 'card_token']));
    }
};
