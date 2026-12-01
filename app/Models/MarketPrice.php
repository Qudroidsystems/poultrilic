<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class MarketPrice extends Model
{
    use BelongsToFarm;

    public const SOURCES = ['visit' => 'Seen at the market', 'phone' => 'By phone', 'buyer' => 'Buyer\'s offer', 'supplier' => 'Supplier\'s quote', 'news' => 'News / report'];

    protected $fillable = ['farm_id', 'market_item_id', 'market_id', 'seen_on', 'price', 'price_high', 'source', 'notes', 'recorded_by'];

    protected $casts = ['seen_on' => 'date', 'price' => 'float', 'price_high' => 'float'];

    public function item()
    {
        return $this->belongsTo(MarketItem::class, 'market_item_id');
    }

    public function market()
    {
        return $this->belongsTo(Market::class);
    }
}
