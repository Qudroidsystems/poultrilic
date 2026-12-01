<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    public const CATEGORIES = [
        'feed'        => 'Feed',
        'drugs'       => 'Drugs & vaccines',
        'labor'       => 'Labor',
        'utilities'   => 'Utilities',
        'transport'   => 'Transport',
        'maintenance' => 'Maintenance & repairs',
        'birds'       => 'Birds (purchase)',
        'packaging'   => 'Packaging (crates, trays)',
        // crops (the tomato tracker's categories)
        'seeds'       => 'Seeds',
        'nursery'     => 'Nursery',
        'fertiliser'  => 'Fertiliser',
        'fungicide'   => 'Fungicide',
        'insecticide' => 'Insecticide',
        'irrigation'  => 'Irrigation',
        'staking'     => 'Staking',
        'harvesting'  => 'Harvesting',
        'equipment'   => 'Equipment',
        'land'        => 'Land preparation / rent',
        'other'       => 'Other',
        'herbicide'   => 'Herbicide',
        'fuel'        => 'Fuel & power',
        'depreciation' => 'Depreciation',
        'insurance'   => 'Insurance',
    ];

    public const ENTERPRISES = ['poultry' => 'Poultry', 'crops' => 'Crops', 'livestock' => 'Livestock', 'general' => 'General farm'];

    protected $fillable = ['enterprise', 'flock_id', 'crop_season_id', 'crop_variety_id', 'supplier_bill_id', 'paid_from_account_id', 'expense_date', 'category', 'description', 'vendor',
        'quantity', 'unit', 'unit_cost', 'amount', 'created_by'];

    protected $casts = [
        'expense_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }

    public function variety()
    {
        return $this->belongsTo(CropVariety::class, 'crop_variety_id');
    }

    /** Poultry costs only: crop and other enterprises' costs stay out of poultry figures. */
    public function scopePoultry($query)
    {
        return $query->where(fn ($q) => $q->where('enterprise', 'poultry')->orWhereNull('enterprise'));
    }

    /** The record this cost was created from, if it is not a plain expense (it must be changed there). */
    public function linkedTo(): ?string
    {
        if (StoreMovement::where('expense_id', $this->id)->exists()) {
            return 'the input store (an issue, count or write-off)';
        }
        if ($this->supplier_bill_id) {
            return 'supplier bill ' . (SupplierBill::find($this->supplier_bill_id)?->bill_number ?? '');
        }
        if (FeedPurchase::where('expense_id', $this->id)->exists()) {
            return 'the feed register';
        }

        return null;
    }

    public function paidFrom()
    {
        return $this->belongsTo(LedgerAccount::class, 'paid_from_account_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    public function scopeBetweenDates($query, $start, $end)
    {
        return $query->whereBetween('expense_date', [
            $start instanceof \DateTimeInterface ? $start->format('Y-m-d') : $start,
            $end instanceof \DateTimeInterface ? $end->format('Y-m-d') : $end,
        ]);
    }

    /**
     * Expenses charged to one flock, plus farm-wide expenses (flock_id null) when $includeShared is true.
     */
    public function scopeForFlock($query, $flockId, bool $includeShared = false)
    {
        return $query->where(function ($q) use ($flockId, $includeShared) {
            $q->where('flock_id', $flockId);
            if ($includeShared) {
                $q->orWhereNull('flock_id');
            }
        });
    }
}
