<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Water use register: sources, tanks, water drawn, water used (by purpose, flock, crop season and land area) and tank levels. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('water_sources', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('kind', 20)->default('borehole');         // borehole | public_supply | rainwater | tanker | dam_stream | well
            $table->string('measured_by', 20)->default('estimate');   // meter | pump_minutes | delivery | estimate
            $table->string('meter_unit', 10)->default('m3');          // m3 | litres
            $table->decimal('pump_flow_lph', 10, 2)->nullable();      // litres per hour, for pump minutes
            $table->decimal('cost_per_1000l', 10, 2)->nullable();
            $table->foreignId('land_unit_id')->nullable()->constrained('land_units')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('water_tanks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->decimal('capacity_l', 12, 2);
            $table->foreignId('water_source_id')->nullable()->constrained('water_sources')->nullOnDelete();
            $table->foreignId('land_unit_id')->nullable()->constrained('land_units')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('water_tank_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('water_tank_id')->constrained('water_tanks')->cascadeOnDelete();
            $table->date('read_on');
            $table->decimal('litres', 12, 2);
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['water_tank_id', 'read_on']);
        });

        Schema::create('water_draws', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('water_source_id')->constrained('water_sources')->cascadeOnDelete();
            $table->date('drawn_on')->index();
            $table->string('method', 20);                             // meter | pump_minutes | delivery | estimate
            $table->decimal('meter_reading', 14, 3)->nullable();
            $table->boolean('meter_baseline')->default(false);        // first reading or meter replaced: no litres counted
            $table->decimal('pump_minutes', 8, 1)->nullable();
            $table->decimal('litres', 14, 2)->default(0);
            $table->decimal('cost', 12, 2)->nullable();
            $table->string('supplier')->nullable();
            $table->string('reference')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('water_uses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->date('used_on')->index();
            $table->string('purpose', 30);
            $table->decimal('litres', 14, 2);
            $table->string('method', 20)->default('estimate');        // meter | pump_minutes | containers | tank | estimate | diary
            $table->decimal('pump_minutes', 8, 1)->nullable();
            $table->foreignId('water_source_id')->nullable()->constrained('water_sources')->nullOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained('flocks')->nullOnDelete();
            $table->unsignedInteger('birds')->nullable();
            $table->foreignId('crop_season_id')->nullable()->constrained('crop_seasons')->nullOnDelete();
            $table->foreignId('land_unit_id')->nullable()->constrained('land_units')->nullOnDelete();
            $table->decimal('area_value', 12, 3)->nullable();
            $table->string('area_unit', 10)->nullable();
            $table->decimal('area_m2', 14, 2)->nullable();
            $table->foreignId('diary_entry_id')->nullable()->unique()->constrained('diary_entries')->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['flock_id', 'used_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('water_uses');
        Schema::dropIfExists('water_draws');
        Schema::dropIfExists('water_tank_levels');
        Schema::dropIfExists('water_tanks');
        Schema::dropIfExists('water_sources');
    }
};
