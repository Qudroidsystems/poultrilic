<?php

namespace App\Models;

use App\Support\Area;
use Illuminate\Database\Eloquent\Model;

class CropPlot extends Model
{
    protected $fillable = ['crop_season_id', 'crop_variety_id', 'land_unit_id', 'block_no', 'strip_order', 'label', 'planted_stands',
        'established_stands', 'area_value', 'area_unit', 'area_m2', 'notes'];

    protected $casts = ['planted_stands' => 'integer', 'established_stands' => 'integer', 'area_value' => 'float', 'area_m2' => 'float'];

    protected static function booted()
    {
        static::saving(fn (CropPlot $p) => $p->area_m2 = Area::toM2((float) $p->area_value, $p->area_unit));
    }

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }

    public function variety()
    {
        return $this->belongsTo(CropVariety::class, 'crop_variety_id');
    }
}
