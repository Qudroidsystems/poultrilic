<?php

namespace App\Models\Concerns;

use App\Models\Farm;

/** Every new record belongs to a farm (Prime Farm = 1 until more farms are added). */
trait BelongsToFarm
{
    protected static function bootBelongsToFarm(): void
    {
        static::creating(function ($model) {
            $model->farm_id = $model->farm_id ?: Farm::currentId();
        });
    }

    public function farm()
    {
        return $this->belongsTo(Farm::class);
    }
}
