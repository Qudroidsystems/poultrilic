<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

/** A customer's order for farm produce, from capture through delivery, invoice and payment. */
class Order extends Model
{
    use BelongsToFarm;

    /** Status => [label, badge colour]. */
    public const STATUSES = [
        'draft' => ['Draft / quote', 'secondary'],
        'confirmed' => ['Confirmed – stock reserved', 'info'],
        'packed' => ['Packed', 'primary'],
        'dispatched' => ['Dispatched', 'warning'],
        'delivered' => ['Delivered', 'success'],
        'cancelled' => ['Cancelled', 'danger'],
    ];

    /** Orders still to be filled (stock not yet gone out). */
    public const OPEN = ['draft', 'confirmed', 'packed'];

    /** Orders holding a stock reservation. */
    public const RESERVING = ['confirmed', 'packed'];

    /** Orders that have an invoice. */
    public const INVOICED = ['dispatched', 'delivered'];

    public const METHODS = ['delivery' => 'We deliver', 'pickup' => 'Customer picks up'];

    protected $fillable = ['farm_id', 'order_number', 'customer_id', 'customer_kind', 'status', 'ordered_on', 'wanted_on', 'delivery_method',
        'delivery_address', 'delivery_fee', 'discount', 'subtotal', 'total', 'customer_ref', 'standing_order_id', 'invoice_number', 'invoiced_on',
        'payment_due_on', 'confirmed_at', 'packed_at', 'dispatched_on', 'driver', 'vehicle', 'delivered_on', 'received_by', 'cancelled_at',
        'cancel_reason', 'credit_override_by', 'notes', 'created_by'];

    protected $casts = ['ordered_on' => 'date', 'wanted_on' => 'date', 'invoiced_on' => 'date', 'payment_due_on' => 'date', 'dispatched_on' => 'date',
        'delivered_on' => 'date', 'confirmed_at' => 'datetime', 'packed_at' => 'datetime', 'cancelled_at' => 'datetime',
        'delivery_fee' => 'float', 'discount' => 'float', 'subtotal' => 'float', 'total' => 'float'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines()
    {
        return $this->hasMany(OrderLine::class)->orderBy('id');
    }

    public function payments()
    {
        return $this->hasMany(OrderPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function standingOrder()
    {
        return $this->belongsTo(StandingOrder::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? ucfirst($this->status);
    }

    public function statusBadge(): string
    {
        return self::STATUSES[$this->status][1] ?? 'secondary';
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function isInvoiced(): bool
    {
        return $this->invoice_number !== null;
    }

    public function getPaidAttribute(): float
    {
        $sum = array_key_exists('payments_sum_amount', $this->attributes) ? $this->attributes['payments_sum_amount']
            : ($this->relationLoaded('payments') ? $this->payments->sum('amount') : $this->payments()->sum('amount'));

        return round((float) $sum, 2);
    }

    /** What the customer still owes on this invoice; negative when they have paid more than the final total. */
    public function getBalanceAttribute(): float
    {
        return $this->isInvoiced() ? round($this->total - $this->paid, 2) : 0.0;
    }

    public function paymentStatus(): string
    {
        if (! $this->isInvoiced()) {
            return 'not invoiced';
        }
        if ($this->balance <= 0.004) {
            return 'paid';
        }

        return $this->paid > 0 ? 'part paid' : 'unpaid';
    }

    public function isOverdue(): bool
    {
        return $this->isInvoiced() && $this->balance > 0.004 && $this->payment_due_on && $this->payment_due_on->lt(today());
    }

    /** Recalculate the line totals and the order total from the right quantity for the stage the order is at. */
    public function recalculate(): void
    {
        $this->loadMissing('lines');
        foreach ($this->lines as $line) {
            $qty = $line->accepted_quantity ?? (in_array($this->status, ['packed', 'dispatched', 'delivered'], true) && $line->packed_quantity !== null ? $line->packed_quantity : $line->quantity);
            $line->update(['line_total' => round($qty * $line->unit_price, 2)]);
        }
        $subtotal = round($this->lines->sum('line_total'), 2);
        $this->update(['subtotal' => $subtotal, 'total' => round(max($subtotal + $this->delivery_fee - $this->discount, 0), 2)]);
    }

    public static function nextNumber(int $year): string
    {
        $prefix = "ORD-$year-";
        $last = static::where('order_number', 'like', $prefix . '%')->max('order_number');

        return $prefix . str_pad((string) (($last ? (int) substr($last, strlen($prefix)) : 0) + 1), 4, '0', STR_PAD_LEFT);
    }
}
