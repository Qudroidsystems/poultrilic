<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class Market extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'name', 'town', 'distance_km', 'active'];

    protected $casts = ['distance_km' => 'float', 'active' => 'boolean'];
}
