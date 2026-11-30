<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class FeedIngredient extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'name', 'store_item_id', 'cp_pct', 'me_kcal', 'ca_pct', 'avp_pct', 'lys_pct', 'met_pct', 'max_pct', 'price_per_kg', 'notes'];

    protected $casts = ['cp_pct' => 'float', 'me_kcal' => 'integer', 'ca_pct' => 'float', 'avp_pct' => 'float', 'lys_pct' => 'float', 'met_pct' => 'float',
        'max_pct' => 'float', 'price_per_kg' => 'float'];

    public function storeItem()
    {
        return $this->belongsTo(StoreItem::class);
    }

    /** Price per kg: the store's last price for the item (if counted in kg), else the price typed here. */
    public function pricePerKg(): ?float
    {
        if ($this->storeItem && strtolower($this->storeItem->unit) === 'kg' && ($c = $this->storeItem->lastCost())) {
            return $c;
        }

        return $this->price_per_kg;
    }
}
