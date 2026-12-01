<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertState extends Model
{
    protected $fillable = ['user_id', 'alert_key', 'state', 'until'];

    protected $casts = ['until' => 'datetime'];
}
