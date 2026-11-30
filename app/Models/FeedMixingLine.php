<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeedMixingLine extends Model
{
    protected $fillable = ['feed_mixing_id', 'feed_ingredient_id', 'kg', 'cost', 'expense_id'];

    protected $casts = ['kg' => 'float', 'cost' => 'float'];

    public function ingredient()
    {
        return $this->belongsTo(FeedIngredient::class, 'feed_ingredient_id');
    }
}
