<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

/** A crop profile: crop period, stages, activities and varieties. Set by the admin, with system suggestions. */
class Crop extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'name', 'slug', 'family', 'icon', 'color', 'reference', 'nursery_days_min', 'nursery_days_max',
        'cycle_weeks', 'first_harvest_week', 'first_harvest_week_min', 'first_harvest_week_max', 'crate_kg', 'grades', 'notes', 'active'];

    protected $casts = ['grades' => 'array', 'active' => 'boolean', 'crate_kg' => 'float',
        'cycle_weeks' => 'integer', 'first_harvest_week' => 'integer', 'nursery_days_min' => 'integer', 'nursery_days_max' => 'integer'];

    public function stages()
    {
        return $this->hasMany(CropStage::class)->orderBy('start_week')->orderBy('sort');
    }

    public function activities()
    {
        return $this->hasMany(CropActivityTemplate::class)->orderBy('start_week')->orderBy('sort');
    }

    public function varieties()
    {
        return $this->hasMany(CropVariety::class)->orderBy('name');
    }

    public function seasons()
    {
        return $this->hasMany(CropSeason::class);
    }

    public function changes()
    {
        return $this->hasMany(CropProfileChange::class)->latest('id');
    }

    public function referenceLabel(): string
    {
        return $this->reference === 'sowing' ? 'sowing' : 'transplanting';
    }

    public function gradeList(): array
    {
        return $this->grades ?: ['A', 'B', 'C', 'Reject'];
    }
}
