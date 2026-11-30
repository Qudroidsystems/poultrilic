<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsReceiptLine extends Model
{
    protected $fillable = ['goods_receipt_id', 'purchase_order_line_id', 'store_item_id', 'description', 'quantity', 'rejected_quantity', 'reject_reason',
        'unit_cost', 'batch_no', 'expires_on'];

    protected $casts = ['quantity' => 'float', 'rejected_quantity' => 'float', 'unit_cost' => 'float', 'expires_on' => 'date'];

    public function receipt()
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    public function item()
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    public function poLine()
    {
        return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id');
    }

    public function batch()
    {
        return $this->hasOne(StoreBatch::class);
    }

    public function feedPurchase()
    {
        return $this->hasOne(FeedPurchase::class);
    }
}
