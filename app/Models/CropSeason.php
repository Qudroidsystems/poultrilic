<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use App\Services\CropCalendar;
use Illuminate\Database\Eloquent\Model;

/** One trial or production run of a crop on a piece of land. */
class CropSeason extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'crop_id', 'land_unit_id', 'name', 'type', 'sowing_date', 'transplant_date', 'actual_first_harvest',
        'final_harvest', 'closed', 'crate_kg', 'cost_allocation', 'manual_split', 'row_spacing_m', 'plant_spacing_m', 'blocks', 'manager_id', 'notes', 'created_by'];

    protected $casts = ['sowing_date' => 'date', 'transplant_date' => 'date', 'actual_first_harvest' => 'date', 'final_harvest' => 'date',
        'closed' => 'boolean', 'crate_kg' => 'float', 'manual_split' => 'array', 'row_spacing_m' => 'float', 'plant_spacing_m' => 'float', 'blocks' => 'integer'];

    public function crop()
    {
        return $this->belongsTo(Crop::class);
    }

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function plots()
    {
        return $this->hasMany(CropPlot::class)->orderBy('block_no')->orderBy('strip_order');
    }

    public function observations()
    {
        return $this->hasMany(CropStageObservation::class)->orderByDesc('observed_on');
    }

    public function harvests()
    {
        return $this->hasMany(CropHarvest::class)->orderBy('harvest_date');
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class)->orderByDesc('expense_date')->orderByDesc('id');
    }

    public function counts()
    {
        return $this->hasMany(CropPlotCount::class)->orderByDesc('counted_on');
    }

    public function calendar(?\DateTimeInterface $on = null): array
    {
        return app(CropCalendar::class)->status($this, $on);
    }

    public function areaM2(): float
    {
        return (float) $this->plots->sum('area_m2');
    }
}
