<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class WaterUse extends Model
{
    use BelongsToFarm;

    public const PURPOSES = [
        'poultry_drinking' => 'Birds drinking', 'livestock_drinking' => 'Livestock drinking', 'ponds' => 'Fish ponds',
        'irrigation' => 'Irrigation', 'fertigation' => 'Fertigation', 'spraying' => 'Spraying',
        'cleaning' => 'Cleaning & disinfection', 'egg_washing' => 'Egg washing', 'processing' => 'Processing',
        'domestic' => 'Household / staff', 'construction' => 'Construction', 'other' => 'Other',
    ];

    /** Purposes on land: the area watered must be recorded (farm rule: land size for every operation). */
    public const AREA_PURPOSES = ['irrigation', 'fertigation', 'spraying', 'ponds'];

    /** Diary activity → water purpose. */
    public const DIARY_PURPOSES = ['irrigation' => 'irrigation', 'fertigation' => 'fertigation', 'spraying' => 'spraying', 'cleaning' => 'cleaning',
        'nursery' => 'irrigation', 'transplanting' => 'irrigation', 'planting' => 'irrigation'];

    public const METHODS = ['meter' => 'Meter', 'pump_minutes' => 'Pump minutes', 'containers' => 'Containers counted', 'tank' => 'Tank level', 'estimate' => 'Estimate', 'diary' => 'From the diary'];

    protected $fillable = ['farm_id', 'used_on', 'purpose', 'litres', 'method', 'pump_minutes', 'water_source_id', 'flock_id', 'birds', 'crop_season_id',
        'land_unit_id', 'area_value', 'area_unit', 'area_m2', 'diary_entry_id', 'notes', 'recorded_by'];

    protected $casts = ['used_on' => 'date', 'litres' => 'float', 'pump_minutes' => 'float', 'area_value' => 'float', 'area_m2' => 'float', 'birds' => 'integer'];

    public function source()
    {
        return $this->belongsTo(WaterSource::class, 'water_source_id');
    }

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function diaryEntry()
    {
        return $this->belongsTo(DiaryEntry::class);
    }

    public function purposeLabel(): string
    {
        return self::PURPOSES[$this->purpose] ?? $this->purpose;
    }
}
