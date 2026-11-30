<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class FeedMixing extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'number', 'feed_formula_id', 'feed_type_id', 'mixed_on', 'batch_kg', 'bags', 'cost_total', 'cost_per_bag', 'operator_name',
        'diary_entry_id', 'notes', 'created_by'];

    protected $casts = ['mixed_on' => 'date', 'batch_kg' => 'float', 'bags' => 'float', 'cost_total' => 'float', 'cost_per_bag' => 'float'];

    public function formula()
    {
        return $this->belongsTo(FeedFormula::class, 'feed_formula_id');
    }

    public function feedType()
    {
        return $this->belongsTo(FeedType::class);
    }

    public function lines()
    {
        return $this->hasMany(FeedMixingLine::class);
    }
}
