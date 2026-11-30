<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class WaterDraw extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'water_source_id', 'drawn_on', 'method', 'meter_reading', 'meter_baseline', 'pump_minutes', 'litres', 'cost',
        'supplier', 'reference', 'expense_id', 'notes', 'recorded_by'];

    protected $casts = ['drawn_on' => 'date', 'meter_reading' => 'float', 'meter_baseline' => 'boolean', 'pump_minutes' => 'float', 'litres' => 'float', 'cost' => 'float'];

    public function source()
    {
        return $this->belongsTo(WaterSource::class, 'water_source_id');
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
