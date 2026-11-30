<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiaryEntryPhoto extends Model
{
    protected $fillable = ['diary_entry_id', 'path'];
}
