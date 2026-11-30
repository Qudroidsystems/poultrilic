<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feed management: feed types with nutrient targets, which feed each flock is on (so daily feeding is counted
 * against the right stock), feed ingredients with nutrient values, own-mix formulas, and mixing batches that use
 * the store's ingredients and add bags of feed to stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feed_types', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('stage', 20)->default('layer');     // chick | grower | layer | broiler_starter | broiler_finisher | other
            $table->decimal('target_cp_min', 5, 2)->nullable(); // crude protein %
            $table->decimal('target_cp_max', 5, 2)->nullable();
            $table->unsignedSmallInteger('target_me_min')->nullable(); // kcal/kg
            $table->unsignedSmallInteger('target_me_max')->nullable();
            $table->decimal('target_ca_min', 5, 2)->nullable();
            $table->decimal('target_ca_max', 5, 2)->nullable();
            $table->decimal('target_avp_min', 5, 2)->nullable();
            $table->decimal('target_g_bird_day', 6, 1)->nullable();   // expected intake
            $table->foreignId('store_item_id')->nullable()->constrained()->nullOnDelete(); // bought through purchasing
            $table->boolean('active')->default(true);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('feed_purchases', function (Blueprint $table) {
            $table->foreignId('feed_type_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::create('flock_feed_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flock_id')->constrained()->cascadeOnDelete();
            $table->foreignId('feed_type_id')->constrained()->cascadeOnDelete();
            $table->date('from_date');
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['flock_id', 'from_date']);
        });

        Schema::create('feed_ingredients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->foreignId('store_item_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('cp_pct', 6, 2)->default(0);
            $table->unsignedSmallInteger('me_kcal')->default(0);
            $table->decimal('ca_pct', 6, 2)->default(0);
            $table->decimal('avp_pct', 6, 2)->default(0);
            $table->decimal('lys_pct', 6, 2)->default(0);
            $table->decimal('met_pct', 6, 2)->default(0);
            $table->decimal('max_pct', 5, 2)->nullable();       // usual maximum share of the feed
            $table->decimal('price_per_kg', 10, 2)->nullable(); // when not bought through the store
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('feed_formulas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->foreignId('feed_type_id')->constrained()->cascadeOnDelete();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('feed_formula_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feed_formula_id')->constrained()->cascadeOnDelete();
            $table->foreignId('feed_ingredient_id')->constrained()->cascadeOnDelete();
            $table->decimal('kg_per_tonne', 8, 2);
            $table->timestamps();
        });

        Schema::create('feed_mixings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('number', 30)->unique();
            $table->foreignId('feed_formula_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('feed_type_id')->constrained();
            $table->date('mixed_on');
            $table->decimal('batch_kg', 10, 2);
            $table->decimal('bags', 10, 2);                    // in standard bags (the farm's bag weight)
            $table->decimal('cost_total', 14, 2)->default(0);
            $table->decimal('cost_per_bag', 12, 2)->default(0);
            $table->string('operator_name')->nullable();
            $table->foreignId('diary_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('feed_mixing_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feed_mixing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('feed_ingredient_id')->constrained();
            $table->decimal('kg', 10, 2);
            $table->decimal('cost', 14, 2)->default(0);
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['feed_mixing_lines', 'feed_mixings', 'feed_formula_lines', 'feed_formulas', 'feed_ingredients', 'flock_feed_changes'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('feed_purchases', fn (Blueprint $t) => $t->dropConstrainedForeignId('feed_type_id'));
        Schema::dropIfExists('feed_types');
    }
};
