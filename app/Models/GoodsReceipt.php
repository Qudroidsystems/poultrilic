<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

/** Goods received note: what actually arrived, what was turned back, and why. */
class GoodsReceipt extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'grn_number', 'supplier_id', 'purchase_order_id', 'received_on', 'delivery_ref', 'vehicle', 'notes', 'created_by'];

    protected $casts = ['received_on' => 'date'];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function order()
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function lines()
    {
        return $this->hasMany(GoodsReceiptLine::class)->orderBy('id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function value(): float
    {
        return round($this->lines->sum(fn ($l) => $l->quantity * $l->unit_cost), 2);
    }
}
