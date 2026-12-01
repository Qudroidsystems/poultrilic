<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class WorkerAdvance extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'worker_id', 'given_on', 'amount', 'deducted', 'method', 'reference', 'expense_id', 'notes', 'recorded_by'];

    protected $casts = ['given_on' => 'date', 'amount' => 'float', 'deducted' => 'float'];

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }
}
