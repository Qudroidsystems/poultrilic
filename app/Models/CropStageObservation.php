<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A growth stage confirmed in the field: the actual timeline, kept for future suggestions and predictions. */
class CropStageObservation extends Model
{
    protected $fillable = ['crop_season_id', 'crop_plot_id', 'crop_stage_id', 'observed_on', 'notes', 'photo_path', 'user_id'];

    protected $casts = ['observed_on' => 'date'];

    public function stage()
    {
        return $this->belongsTo(CropStage::class, 'crop_stage_id');
    }

    public function plot()
    {
        return $this->belongsTo(CropPlot::class, 'crop_plot_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
