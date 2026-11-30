<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CropProfileChange extends Model
{
    protected $fillable = ['crop_id', 'user_id', 'summary', 'source'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
