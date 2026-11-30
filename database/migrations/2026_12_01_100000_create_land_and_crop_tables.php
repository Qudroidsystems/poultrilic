<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records core, part 1: farms, the land register and crops.
 *
 *  farms                      one row per farm (Prime Farm first); every new table carries farm_id
 *  land_units                 every field, block, plot, house, pen, pond, store... with its size
 *  crops                      crop profile: crop period, reference date, first-harvest week
 *  crop_stages                growth stages by week (week 0 = nursery, week 1 = first week after the reference date)
 *  crop_activity_templates    the farm activities for each stage / week range
 *  crop_varieties             varieties with their own timings (seed-packet days to maturity)
 *  crop_profile_changes       log of every change and accepted suggestion to a crop profile
 *  crop_seasons               one trial or production run on a piece of land
 *  crop_plots                 variety x block plots with stands and area
 *  crop_stage_observations    stages confirmed in the field (date, plot, photo)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('location')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamps();
        });
        DB::table('farms')->insert(['id' => 1, 'name' => config('poultrilic.farm_name', 'Prime Farm'), 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('land_units', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('parent_id')->nullable()->constrained('land_units')->nullOnDelete();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->string('kind', 20)->default('field');       // field | block | plot | greenhouse | poultry_house | pen | pond | store | nursery | academy | other
            $table->decimal('area_value', 14, 4)->default(0);   // as entered
            $table->string('area_unit', 10)->default('acre');   // acre | hectare | m2 | ft2 | plot
            $table->decimal('area_m2', 16, 4)->default(0);      // standard value
            $table->string('tenure', 12)->default('owned');     // owned | leased | shared | other
            $table->date('lease_ends')->nullable();
            $table->string('status', 12)->default('active');    // active | retired
            $table->string('location')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('crops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('slug');
            $table->string('family')->nullable();                // for rotation (e.g. Solanaceae)
            $table->string('icon', 60)->default('ri-plant-line');
            $table->string('color', 9)->default('#e2533d');
            $table->string('reference', 12)->default('transplant'); // transplant | sowing
            $table->unsignedSmallInteger('nursery_days_min')->nullable();
            $table->unsignedSmallInteger('nursery_days_max')->nullable();
            $table->unsignedSmallInteger('cycle_weeks')->default(12);          // weeks in the field from the reference date
            $table->unsignedSmallInteger('first_harvest_week')->nullable();
            $table->unsignedSmallInteger('first_harvest_week_min')->nullable();
            $table->unsignedSmallInteger('first_harvest_week_max')->nullable();
            $table->decimal('crate_kg', 8, 2)->default(25);
            $table->json('grades')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['farm_id', 'slug']);
        });

        Schema::create('crop_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->smallInteger('start_week');
            $table->smallInteger('end_week');
            $table->string('signs')->nullable();                 // what marks the start, e.g. "first open flower"
            $table->string('watch_for')->nullable();             // what to scout for at this stage
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('crop_activity_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('activity_type', 30)->default('other'); // scouting | fertigation | irrigation | spraying | weeding | gap_fill | staking | pruning | harvest | other
            $table->smallInteger('start_week');
            $table->smallInteger('end_week');
            $table->string('frequency', 12)->default('weekly');    // once | daily | weekly | times_week
            $table->unsignedTinyInteger('times_per_week')->nullable();
            $table->string('who')->nullable();
            $table->string('notes')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('crop_varieties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 12)->nullable();               // used in plot labels, e.g. C26
            $table->string('seed_company')->nullable();
            $table->unsignedSmallInteger('days_to_maturity')->nullable();
            $table->unsignedSmallInteger('first_harvest_week')->nullable(); // overrides the crop's
            $table->unsignedSmallInteger('cycle_weeks')->nullable();
            $table->string('resistance')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('crop_profile_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('summary', 500);
            $table->string('source', 12)->default('admin');       // admin | suggestion | template
            $table->timestamps();
        });

        Schema::create('crop_seasons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('crop_id')->constrained()->restrictOnDelete();
            $table->foreignId('land_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('type', 12)->default('production');    // trial | production
            $table->date('sowing_date')->nullable();
            $table->date('transplant_date')->nullable();
            $table->date('actual_first_harvest')->nullable();
            $table->date('final_harvest')->nullable();
            $table->boolean('closed')->default(false);
            $table->decimal('crate_kg', 8, 2)->nullable();
            $table->string('cost_allocation', 12)->default('plants'); // plants | area | use | manual
            $table->decimal('row_spacing_m', 6, 2)->nullable();
            $table->decimal('plant_spacing_m', 6, 2)->nullable();
            $table->unsignedSmallInteger('blocks')->default(1);
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('crop_plots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crop_season_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crop_variety_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('land_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('block_no')->default(1);
            $table->unsignedSmallInteger('strip_order')->default(1);
            $table->string('label', 40);
            $table->unsignedInteger('planted_stands')->default(0);
            $table->unsignedInteger('established_stands')->nullable();
            $table->decimal('area_value', 14, 4)->default(0);
            $table->string('area_unit', 10)->default('m2');
            $table->decimal('area_m2', 16, 4)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('crop_stage_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crop_season_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crop_plot_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('crop_stage_id')->constrained()->cascadeOnDelete();
            $table->date('observed_on');
            $table->string('notes', 1000)->nullable();
            $table->string('photo_path')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crop_stage_observations');
        Schema::dropIfExists('crop_plots');
        Schema::dropIfExists('crop_seasons');
        Schema::dropIfExists('crop_profile_changes');
        Schema::dropIfExists('crop_varieties');
        Schema::dropIfExists('crop_activity_templates');
        Schema::dropIfExists('crop_stages');
        Schema::dropIfExists('crops');
        Schema::dropIfExists('land_units');
        Schema::dropIfExists('farms');
    }
};
