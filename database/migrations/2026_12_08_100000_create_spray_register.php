<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spray register: every crop-protection application with product, dose against the label, plots and area,
 * operator, PPE and weather; the pre-harvest interval (PHI) and re-entry time follow from it. Produce harvested
 * inside a PHI is put on hold and cannot be sold until a manager releases it (e.g. a residue test) or it is destroyed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_items', function (Blueprint $table) {
            $table->string('active_ingredient')->nullable()->after('name');
            $table->decimal('label_rate_per_ha', 12, 3)->nullable()->after('withdrawal_days');   // in the item's unit per hectare
            $table->unsignedSmallInteger('rei_hours')->nullable()->after('label_rate_per_ha');    // re-entry interval
            $table->unsignedSmallInteger('max_applications')->nullable()->after('rei_hours');     // per crop season
        });

        Schema::create('spray_applications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('number', 30)->unique();
            $table->foreignId('crop_season_id')->constrained()->cascadeOnDelete();
            $table->date('applied_on');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->foreignId('store_item_id')->constrained();
            $table->string('target')->nullable();                  // pest, disease or weed
            $table->string('method', 20)->default('knapsack');
            $table->decimal('product_quantity', 12, 3);            // in the item's unit
            $table->decimal('water_litres', 10, 2)->nullable();
            $table->decimal('area_m2', 14, 2);
            $table->decimal('rate_per_ha', 12, 3)->nullable();
            $table->decimal('label_rate_per_ha', 12, 3)->nullable(); // as on the label that day
            $table->unsignedSmallInteger('phi_days')->default(0);
            $table->unsignedSmallInteger('rei_hours')->nullable();
            $table->date('harvest_allowed_from');
            $table->dateTime('reentry_after')->nullable();
            $table->string('operator_name');
            $table->json('ppe')->nullable();
            $table->string('wind', 10)->nullable();                // calm | light | strong
            $table->boolean('rain_expected')->default(false);
            $table->decimal('temperature_c', 4, 1)->nullable();
            $table->json('flags')->nullable();                     // under_label, rain_expected, no_ppe…
            $table->foreignId('diary_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['crop_season_id', 'harvest_allowed_from']);
        });

        Schema::create('spray_application_plots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spray_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crop_plot_id')->constrained()->cascadeOnDelete();
            $table->unique(['spray_application_id', 'crop_plot_id']);
        });

        Schema::table('produce_lots', function (Blueprint $table) {
            $table->boolean('on_hold')->default(false)->after('recalled');
            $table->string('hold_reason')->nullable()->after('on_hold');
            $table->foreignId('hold_released_by')->nullable()->after('hold_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('hold_released_at')->nullable()->after('hold_released_by');
            $table->string('release_note')->nullable()->after('hold_released_at');
        });

        Schema::table('crop_harvests', function (Blueprint $table) {
            $table->string('phi_reason')->nullable()->after('notes');   // why it was picked inside a waiting period
        });

        \App\Support\ChartOfAccounts::seed();   // expense account for the new herbicide category
    }

    public function down(): void
    {
        Schema::table('crop_harvests', fn (Blueprint $t) => $t->dropColumn('phi_reason'));
        Schema::table('produce_lots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hold_released_by');
            $table->dropColumn(['on_hold', 'hold_reason', 'hold_released_at', 'release_note']);
        });
        Schema::dropIfExists('spray_application_plots');
        Schema::dropIfExists('spray_applications');
        Schema::table('store_items', fn (Blueprint $t) => $t->dropColumn(['active_ingredient', 'label_rate_per_ha', 'rei_hours', 'max_applications']));
    }
};
