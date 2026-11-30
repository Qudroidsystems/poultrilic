<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    public const KINDS = [
        'wholesaler' => 'Wholesaler',
        'retailer' => 'Retailer',
        'institution' => 'Institution (hotel, school, caterer…)',
        'individual' => 'Individual / household',
    ];

    protected $fillable = ['name', 'kind', 'contact_person', 'phone', 'email', 'address', 'notes', 'credit_limit', 'payment_terms_days', 'active'];

    protected $casts = ['credit_limit' => 'float', 'payment_terms_days' => 'integer', 'active' => 'boolean'];

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function standingOrders()
    {
        return $this->hasMany(StandingOrder::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst((string) $this->kind);
    }

    public function shortKind(): string
    {
        return strtok($this->kindLabel(), ' ');
    }

    public function termsLabel(): string
    {
        return $this->payment_terms_days > 0 ? $this->payment_terms_days . ' days credit' : 'Pay on delivery';
    }
}
