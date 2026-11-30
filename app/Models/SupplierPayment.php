<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class SupplierPayment extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'supplier_id', 'supplier_bill_id', 'paid_on', 'amount', 'method', 'reference', 'notes', 'created_by'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'float'];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function bill()
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }

    public function getVoucherNumberAttribute(): string
    {
        return 'PV-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function getMethodLabelAttribute(): string
    {
        return SalePayment::METHODS[$this->method] ?? ucfirst($this->method);
    }
}
