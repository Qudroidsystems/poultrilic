<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use BelongsToFarm;

    public const STATUSES = [
        'draft' => ['Draft', 'secondary'],
        'ordered' => ['Ordered', 'info'],
        'part_received' => ['Part received', 'warning'],
        'received' => ['Received', 'success'],
        'closed' => ['Closed', 'dark'],
        'cancelled' => ['Cancelled', 'danger'],
    ];

    /** Still waiting for goods. */
    public const OPEN = ['ordered', 'part_received'];

    protected $fillable = ['farm_id', 'po_number', 'supplier_id', 'status', 'ordered_on', 'expected_on', 'deliver_to', 'subtotal', 'delivery_cost', 'total',
        'notes', 'approved_by', 'approved_at', 'cancelled_at', 'cancel_reason', 'created_by'];

    protected $casts = ['ordered_on' => 'date', 'expected_on' => 'date', 'approved_at' => 'datetime', 'cancelled_at' => 'datetime',
        'subtotal' => 'float', 'delivery_cost' => 'float', 'total' => 'float'];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines()
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('id');
    }

    public function receipts()
    {
        return $this->hasMany(GoodsReceipt::class)->orderBy('received_on')->orderBy('id');
    }

    public function bills()
    {
        return $this->hasMany(SupplierBill::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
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

    public function isLate($today = null): bool
    {
        return in_array($this->status, self::OPEN, true) && $this->expected_on && $this->expected_on->toDateString() < ($today ?? today()->toDateString());
    }

    public function recalculate(): void
    {
        $sub = 0;
        foreach ($this->lines()->get() as $l) {
            $l->update(['line_total' => round($l->quantity * $l->unit_price, 2)]);
            $sub += $l->line_total;
        }
        $this->update(['subtotal' => round($sub, 2), 'total' => round($sub + $this->delivery_cost, 2)]);
    }
}
