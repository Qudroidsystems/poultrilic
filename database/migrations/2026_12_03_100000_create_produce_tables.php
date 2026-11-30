<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Farm produce register: every product that leaves a field, pen or pond is recorded as a numbered lot, then followed
 * through storage, sale, use or loss. Harvests by plot and grade create the lots.
 *
 *  produce_products   what the farm produces: unit, grades, link to a crop profile
 *  produce_lots       one lot = one product + grade + source + harvest date; lot code and QR token
 *  produce_movements  every change to a lot's quantity (harvested +, sold/given/used/spoiled/stolen −, returned +)
 *  crop_harvests      one pick of one plot: kg per grade, crates, fruit sample (drives the variety scorecard)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produce_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('code', 12);                           // used in lot codes, e.g. TOM
            $table->string('category', 20)->default('crop');      // crop | eggs | livestock | fish | byproduct | processed
            $table->string('unit', 20)->default('kg');            // kg | pieces | crates | birds | head | bags | litres
            $table->json('grades')->nullable();
            $table->foreignId('crop_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('shelf_life_days')->nullable();
            $table->decimal('default_price', 14, 2)->nullable();  // ₦ per unit
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('crop_harvests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crop_season_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crop_plot_id')->constrained()->cascadeOnDelete();
            $table->date('harvest_date');
            $table->json('grade_kg');                              // {"A": 30.5, "B": 12, "C": 4, "Reject": 2.5}
            $table->decimal('total_kg', 12, 3)->default(0);
            $table->decimal('marketable_kg', 12, 3)->default(0);
            $table->decimal('crates', 10, 2)->nullable();
            $table->decimal('crate_net_kg', 8, 2)->nullable();
            $table->unsignedInteger('sample_fruits')->nullable();
            $table->decimal('sample_grams', 12, 2)->nullable();
            $table->foreignId('diary_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['crop_season_id', 'harvest_date']);
        });

        Schema::create('produce_lots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('lot_code', 60)->unique();
            $table->string('qr_token', 16)->unique();
            $table->foreignId('produce_product_id')->constrained()->restrictOnDelete();
            $table->string('grade', 30)->nullable();
            $table->date('produced_on');
            $table->date('best_before')->nullable();
            $table->foreignId('crop_season_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('crop_plot_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('crop_harvest_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('livestock_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('storage_unit_id')->nullable()->constrained('land_units')->nullOnDelete();
            $table->decimal('quantity', 14, 3)->default(0);       // as produced
            $table->decimal('on_hand', 14, 3)->default(0);        // kept in step with movements
            $table->boolean('recalled')->default(false);
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['produce_product_id', 'on_hand']);
        });

        Schema::create('produce_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produce_lot_id')->constrained()->cascadeOnDelete();
            $table->date('moved_on');
            $table->string('type', 20);                            // harvested | sold | given | used | spoiled | stolen | returned | adjusted
            $table->decimal('quantity', 14, 3);                    // + in, − out
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('unit_price', 14, 2)->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('reference')->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['type', 'moved_on']);
        });

        $now = now();
        DB::table('produce_products')->insert([
            ['farm_id' => 1, 'name' => 'Eggs', 'code' => 'EGG', 'category' => 'eggs', 'unit' => 'pieces', 'grades' => json_encode(['Jumbo', 'Large', 'Medium', 'Small', 'Cracked']),
                'shelf_life_days' => 21, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['farm_id' => 1, 'name' => 'Poultry manure', 'code' => 'MAN', 'category' => 'byproduct', 'unit' => 'bags', 'grades' => null,
                'shelf_life_days' => null, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('produce_movements');
        Schema::dropIfExists('produce_lots');
        Schema::dropIfExists('crop_harvests');
        Schema::dropIfExists('produce_products');
    }
};
