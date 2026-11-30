<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeedFormulaLine extends Model
{
    protected $fillable = ['feed_formula_id', 'feed_ingredient_id', 'kg_per_tonne'];

    protected $casts = ['kg_per_tonne' => 'float'];

    public function ingredient()
    {
        return $this->belongsTo(FeedIngredient::class, 'feed_ingredient_id');
    }
}
