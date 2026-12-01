<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EquipmentLog extends Model
{
    public const KINDS = ['service' => 'Service', 'repair' => 'Repair', 'breakdown' => 'Breakdown', 'inspection' => 'Inspection / check', 'fuel' => 'Fuel added', 'meter' => 'Meter reading / running time'];

    protected $fillable = ['equipment_id', 'logged_on', 'kind', 'equipment_schedule_id', 'meter_reading', 'run_hours', 'fuel_litres', 'from_fuel_stock', 'description', 'parts', 'store_item_id',
        'store_quantity', 'cost', 'done_by', 'downtime_hours', 'fixed', 'fixed_on', 'expense_id', 'store_expense_id', 'diary_entry_id', 'recorded_by'];

    protected $casts = ['logged_on' => 'date', 'fixed_on' => 'date', 'meter_reading' => 'float', 'run_hours' => 'float', 'fuel_litres' => 'float', 'from_fuel_stock' => 'boolean', 'store_quantity' => 'float',
        'cost' => 'float', 'downtime_hours' => 'float', 'fixed' => 'boolean'];

    public function equipment()
    {
        return $this->belongsTo(Equipment::class);
    }

    public function schedule()
    {
        return $this->belongsTo(EquipmentSchedule::class, 'equipment_schedule_id');
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function storeItem()
    {
        return $this->belongsTo(StoreItem::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
