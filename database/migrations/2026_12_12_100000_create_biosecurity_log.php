<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Biosecurity log: stations (footbaths, hand-wash, vehicle dips, bait stations), the visitor log with the poultry-contact rule,
 * and records of station changes, house cleaning and disinfection, rodent and pest control, dead-bird disposal,
 * perimeter checks and breaches.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biosecurity_stations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('kind', 20)->default('footbath');      // footbath | hand_wash | vehicle_dip | bait_station | other
            $table->foreignId('land_unit_id')->nullable()->constrained('land_units')->nullOnDelete();
            $table->unsignedSmallInteger('change_every_days')->default(3);
            $table->string('product')->nullable();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('biosecurity_visits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->date('visited_on')->index();
            $table->time('time_in')->nullable();
            $table->time('time_out')->nullable();
            $table->string('name');
            $table->string('organisation')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('purpose', 20)->default('other');
            $table->string('vehicle_reg', 30)->nullable();
            $table->boolean('vehicle_disinfected')->default(false);
            $table->boolean('entered_bird_areas')->default(false);
            $table->json('land_unit_ids')->nullable();
            $table->boolean('other_poultry_contact')->default(false);
            $table->date('last_contact_on')->nullable();
            $table->string('contact_where')->nullable();
            $table->boolean('footbath')->default(false);
            $table->boolean('ppe')->default(false);
            $table->boolean('allowed')->default(true);
            $table->string('override_reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('flags')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('biosecurity_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->date('done_on')->index();
            $table->string('kind', 20);                              // station_change | cleaning | pest_control | disposal | perimeter | incident
            $table->foreignId('biosecurity_station_id')->nullable()->constrained('biosecurity_stations')->nullOnDelete();
            $table->foreignId('land_unit_id')->nullable()->constrained('land_units')->nullOnDelete();
            $table->decimal('area_value', 12, 3)->nullable();
            $table->string('area_unit', 10)->nullable();
            $table->decimal('area_m2', 14, 2)->nullable();
            $table->foreignId('flock_id')->nullable()->constrained('flocks')->nullOnDelete();
            $table->string('cleaning_type', 20)->nullable();         // routine | terminal | after_disease
            $table->foreignId('store_item_id')->nullable()->constrained('store_items')->nullOnDelete();
            $table->string('product')->nullable();
            $table->decimal('quantity', 12, 3)->nullable();
            $table->string('unit', 20)->nullable();
            $table->unsignedInteger('count')->nullable();            // birds disposed, rodents caught, baits laid
            $table->string('method', 30)->nullable();
            $table->string('outcome', 10)->default('ok');            // ok | problem
            $table->text('details')->nullable();
            $table->text('action_taken')->nullable();
            $table->date('resolved_on')->nullable();
            $table->string('resolved_note')->nullable();
            $table->string('operator_name')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->foreignId('diary_entry_id')->nullable()->constrained('diary_entries')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['kind', 'done_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biosecurity_records');
        Schema::dropIfExists('biosecurity_visits');
        Schema::dropIfExists('biosecurity_stations');
    }
};
