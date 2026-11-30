<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Weekly plot count: living, flowering, assessed, disease- and pest-affected plants (the trial's weekly log). */
class CropPlotCount extends Model
{
    protected $fillable = ['crop_season_id', 'crop_plot_id', 'counted_on', 'week_no', 'living', 'flowering', 'assessed', 'diseased', 'pest_affected',
        'irrigation_minutes', 'fertigation', 'notes', 'user_id'];

    protected $casts = ['counted_on' => 'date', 'irrigation_minutes' => 'float'];

    public function plot()
    {
        return $this->belongsTo(CropPlot::class, 'crop_plot_id');
    }
}
