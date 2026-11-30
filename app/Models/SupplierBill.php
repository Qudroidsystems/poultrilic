<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class SupplierBill extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'bill_number', 'supplier_invoice_no', 'supplier_id', 'purchase_order_id', 'bill_date', 'due_on', 'subtotal', 'delivery_cost',
        'total', 'status', 'posted_at', 'posted_by', 'notes', 'created_by'];

    protected $casts = ['bill_date' => 'date', 'due_on' => 'date', 'posted_at' => 'datetime', 'subtotal' => 'float', 'delivery_cost' => 'float', 'total' => 'float'];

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
        return $this->hasMany(SupplierBillLine::class)->orderBy('id');
    }

    public function payments()
    {
        return $this->hasMany(SupplierPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function poster()
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function getPaidAttribute(): float
    {
        $sum = array_key_exists('payments_sum_amount', $this->attributes) ? $this->attributes['payments_sum_amount']
            : ($this->relationLoaded('payments') ? $this->payments->sum('amount') : $this->payments()->sum('amount'));

        return round((float) $sum, 2);
    }

    public function getBalanceAttribute(): float
    {
        return $this->status === 'posted' ? round($this->total - $this->paid, 2) : 0.0;
    }

    public function isOverdue($today = null): bool
    {
        return $this->status === 'posted' && $this->balance > 0.004 && $this->due_on && $this->due_on->toDateString() < ($today ?? today()->toDateString());
    }

    public function paymentStatus(): string
    {
        if ($this->status !== 'posted') {
            return $this->status;
        }

        return $this->balance <= 0.004 ? 'paid' : ($this->paid > 0 ? 'part paid' : 'unpaid');
    }

    public function recalculate(): void
    {
        $sub = round((float) $this->lines()->sum('amount'), 2);
        $this->update(['subtotal' => $sub, 'total' => round($sub + $this->delivery_cost, 2)]);
    }
}
