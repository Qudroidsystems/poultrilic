<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrderLine extends Model
{
    protected $fillable = ['purchase_order_id', 'store_item_id', 'description', 'quantity', 'unit', 'unit_price', 'line_total', 'received_quantity',
        'billed_quantity', 'category', 'enterprise'];

    protected $casts = ['quantity' => 'float', 'unit_price' => 'float', 'line_total' => 'float', 'received_quantity' => 'float', 'billed_quantity' => 'float'];

    public function order()
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function item()
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    public function outstanding(): float
    {
        return round(max($this->quantity - $this->received_quantity, 0), 3);
    }

    /** Goods kept in the store (or feed register), as against a service or a one-off purchase. */
    public function isStock(): bool
    {
        return $this->store_item_id !== null;
    }
}
