<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiaryEntryWorker extends Model
{
    protected $fillable = ['diary_entry_id', 'user_id', 'worker_id', 'name', 'hours', 'units'];

    protected $casts = ['hours' => 'float', 'units' => 'float'];

    public function entry()
    {
        return $this->belongsTo(DiaryEntry::class, 'diary_entry_id');
    }

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }

    public function ticket()
    {
        return $this->hasOne(WorkTicket::class);
    }
}
