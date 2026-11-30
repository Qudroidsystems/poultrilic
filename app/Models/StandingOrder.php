<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

/** An order a customer takes again and again (e.g. 20 crates of eggs every Monday). */
class StandingOrder extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'customer_id', 'every_days', 'next_on', 'lead_days', 'delivery_method', 'delivery_address', 'lines', 'active', 'ends_on', 'notes', 'created_by'];

    protected $casts = ['next_on' => 'date', 'ends_on' => 'date', 'lines' => 'array', 'active' => 'boolean', 'every_days' => 'integer', 'lead_days' => 'integer'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function frequencyLabel(): string
    {
        return match ($this->every_days) {
            1 => 'Every day', 7 => 'Every week', 14 => 'Every 2 weeks', 28 => 'Every 4 weeks',
            default => 'Every ' . $this->every_days . ' days',
        };
    }

    /** True when the next order should be created now (within the lead time of the next delivery date). */
    public function isDue($today = null): bool
    {
        $today = \Carbon\Carbon::parse($today ?? today());

        return $this->active && (! $this->ends_on || $this->next_on->lte($this->ends_on)) && $this->next_on->copy()->subDays($this->lead_days)->lte($today);
    }
}
