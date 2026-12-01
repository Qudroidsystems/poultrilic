<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class TrainingRecord extends Model
{
    use BelongsToFarm;

    public const METHODS = ['on_the_job' => 'On the job (shown and watched)', 'classroom' => 'Classroom / talk', 'assessment' => 'Assessed (practical test)'];

    protected $fillable = ['farm_id', 'worker_id', 'sop_id', 'sop_version_id', 'trained_on', 'trainer', 'method', 'passed', 'valid_until', 'notes', 'recorded_by'];

    protected $casts = ['trained_on' => 'date', 'valid_until' => 'date', 'passed' => 'boolean'];

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }

    public function sop()
    {
        return $this->belongsTo(Sop::class);
    }

    public function version()
    {
        return $this->belongsTo(SopVersion::class, 'sop_version_id');
    }
}
