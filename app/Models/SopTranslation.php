<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SopTranslation extends Model
{
    protected $fillable = ['sop_version_id', 'language', 'body', 'translated_by', 'checked_by', 'checked_on'];

    protected $casts = ['checked_on' => 'date'];
}
