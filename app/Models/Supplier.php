<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use BelongsToFarm;

    public const KINDS = [
        'feed_mill' => 'Feed mill / feed dealer',
        'agro_dealer' => 'Agro-dealer (seeds, fertiliser, chemicals)',
        'vet' => 'Vet pharmacy / hatchery',
        'packaging' => 'Packaging (crates, trays, bags)',
        'equipment' => 'Equipment and spare parts',
        'fuel' => 'Fuel and energy',
        'services' => 'Services and transport',
        'other' => 'Other',
    ];

    protected $fillable = ['farm_id', 'name', 'kind', 'contact_person', 'phone', 'email', 'address', 'bank_name', 'account_name', 'account_number',
        'payment_terms_days', 'notes', 'active'];

    protected $casts = ['active' => 'boolean', 'payment_terms_days' => 'integer'];

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function bills()
    {
        return $this->hasMany(SupplierBill::class);
    }

    public function payments()
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst((string) $this->kind);
    }

    public function shortKind(): string
    {
        return trim(strtok($this->kindLabel(), '(/'));
    }

    public function termsLabel(): string
    {
        return $this->payment_terms_days > 0 ? $this->payment_terms_days . ' days to pay' : 'Pay on delivery';
    }

    /** What the farm owes this supplier: posted bills less every payment (advances included). */
    public function balance(): float
    {
        return round((float) $this->bills()->where('status', 'posted')->sum('total') - (float) $this->payments()->sum('amount'), 2);
    }
}
