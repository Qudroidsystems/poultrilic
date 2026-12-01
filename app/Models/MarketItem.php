<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class MarketItem extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'name', 'side', 'unit', 'produce_product_id', 'store_item_id', 'our_units', 'active'];

    protected $casts = ['our_units' => 'float', 'active' => 'boolean'];

    public function product()
    {
        return $this->belongsTo(ProduceProduct::class, 'produce_product_id');
    }

    public function storeItem()
    {
        return $this->belongsTo(StoreItem::class);
    }

    public function prices()
    {
        return $this->hasMany(MarketPrice::class);
    }
}
