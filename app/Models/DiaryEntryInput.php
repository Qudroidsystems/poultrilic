<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiaryEntryInput extends Model
{
    protected $fillable = ['diary_entry_id', 'item', 'quantity', 'unit', 'batch'];

    protected $casts = ['quantity' => 'float'];
}
