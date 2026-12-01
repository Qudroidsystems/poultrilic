<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class PowerEvent extends Model
{
    use BelongsToFarm;

    public const KINDS = ['outage' => 'Power cut (grid off)', 'grid_token' => 'Prepaid units bought', 'grid_reading' => 'Grid meter reading', 'solar_reading' => 'Solar output reading'];

    protected $fillable = ['farm_id', 'kind', 'event_on', 'started_at', 'ended_at', 'hours', 'kwh', 'amount', 'reference', 'notes', 'expense_id', 'recorded_by'];

    protected $casts = ['event_on' => 'date', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'hours' => 'float', 'kwh' => 'float', 'amount' => 'float'];

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }
}
