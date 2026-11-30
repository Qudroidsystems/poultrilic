<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProduceMovement extends Model
{
    /** Movement type => [label, sign]. */
    public const TYPES = [
        'harvested' => ['Harvested / produced', 1],
        'sold' => ['Sold', -1],
        'given' => ['Given out', -1],
        'used' => ['Used on the farm', -1],
        'spoiled' => ['Spoiled / rotten', -1],
        'stolen' => ['Stolen / missing', -1],
        'returned' => ['Returned by a buyer', 1],
        'adjusted' => ['Stock count adjustment', 0],
    ];

    protected $fillable = ['produce_lot_id', 'moved_on', 'type', 'quantity', 'customer_id', 'order_id', 'unit_price', 'amount', 'reference', 'reason', 'user_id'];

    protected $casts = ['moved_on' => 'date', 'quantity' => 'float', 'unit_price' => 'float', 'amount' => 'float'];

    public function lot()
    {
        return $this->belongsTo(ProduceLot::class, 'produce_lot_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type][0] ?? ucfirst($this->type);
    }
}
