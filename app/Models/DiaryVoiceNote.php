<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiaryVoiceNote extends Model
{
    protected $fillable = ['diary_entry_id', 'path', 'seconds', 'transcript', 'language', 'transcript_checked', 'checked_by'];

    protected $casts = ['transcript_checked' => 'boolean', 'seconds' => 'integer'];

    public function entry()
    {
        return $this->belongsTo(DiaryEntry::class, 'diary_entry_id');
    }
}
