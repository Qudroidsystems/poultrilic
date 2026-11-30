<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Stock from one lot set aside for (and later sent on) an order line. */
class OrderAllocation extends Model
{
    protected $fillable = ['order_line_id', 'produce_lot_id', 'quantity', 'returned'];

    protected $casts = ['quantity' => 'float', 'returned' => 'float'];

    public function line()
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
    }

    public function lot()
    {
        return $this->belongsTo(ProduceLot::class, 'produce_lot_id');
    }
}
