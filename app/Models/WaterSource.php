<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class WaterSource extends Model
{
    use BelongsToFarm;

    public const KINDS = ['borehole' => 'Borehole', 'public_supply' => 'Public supply', 'rainwater' => 'Rainwater harvesting', 'tanker' => 'Water tanker',
        'dam_stream' => 'Dam / stream', 'well' => 'Hand-dug well'];

    public const MEASURES = ['meter' => 'Water meter reading', 'pump_minutes' => 'Pump running time × pump flow', 'delivery' => 'Litres delivered (tanker)', 'estimate' => 'Estimate'];

    protected $fillable = ['farm_id', 'name', 'kind', 'measured_by', 'meter_unit', 'pump_flow_lph', 'cost_per_1000l', 'land_unit_id', 'active', 'notes'];

    protected $casts = ['pump_flow_lph' => 'float', 'cost_per_1000l' => 'float', 'active' => 'boolean'];

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function draws()
    {
        return $this->hasMany(WaterDraw::class);
    }

    public function lastMeterReading(?int $exceptId = null): ?WaterDraw
    {
        return $this->draws()->where('method', 'meter')->whereNotNull('meter_reading')->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->orderByDesc('drawn_on')->orderByDesc('id')->first();
    }
}
