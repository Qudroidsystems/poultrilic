<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Equipment extends Model
{
    use BelongsToFarm;

    protected $table = 'equipment';

    public const CATEGORIES = ['generator' => 'Generator', 'pump' => 'Water pump / borehole', 'solar' => 'Solar / inverter / batteries', 'vehicle' => 'Vehicle / motorcycle',
        'tractor' => 'Tractor / implement', 'sprayer' => 'Sprayer', 'incubator' => 'Incubator / brooder', 'feed_mill' => 'Feed mill / mixer', 'cold_room' => 'Cold room / freezer',
        'irrigation' => 'Irrigation (drip, tanks)', 'house_equipment' => 'Poultry house equipment (drinkers, feeders, fans)', 'tool' => 'Tools', 'office' => 'Office / IT', 'other' => 'Other'];

    public const STATUSES = ['in_use' => 'In use', 'idle' => 'Not in use', 'broken' => 'Broken down', 'under_repair' => 'Under repair',
        'sold' => 'Sold', 'written_off' => 'Written off', 'stolen' => 'Stolen / lost'];

    public const GONE = ['sold', 'written_off', 'stolen'];

    protected $fillable = ['farm_id', 'code', 'name', 'category', 'enterprise', 'make', 'model', 'serial_no', 'land_unit_id', 'responsible', 'bought_on', 'cost', 'supplier_id',
        'capitalised', 'funding', 'paid_from_account_id', 'useful_life_years', 'salvage_value', 'depreciate_from', 'meter', 'meter_reading', 'fuel_capacity_l', 'fuel_type',
        'warranty_until', 'status', 'disposed_on', 'disposal_value', 'notes'];

    protected $casts = ['bought_on' => 'date', 'depreciate_from' => 'date', 'warranty_until' => 'date', 'disposed_on' => 'date', 'cost' => 'float', 'salvage_value' => 'float',
        'useful_life_years' => 'float', 'meter_reading' => 'float', 'fuel_capacity_l' => 'float', 'disposal_value' => 'float', 'capitalised' => 'boolean'];

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function schedules()
    {
        return $this->hasMany(EquipmentSchedule::class)->orderBy('task');
    }

    public function logs()
    {
        return $this->hasMany(EquipmentLog::class)->orderByDesc('logged_on')->orderByDesc('id');
    }

    public function depreciations()
    {
        return $this->hasMany(EquipmentDepreciation::class)->orderBy('month_end');
    }

    public function isGone(): bool
    {
        return in_array($this->status, self::GONE, true);
    }

    public function depreciable(): bool
    {
        return $this->capitalised && $this->useful_life_years > 0 && $this->cost > $this->salvage_value;
    }

    public function monthlyDepreciation(): float
    {
        return $this->depreciable() ? round(($this->cost - $this->salvage_value) / ($this->useful_life_years * 12), 2) : 0.0;
    }

    public function startMonth(): ?Carbon
    {
        $from = $this->depreciate_from ?? $this->bought_on;

        return $from ? $from->copy()->startOfMonth() : null;
    }

    public function accumulated(?string $upTo = null): float
    {
        return round((float) $this->depreciations()->when($upTo, fn ($q) => $q->whereDate('month_end', '<=', $upTo))->sum('amount'), 2);
    }

    public function bookValue(): float
    {
        return $this->capitalised ? round($this->cost - $this->accumulated(), 2) : 0.0;
    }

    public function label(): string
    {
        return trim(($this->code ? $this->code . ' · ' : '') . $this->name);
    }
}
