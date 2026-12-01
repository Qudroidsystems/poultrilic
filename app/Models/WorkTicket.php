<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class WorkTicket extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'worker_id', 'diary_entry_worker_id', 'diary_entry_id', 'worked_on', 'task_rate_id', 'description', 'quantity', 'unit', 'rate', 'amount',
        'enterprise', 'crop_season_id', 'flock_id', 'area_m2', 'status', 'approved_by', 'approved_at', 'pay_run_id', 'notes'];

    protected $casts = ['worked_on' => 'date', 'approved_at' => 'datetime', 'quantity' => 'float', 'rate' => 'float', 'amount' => 'float', 'area_m2' => 'float'];

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }

    public function entry()
    {
        return $this->belongsTo(DiaryEntry::class, 'diary_entry_id');
    }

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }
}
