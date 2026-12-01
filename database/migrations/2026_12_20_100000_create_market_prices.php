<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Market price tracker: markets, items (what we sell and buy, linked to our products/store items), prices seen. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('markets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('town')->nullable();
            $table->decimal('distance_km', 8, 1)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('market_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('side', 4)->default('sell');             // sell | buy
            $table->string('unit');                                  // e.g. crate of 30, 50 kg basket, 100 kg bag
            $table->foreignId('produce_product_id')->nullable()->constrained('produce_products')->nullOnDelete();
            $table->foreignId('store_item_id')->nullable()->constrained('store_items')->nullOnDelete();
            $table->decimal('our_units', 12, 3)->nullable();         // how many of our product/store units make one market unit
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('market_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('market_item_id')->constrained('market_items')->cascadeOnDelete();
            $table->foreignId('market_id')->constrained('markets')->cascadeOnDelete();
            $table->date('seen_on')->index();
            $table->decimal('price', 12, 2);
            $table->decimal('price_high', 12, 2)->nullable();
            $table->string('source', 20)->default('visit');          // visit | phone | buyer | supplier | news
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_prices');
        Schema::dropIfExists('market_items');
        Schema::dropIfExists('markets');
    }
};
