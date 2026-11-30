<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Audit trail: who changed or deleted a diary entry, what the old and new values were, and why. */
class DiaryChange extends Model
{
    protected $fillable = ['diary_entry_id', 'entry_date', 'user_id', 'action', 'changes', 'reason'];

    protected $casts = ['changes' => 'array', 'entry_date' => 'date'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
