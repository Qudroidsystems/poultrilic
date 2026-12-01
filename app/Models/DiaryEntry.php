<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use App\Support\Area;
use Illuminate\Database\Eloquent\Model;

/** One piece of farm work recorded on the day: who, where, when, on how much land, with what, and the result. */
class DiaryEntry extends Model
{
    use BelongsToFarm;

    public const TYPES = [
        // crops and land
        'land_preparation' => 'Land preparation', 'nursery' => 'Nursery work', 'planting' => 'Planting / sowing', 'transplanting' => 'Transplanting',
        'gap_fill' => 'Gap-filling', 'irrigation' => 'Irrigation', 'fertigation' => 'Fertigation / fertiliser', 'spraying' => 'Spraying',
        'scouting' => 'Scouting', 'weeding' => 'Weeding', 'staking' => 'Staking / tying', 'pruning' => 'Pruning', 'harvest' => 'Harvest',
        // animals
        'feeding' => 'Feeding', 'egg_collection' => 'Egg collection', 'vaccination' => 'Vaccination', 'medication' => 'Medication / treatment',
        'cleaning' => 'Cleaning / disinfection', 'mortality' => 'Dead birds or animals removed',
        // farm-wide
        'repairs' => 'Repairs / maintenance', 'security' => 'Security patrol', 'delivery' => 'Delivery / dispatch', 'water' => 'Water supply',
        'other' => 'Other',
    ];

    /** Work done on land: these need the area worked (acres, plots, m²…). */
    public const AREA_TYPES = ['land_preparation', 'planting', 'transplanting', 'gap_fill', 'irrigation', 'fertigation', 'spraying',
        'scouting', 'weeding', 'staking', 'pruning', 'harvest'];

    public const FLAGS = [
        'no_area' => 'No area recorded for work on land',
        'no_workers' => 'No workers recorded',
        'untrained' => 'Done by someone not trained for it',
        'late' => 'Recorded after the day',
    ];

    protected $fillable = ['farm_id', 'entry_date', 'start_time', 'end_time', 'activity_type', 'title', 'crop_season_id', 'plot_ids',
        'crop_activity_template_id', 'land_unit_id', 'flock_id', 'livestock_unit_id', 'area_value', 'area_unit', 'area_m2', 'quantity',
        'quantity_unit', 'water_litres', 'notes', 'is_late', 'late_reason', 'review_flags', 'recorded_by'];

    protected $casts = ['entry_date' => 'date', 'plot_ids' => 'array', 'review_flags' => 'array', 'is_late' => 'boolean',
        'area_value' => 'float', 'area_m2' => 'float', 'quantity' => 'float', 'water_litres' => 'float'];

    protected static function booted()
    {
        static::saving(function (DiaryEntry $e) {
            $e->area_m2 = $e->area_value !== null && $e->area_value !== '' ? Area::toM2((float) $e->area_value, $e->area_unit ?: 'm2') : null;
        });
        // Litres on a diary entry go into the water use register
        static::saved(fn (DiaryEntry $e) => app(\App\Services\WaterBook::class)->syncFromDiary($e));
        static::deleted(fn (DiaryEntry $e) => \App\Models\WaterUse::where('diary_entry_id', $e->id)->delete());
    }

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }

    public function template()
    {
        return $this->belongsTo(CropActivityTemplate::class, 'crop_activity_template_id');
    }

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function livestockUnit()
    {
        return $this->belongsTo(LivestockUnit::class);
    }

    public function workers()
    {
        return $this->hasMany(DiaryEntryWorker::class);
    }

    public function inputs()
    {
        return $this->hasMany(DiaryEntryInput::class);
    }

    public function voiceNotes()
    {
        return $this->hasMany(DiaryVoiceNote::class);
    }

    public function photos()
    {
        return $this->hasMany(DiaryEntryPhoto::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function plots()
    {
        return CropPlot::whereIn('id', $this->plot_ids ?: [])->orderBy('block_no')->orderBy('strip_order')->get();
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->activity_type] ?? ucfirst($this->activity_type);
    }

    /** Where the work happened, in words. */
    public function whereLabel(): string
    {
        $parts = [];
        if ($this->season) {
            $plots = $this->plots();
            $parts[] = $this->season->name . ($plots->isNotEmpty() ? ' · ' . $plots->pluck('label')->implode(', ') : '');
        }
        foreach ([$this->flock?->name, $this->livestockUnit?->name, $this->land?->name] as $p) {
            if ($p) {
                $parts[] = $p;
            }
        }

        return $parts ? implode(' · ', $parts) : 'Farm-wide';
    }

    public function totalHours(): float
    {
        return (float) $this->workers->sum('hours');
    }
}
