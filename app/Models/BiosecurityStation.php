<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class BiosecurityStation extends Model
{
    use BelongsToFarm;

    public const KINDS = ['footbath' => 'Footbath', 'hand_wash' => 'Hand-wash point', 'vehicle_dip' => 'Vehicle dip / wheel spray', 'bait_station' => 'Rodent bait station', 'other' => 'Other'];

    protected $fillable = ['farm_id', 'name', 'kind', 'land_unit_id', 'change_every_days', 'product', 'active', 'notes'];

    protected $casts = ['active' => 'boolean', 'change_every_days' => 'integer'];

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function changes()
    {
        return $this->hasMany(BiosecurityRecord::class)->where('kind', 'station_change');
    }

    public function lastChange()
    {
        return $this->hasOne(BiosecurityRecord::class)->where('kind', 'station_change')->latestOfMany('done_on');
    }
}
