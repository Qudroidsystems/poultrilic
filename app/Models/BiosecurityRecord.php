<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class BiosecurityRecord extends Model
{
    use BelongsToFarm;

    public const KINDS = [
        'station_change' => 'Footbath / station refreshed', 'cleaning' => 'Cleaning & disinfection', 'pest_control' => 'Rodent & pest control',
        'disposal' => 'Dead bird disposal', 'perimeter' => 'Fence & perimeter check', 'incident' => 'Breach / incident',
    ];

    public const CLEANING_TYPES = ['routine' => 'Routine', 'terminal' => 'Full clean-out (house empty)', 'after_disease' => 'After disease'];

    public const METHODS = [
        'pest_control' => ['bait' => 'Bait laid / topped up', 'trap' => 'Traps set / checked', 'proofing' => 'Holes blocked / proofing', 'spray' => 'Insect spray', 'sighting' => 'Sighting only'],
        'disposal' => ['burial_pit' => 'Disposal pit / burial', 'incinerator' => 'Incinerator / burning', 'compost' => 'Composting', 'vet_collected' => 'Collected for post-mortem / vet'],
    ];

    /** Kind → diary activity. */
    public const DIARY_TYPES = ['station_change' => 'cleaning', 'cleaning' => 'cleaning', 'pest_control' => 'other', 'disposal' => 'mortality', 'perimeter' => 'security'];

    protected $fillable = ['farm_id', 'done_on', 'kind', 'biosecurity_station_id', 'land_unit_id', 'area_value', 'area_unit', 'area_m2', 'flock_id', 'cleaning_type',
        'store_item_id', 'product', 'quantity', 'unit', 'count', 'method', 'outcome', 'details', 'action_taken', 'resolved_on', 'resolved_note',
        'operator_name', 'expense_id', 'diary_entry_id', 'recorded_by'];

    protected $casts = ['done_on' => 'date', 'resolved_on' => 'date', 'area_value' => 'float', 'area_m2' => 'float', 'quantity' => 'float', 'count' => 'integer'];

    public function station()
    {
        return $this->belongsTo(BiosecurityStation::class, 'biosecurity_station_id');
    }

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function item()
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function methodLabel(): ?string
    {
        return $this->method ? (self::METHODS[$this->kind][$this->method] ?? $this->method) : null;
    }

    public function isOpen(): bool
    {
        return $this->outcome === 'problem' && ! $this->resolved_on;
    }
}
