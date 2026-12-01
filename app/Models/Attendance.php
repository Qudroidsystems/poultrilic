<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    use BelongsToFarm;

    public const STATUSES = ['present' => 'Present', 'half' => 'Half day', 'absent' => 'Absent', 'leave' => 'On leave', 'sick' => 'Sick', 'off' => 'Day off'];

    /** Days counted for pay. */
    public const PAID = ['present' => 1.0, 'half' => 0.5];

    protected $fillable = ['farm_id', 'worker_id', 'day', 'status', 'clock_in', 'clock_out', 'method', 'notes', 'recorded_by'];

    protected $casts = ['day' => 'date'];

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }
}
