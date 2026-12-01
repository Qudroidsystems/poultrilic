<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Weather: daily forecast and the farm's own rain-gauge / thermometer readings, and the hourly forecast for spraying windows. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weather_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->date('day');
            $table->string('kind', 10);                  // forecast | observed
            $table->string('source', 20);                 // open-meteo | openweather | farm
            $table->decimal('t_max', 5, 1)->nullable();
            $table->decimal('t_min', 5, 1)->nullable();
            $table->decimal('rain_mm', 7, 1)->nullable();
            $table->unsignedTinyInteger('rain_chance')->nullable();
            $table->decimal('wind_kmh', 6, 1)->nullable();
            $table->unsignedTinyInteger('humidity')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['farm_id', 'day', 'kind']);
        });

        Schema::create('weather_hours', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->dateTime('at');                       // farm local time
            $table->decimal('temp', 5, 1)->nullable();
            $table->decimal('rain_mm', 6, 1)->nullable();
            $table->decimal('wind_kmh', 6, 1)->nullable();
            $table->timestamps();
            $table->unique(['farm_id', 'at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weather_hours');
        Schema::dropIfExists('weather_days');
    }
};
