<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Equipment and maintenance: asset register (cost, life, depreciation, status), service schedules by days or running hours/km,
 * the maintenance log (services, repairs, breakdowns, fuel, meter readings, inspections) and monthly depreciation.
 * New expense categories: fuel, depreciation. Loss cases can name the equipment lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('code', 20)->nullable();
            $table->string('name');
            $table->string('category', 20)->default('other');
            $table->string('enterprise', 20)->default('general');
            $table->string('make')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_no')->nullable();
            $table->foreignId('land_unit_id')->nullable()->constrained('land_units')->nullOnDelete();
            $table->string('responsible')->nullable();
            $table->date('bought_on')->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->boolean('capitalised')->default(true);
            $table->string('funding', 20)->default('opening');   // opening | paid | payable
            $table->foreignId('paid_from_account_id')->nullable()->constrained('ledger_accounts')->nullOnDelete();
            $table->decimal('useful_life_years', 5, 2)->nullable();
            $table->decimal('salvage_value', 14, 2)->default(0);
            $table->date('depreciate_from')->nullable();
            $table->string('meter', 10)->default('none');        // none | hours | km
            $table->decimal('meter_reading', 12, 1)->nullable();
            $table->decimal('fuel_capacity_l', 10, 2)->nullable();
            $table->string('fuel_type', 20)->nullable();           // petrol | diesel | gas | none
            $table->date('warranty_until')->nullable();
            $table->string('status', 20)->default('in_use');      // in_use | broken | under_repair | idle | sold | written_off | stolen
            $table->date('disposed_on')->nullable();
            $table->decimal('disposal_value', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('equipment_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->string('task');
            $table->unsignedSmallInteger('every_days')->nullable();
            $table->decimal('every_meter', 10, 1)->nullable();
            $table->date('last_done_on')->nullable();
            $table->decimal('last_done_meter', 12, 1)->nullable();
            $table->string('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('equipment_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->date('logged_on')->index();
            $table->string('kind', 20);                           // service | repair | breakdown | inspection | fuel | meter
            $table->foreignId('equipment_schedule_id')->nullable()->constrained('equipment_schedules')->nullOnDelete();
            $table->decimal('meter_reading', 12, 1)->nullable();
            $table->decimal('run_hours', 8, 2)->nullable();
            $table->decimal('fuel_litres', 10, 2)->nullable();
            $table->text('description')->nullable();
            $table->string('parts')->nullable();
            $table->foreignId('store_item_id')->nullable()->constrained('store_items')->nullOnDelete();
            $table->decimal('store_quantity', 12, 3)->nullable();
            $table->decimal('cost', 14, 2)->nullable();
            $table->string('done_by')->nullable();
            $table->decimal('downtime_hours', 8, 1)->nullable();
            $table->boolean('fixed')->default(false);
            $table->date('fixed_on')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->foreignId('store_expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->foreignId('diary_entry_id')->nullable()->constrained('diary_entries')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('equipment_depreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->date('month_end');
            $table->decimal('amount', 14, 2);
            $table->timestamps();
            $table->unique(['equipment_id', 'month_end']);
        });

        Schema::table('loss_events', function (Blueprint $table) {
            $table->foreignId('equipment_id')->nullable()->after('feed_type_id')->constrained('equipment')->nullOnDelete();
        });

        // Ledger keys for the fixed-asset accounts, and accounts for the new expense categories
        if (Schema::hasTable('ledger_accounts')) {
            DB::table('ledger_accounts')->where('code', '1500')->whereNull('system_key')->update(['system_key' => 'fixed_assets']);
            DB::table('ledger_accounts')->where('code', '1590')->whereNull('system_key')->update(['system_key' => 'accum_depreciation']);
            \App\Support\ChartOfAccounts::seed();
        }
    }

    public function down(): void
    {
        Schema::table('loss_events', fn (Blueprint $t) => $t->dropConstrainedForeignId('equipment_id'));
        Schema::dropIfExists('equipment_depreciations');
        Schema::dropIfExists('equipment_logs');
        Schema::dropIfExists('equipment_schedules');
        Schema::dropIfExists('equipment');
    }
};
