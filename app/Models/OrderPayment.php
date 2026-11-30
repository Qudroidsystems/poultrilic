<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderPayment extends Model
{
    protected $fillable = ['order_id', 'paid_on', 'amount', 'method', 'reference', 'created_by'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'float'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function getReceiptNumberAttribute(): string
    {
        return 'ORC-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function getMethodLabelAttribute(): string
    {
        return SalePayment::METHODS[$this->method] ?? ucfirst($this->method);
    }
}
