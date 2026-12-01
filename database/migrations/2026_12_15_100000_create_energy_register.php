<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Energy and fuel: bulk fuel bought into drums/tanks, power cuts, grid tokens and meter readings, solar output. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuel_purchases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->date('bought_on')->index();
            $table->string('fuel_type', 10);                       // diesel | petrol | gas | kerosene
            $table->decimal('litres', 10, 2);
            $table->decimal('cost', 14, 2);
            $table->string('vendor')->nullable();
            $table->string('reference')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('power_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('kind', 20);                            // outage | grid_token | grid_reading | solar_reading
            $table->date('event_on')->index();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->decimal('hours', 8, 2)->nullable();
            $table->decimal('kwh', 12, 2)->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('reference')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('equipment_logs', function (Blueprint $table) {
            $table->boolean('from_fuel_stock')->default(false)->after('fuel_litres');
        });
    }

    public function down(): void
    {
        Schema::table('equipment_logs', fn (Blueprint $t) => $t->dropColumn('from_fuel_stock'));
        Schema::dropIfExists('power_events');
        Schema::dropIfExists('fuel_purchases');
    }
};
