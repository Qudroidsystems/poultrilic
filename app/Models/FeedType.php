<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class FeedType extends Model
{
    use BelongsToFarm;

    public const STAGES = ['chick' => 'Chick', 'grower' => 'Grower', 'layer' => 'Layer', 'broiler_starter' => 'Broiler starter', 'broiler_finisher' => 'Broiler finisher', 'other' => 'Other'];

    protected $fillable = ['farm_id', 'name', 'stage', 'target_cp_min', 'target_cp_max', 'target_me_min', 'target_me_max', 'target_ca_min', 'target_ca_max',
        'target_avp_min', 'target_g_bird_day', 'store_item_id', 'active', 'notes'];

    protected $casts = ['active' => 'boolean', 'target_cp_min' => 'float', 'target_cp_max' => 'float', 'target_me_min' => 'integer', 'target_me_max' => 'integer',
        'target_ca_min' => 'float', 'target_ca_max' => 'float', 'target_avp_min' => 'float', 'target_g_bird_day' => 'float'];

    public function storeItem()
    {
        return $this->belongsTo(StoreItem::class);
    }

    public function formulas()
    {
        return $this->hasMany(FeedFormula::class);
    }
}
