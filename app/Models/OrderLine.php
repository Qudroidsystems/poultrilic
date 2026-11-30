<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderLine extends Model
{
    protected $fillable = ['order_id', 'produce_product_id', 'grade', 'quantity', 'unit_price', 'packed_quantity', 'accepted_quantity', 'line_total', 'notes'];

    protected $casts = ['quantity' => 'float', 'unit_price' => 'float', 'packed_quantity' => 'float', 'accepted_quantity' => 'float', 'line_total' => 'float'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(ProduceProduct::class, 'produce_product_id');
    }

    public function allocations()
    {
        return $this->hasMany(OrderAllocation::class)->orderBy('id');
    }

    public function reserved(): float
    {
        return round(($this->relationLoaded('allocations') ? $this->allocations : $this->allocations()->get())->sum('quantity'), 3);
    }

    public function label(): string
    {
        return $this->product->name . ($this->grade ? ' · grade ' . $this->grade : '');
    }
}
