<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CropStage extends Model
{
    protected $fillable = ['crop_id', 'name', 'start_week', 'end_week', 'signs', 'watch_for', 'sort'];

    protected $casts = ['start_week' => 'integer', 'end_week' => 'integer'];

    public function crop()
    {
        return $this->belongsTo(Crop::class);
    }

    public function weeksLabel(): string
    {
        $w = fn ($n) => $n <= 0 ? 'nursery' : "week $n";

        return $this->start_week === $this->end_week ? ucfirst($w($this->start_week)) : 'Weeks ' . max(0, $this->start_week) . '–' . $this->end_week;
    }
}
