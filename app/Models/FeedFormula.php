<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class FeedFormula extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'name', 'feed_type_id', 'active', 'notes'];

    protected $casts = ['active' => 'boolean'];

    public function feedType()
    {
        return $this->belongsTo(FeedType::class);
    }

    public function lines()
    {
        return $this->hasMany(FeedFormulaLine::class)->orderByDesc('kg_per_tonne');
    }
}
