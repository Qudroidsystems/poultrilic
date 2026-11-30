<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierBillLine extends Model
{
    protected $fillable = ['supplier_bill_id', 'purchase_order_line_id', 'store_item_id', 'description', 'quantity', 'unit', 'unit_price', 'amount', 'category',
        'enterprise', 'flock_id', 'crop_season_id', 'expense_id'];

    protected $casts = ['quantity' => 'float', 'unit_price' => 'float', 'amount' => 'float'];

    public function bill()
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }

    public function poLine()
    {
        return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id');
    }

    public function item()
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }
}
