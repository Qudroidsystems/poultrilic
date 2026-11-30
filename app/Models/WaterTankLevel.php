<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WaterTankLevel extends Model
{
    protected $fillable = ['water_tank_id', 'read_on', 'litres', 'notes', 'recorded_by'];

    protected $casts = ['read_on' => 'date', 'litres' => 'float'];

    public function tank()
    {
        return $this->belongsTo(WaterTank::class, 'water_tank_id');
    }
}
