<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class WeatherDay extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'day', 'kind', 'source', 't_max', 't_min', 'rain_mm', 'rain_chance', 'wind_kmh', 'humidity', 'notes', 'recorded_by'];

    protected $casts = ['day' => 'date', 't_max' => 'float', 't_min' => 'float', 'rain_mm' => 'float', 'wind_kmh' => 'float', 'rain_chance' => 'integer', 'humidity' => 'integer'];
}
