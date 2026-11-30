<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money for crops, and weekly plot counts.
 *
 *  expenses.enterprise          poultry (all existing rows) | crops | livestock | general — poultry figures only count poultry rows
 *  expenses.crop_season_id      the crop season a cost belongs to
 *  expenses.crop_variety_id     a direct cost for one variety; empty = shared by the season's varieties
 *  expenses.quantity/unit/unit_cost  e.g. 4 bags × ₦38,000
 *  crop_seasons.manual_split    {variety_id: percent} when shared costs are split by manual percentages
 *  crop_plot_counts             weekly stand, flowering, disease and pest counts per plot (the trial's weekly log)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('enterprise', 12)->default('poultry')->after('id')->index();
            $table->foreignId('crop_season_id')->nullable()->after('flock_id')->constrained()->nullOnDelete();
            $table->foreignId('crop_variety_id')->nullable()->after('crop_season_id')->constrained()->nullOnDelete();
            $table->decimal('quantity', 14, 3)->nullable()->after('vendor');
            $table->string('unit', 30)->nullable()->after('quantity');
            $table->decimal('unit_cost', 14, 2)->nullable()->after('unit');
        });

        Schema::table('crop_seasons', function (Blueprint $table) {
            $table->json('manual_split')->nullable()->after('cost_allocation');
        });

        Schema::create('crop_plot_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crop_season_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crop_plot_id')->constrained()->cascadeOnDelete();
            $table->date('counted_on');
            $table->smallInteger('week_no')->nullable();
            $table->unsignedInteger('living')->nullable();
            $table->unsignedInteger('flowering')->nullable();
            $table->unsignedInteger('assessed')->nullable();
            $table->unsignedInteger('diseased')->nullable();
            $table->unsignedInteger('pest_affected')->nullable();
            $table->decimal('irrigation_minutes', 8, 1)->nullable();
            $table->string('fertigation', 500)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['crop_season_id', 'counted_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crop_plot_counts');
        Schema::table('crop_seasons', fn (Blueprint $t) => $t->dropColumn('manual_split'));
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('crop_variety_id');
            $table->dropConstrainedForeignId('crop_season_id');
            $table->dropColumn(['enterprise', 'quantity', 'unit', 'unit_cost']);
        });
    }
};
