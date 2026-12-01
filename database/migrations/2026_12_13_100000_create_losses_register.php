<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Losses register: physical stock counts (eggs, birds, feed, produce lots, store items) against the books,
 * and loss cases (theft, missing, predators, damage, spoilage, cash) with value, recovery and follow-up.
 * daily_entries.eggs_missing: eggs found missing at a count or stolen, taken off the flock's egg stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_entries', function (Blueprint $table) {
            $table->integer('eggs_missing')->default(0)->after('bad_eggs');
        });

        Schema::create('loss_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('number', 20)->unique();
            $table->date('found_on')->index();
            $table->date('occurred_on')->nullable();
            $table->string('kind', 20);                       // theft | missing | predator | damage | spoilage | fraud | other
            $table->string('item_type', 20);                  // eggs | birds | feed | produce | store | equipment | cash | other
            $table->string('item_name')->nullable();
            $table->foreignId('flock_id')->nullable()->constrained('flocks')->nullOnDelete();
            $table->foreignId('produce_lot_id')->nullable()->constrained('produce_lots')->nullOnDelete();
            $table->foreignId('store_item_id')->nullable()->constrained('store_items')->nullOnDelete();
            $table->foreignId('feed_type_id')->nullable()->constrained('feed_types')->nullOnDelete();
            $table->foreignId('land_unit_id')->nullable()->constrained('land_units')->nullOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 20);
            $table->decimal('unit_value', 14, 2)->default(0);
            $table->decimal('value', 14, 2)->default(0);
            $table->decimal('recovered_quantity', 14, 3)->default(0);
            $table->decimal('recovered_value', 14, 2)->default(0);
            $table->text('description')->nullable();
            $table->string('suspected')->nullable();
            $table->boolean('reported_to_police')->default(false);
            $table->string('police_reference')->nullable();
            $table->boolean('stock_adjusted')->default(false);
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->string('status', 10)->default('open');   // open | closed
            $table->text('action_taken')->nullable();
            $table->date('closed_on')->nullable();
            $table->string('found_by')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->date('counted_on')->index();
            $table->string('item_type', 20);                  // eggs | birds | feed | produce | store
            $table->foreignId('flock_id')->nullable()->constrained('flocks')->nullOnDelete();
            $table->foreignId('produce_lot_id')->nullable()->constrained('produce_lots')->nullOnDelete();
            $table->foreignId('store_item_id')->nullable()->constrained('store_items')->nullOnDelete();
            $table->string('item_name');
            $table->decimal('expected', 14, 3);
            $table->decimal('counted', 14, 3);
            $table->decimal('difference', 14, 3);
            $table->string('unit', 20);
            $table->decimal('unit_value', 14, 2)->default(0);
            $table->decimal('value_difference', 14, 2)->default(0);
            $table->string('counted_by')->nullable();
            $table->string('witness')->nullable();
            $table->text('explanation')->nullable();
            $table->boolean('stock_adjusted')->default(false);
            $table->foreignId('loss_event_id')->nullable()->constrained('loss_events')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('loss_events');
        Schema::table('daily_entries', fn (Blueprint $t) => $t->dropColumn('eggs_missing'));
    }
};
