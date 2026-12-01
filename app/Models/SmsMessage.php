<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class SmsMessage extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'direction', 'phone', 'body', 'user_id', 'status', 'result', 'provider_id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
