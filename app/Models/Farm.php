<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Farm extends Model
{
    protected $fillable = ['name', 'location', 'latitude', 'longitude'];

    /** The farm the current request works on. One farm for now; multi-farm later picks it from the user. */
    public static function currentId(): int
    {
        return 1;
    }
}
