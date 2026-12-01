<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppString extends Model
{
    protected $fillable = ['key', 'en', 'yo', 'pcm', 'yo_checked_by', 'pcm_checked_by'];
}
