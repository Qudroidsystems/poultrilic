<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class TaskRate extends Model
{
    use BelongsToFarm;

    public const UNITS = ['hour' => 'hour', 'day' => 'day', 'crate' => 'crate', 'kg' => 'kg', 'bag' => 'bag', 'plot' => 'plot', 'row' => 'row', 'stand' => 'plant', 'job' => 'job'];

    protected $fillable = ['farm_id', 'name', 'activity_type', 'unit', 'rate', 'active'];

    protected $casts = ['rate' => 'float', 'active' => 'boolean'];
}
