<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class LossEvent extends Model
{
    use BelongsToFarm;

    public const KINDS = ['theft' => 'Theft', 'missing' => 'Missing (cause unknown)', 'predator' => 'Predator (snake, dog, hawk, rats)', 'damage' => 'Damage / breakage',
        'spoilage' => 'Spoilage / gone bad', 'fraud' => 'Fraud / cash shortage', 'other' => 'Other'];

    public const ITEMS = ['eggs' => 'Eggs', 'birds' => 'Birds', 'feed' => 'Feed', 'produce' => 'Produce (lot)', 'store' => 'Store item', 'equipment' => 'Equipment / tools',
        'cash' => 'Cash', 'other' => 'Other'];

    protected $fillable = ['farm_id', 'number', 'found_on', 'occurred_on', 'kind', 'item_type', 'item_name', 'flock_id', 'produce_lot_id', 'store_item_id', 'feed_type_id', 'equipment_id',
        'land_unit_id', 'quantity', 'unit', 'unit_value', 'value', 'recovered_quantity', 'recovered_value', 'description', 'suspected', 'reported_to_police',
        'police_reference', 'stock_adjusted', 'expense_id', 'status', 'action_taken', 'closed_on', 'found_by', 'recorded_by'];

    protected $casts = ['found_on' => 'date', 'occurred_on' => 'date', 'closed_on' => 'date', 'quantity' => 'float', 'unit_value' => 'float', 'value' => 'float',
        'recovered_quantity' => 'float', 'recovered_value' => 'float', 'reported_to_police' => 'boolean', 'stock_adjusted' => 'boolean'];

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function lot()
    {
        return $this->belongsTo(ProduceLot::class, 'produce_lot_id');
    }

    public function storeItem()
    {
        return $this->belongsTo(StoreItem::class);
    }

    public function feedType()
    {
        return $this->belongsTo(FeedType::class);
    }

    public function equipment()
    {
        return $this->belongsTo(Equipment::class);
    }

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function stockCount()
    {
        return $this->hasOne(StockCount::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function netValue(): float
    {
        return round($this->value - $this->recovered_value, 2);
    }

    public function label(): string
    {
        return $this->item_name ?: (self::ITEMS[$this->item_type] ?? $this->item_type);
    }
}
