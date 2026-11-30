<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class StoreMovement extends Model
{
    use BelongsToFarm;

    public const TYPES = ['received' => 'Received', 'issued' => 'Issued', 'adjusted' => 'Stock count', 'written_off' => 'Written off', 'revalued' => 'Price change'];

    protected $fillable = ['farm_id', 'store_item_id', 'store_batch_id', 'type', 'quantity', 'unit_cost', 'moved_on', 'enterprise', 'flock_id', 'crop_season_id',
        'land_unit_id', 'area_m2', 'expense_id', 'goods_receipt_line_id', 'issued_to', 'reference', 'reason', 'created_by'];

    protected $casts = ['moved_on' => 'date', 'quantity' => 'float', 'unit_cost' => 'float', 'area_m2' => 'float'];

    public function item()
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    public function batch()
    {
        return $this->belongsTo(StoreBatch::class, 'store_batch_id');
    }

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }

    public function land()
    {
        return $this->belongsTo(LandUnit::class, 'land_unit_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function usedFor(): string
    {
        return collect([$this->flock?->name, $this->season?->name, $this->land?->name, $this->enterprise ? (Expense::ENTERPRISES[$this->enterprise] ?? $this->enterprise) : null])
            ->filter()->first() ?? '';
    }
}
