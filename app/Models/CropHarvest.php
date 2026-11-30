<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One pick of one plot, weighed by grade. */
class CropHarvest extends Model
{
    protected $fillable = ['crop_season_id', 'crop_plot_id', 'harvest_date', 'grade_kg', 'total_kg', 'marketable_kg', 'crates', 'crate_net_kg',
        'sample_fruits', 'sample_grams', 'diary_entry_id', 'notes', 'phi_reason', 'created_by'];

    protected $casts = ['harvest_date' => 'date', 'grade_kg' => 'array', 'total_kg' => 'float', 'marketable_kg' => 'float', 'crates' => 'float',
        'crate_net_kg' => 'float', 'sample_fruits' => 'integer', 'sample_grams' => 'float'];

    public function plot()
    {
        return $this->belongsTo(CropPlot::class, 'crop_plot_id');
    }

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }

    public function lots()
    {
        return $this->hasMany(ProduceLot::class);
    }
}
