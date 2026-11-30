<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class WaterTank extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'name', 'capacity_l', 'water_source_id', 'land_unit_id', 'active'];

    protected $casts = ['capacity_l' => 'float', 'active' => 'boolean'];

    public function source()
    {
        return $this->belongsTo(WaterSource::class, 'water_source_id');
    }

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function levels()
    {
        return $this->hasMany(WaterTankLevel::class)->orderByDesc('read_on');
    }

    public function latestLevel()
    {
        return $this->hasOne(WaterTankLevel::class)->latestOfMany('read_on');
    }
}
