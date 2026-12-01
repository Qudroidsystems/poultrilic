<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Soil, water and lab tests: test types with parameters and ranges, samples linked to land/season/water/flock/feed, results flagged against ranges. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lab_test_types', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('sample_kind', 20);       // soil | water | feed | leaf | blood | post_mortem | other
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('lab_parameters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_test_type_id')->constrained('lab_test_types')->cascadeOnDelete();
            $table->string('name');
            $table->string('unit', 30)->nullable();
            $table->decimal('min_ok', 14, 4)->nullable();
            $table->decimal('max_ok', 14, 4)->nullable();
            $table->boolean('is_text')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('lab_samples', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('number', 20)->unique();
            $table->foreignId('lab_test_type_id')->constrained('lab_test_types');
            $table->date('sampled_on')->index();
            $table->date('sent_on')->nullable();
            $table->date('results_on')->nullable();
            $table->string('lab_name')->nullable();
            $table->string('lab_reference')->nullable();
            $table->foreignId('land_unit_id')->nullable()->constrained('land_units')->nullOnDelete();
            $table->decimal('area_m2', 14, 2)->nullable();
            $table->foreignId('crop_season_id')->nullable()->constrained('crop_seasons')->nullOnDelete();
            $table->foreignId('water_source_id')->nullable()->constrained('water_sources')->nullOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained('flocks')->nullOnDelete();
            $table->foreignId('feed_type_id')->nullable()->constrained('feed_types')->nullOnDelete();
            $table->string('description')->nullable();
            $table->string('depth')->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->string('report_path')->nullable();
            $table->text('interpretation')->nullable();
            $table->string('sampled_by')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('lab_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_sample_id')->constrained('lab_samples')->cascadeOnDelete();
            $table->foreignId('lab_parameter_id')->constrained('lab_parameters')->cascadeOnDelete();
            $table->decimal('value', 16, 4)->nullable();
            $table->string('text_value')->nullable();
            $table->string('flag', 10)->nullable();   // low | ok | high
            $table->timestamps();
            $table->unique(['lab_sample_id', 'lab_parameter_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_results');
        Schema::dropIfExists('lab_samples');
        Schema::dropIfExists('lab_parameters');
        Schema::dropIfExists('lab_test_types');
    }
};
