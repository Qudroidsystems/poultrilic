<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class FuelPurchase extends Model
{
    use BelongsToFarm;

    public const TYPES = ['diesel' => 'Diesel', 'petrol' => 'Petrol', 'gas' => 'Gas (LPG)', 'kerosene' => 'Kerosene'];

    protected $fillable = ['farm_id', 'bought_on', 'fuel_type', 'litres', 'cost', 'vendor', 'reference', 'expense_id', 'recorded_by'];

    protected $casts = ['bought_on' => 'date', 'litres' => 'float', 'cost' => 'float'];

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }
}
