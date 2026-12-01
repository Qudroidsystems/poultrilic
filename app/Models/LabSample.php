<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class LabSample extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'number', 'lab_test_type_id', 'sampled_on', 'sent_on', 'results_on', 'lab_name', 'lab_reference', 'land_unit_id', 'area_m2', 'crop_season_id',
        'water_source_id', 'flock_id', 'feed_type_id', 'description', 'depth', 'cost', 'expense_id', 'report_path', 'interpretation', 'sampled_by', 'recorded_by'];

    protected $casts = ['sampled_on' => 'date', 'sent_on' => 'date', 'results_on' => 'date', 'area_m2' => 'float', 'cost' => 'float'];

    public function type()
    {
        return $this->belongsTo(LabTestType::class, 'lab_test_type_id');
    }

    public function results()
    {
        return $this->hasMany(LabResult::class);
    }

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }

    public function source()
    {
        return $this->belongsTo(WaterSource::class, 'water_source_id');
    }

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function feedType()
    {
        return $this->belongsTo(FeedType::class);
    }

    public function status(): string
    {
        return $this->results_on ? 'results' : ($this->sent_on ? 'at the lab' : 'sampled');
    }

    public function subject(): string
    {
        return collect([$this->land?->name, $this->season?->name, $this->source?->name, $this->flock?->display_name, $this->feedType?->name, $this->description])->filter()->implode(' · ');
    }
}
