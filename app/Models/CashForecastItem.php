<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class CashForecastItem extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'expected_on', 'direction', 'amount', 'description', 'done', 'created_by'];

    protected $casts = ['expected_on' => 'date', 'amount' => 'float', 'done' => 'boolean'];
}
