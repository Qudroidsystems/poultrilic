<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class WeatherHour extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'at', 'temp', 'rain_mm', 'wind_kmh'];

    protected $casts = ['at' => 'datetime', 'temp' => 'float', 'rain_mm' => 'float', 'wind_kmh' => 'float'];
}
