<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreBatch extends Model
{
    protected $fillable = ['store_item_id', 'supplier_id', 'goods_receipt_line_id', 'received_on', 'batch_no', 'expires_on', 'quantity', 'remaining', 'unit_cost'];

    protected $casts = ['received_on' => 'date', 'expires_on' => 'date', 'quantity' => 'float', 'remaining' => 'float', 'unit_cost' => 'float'];

    public function item()
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function isExpired($on = null): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(\Carbon\Carbon::parse($on ?? today())->startOfDay());
    }

    public function label(): string
    {
        return ($this->batch_no ?: 'received ' . $this->received_on->format('j M')) . ($this->expires_on ? ' · exp ' . $this->expires_on->format('j M Y') : '');
    }
}
