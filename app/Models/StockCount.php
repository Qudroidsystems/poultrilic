<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class StockCount extends Model
{
    use BelongsToFarm;

    public const ITEMS = ['eggs' => 'Eggs in the egg store', 'birds' => 'Birds in a flock', 'feed' => 'Feed bags', 'produce' => 'Produce lot', 'store' => 'Store item'];

    protected $fillable = ['farm_id', 'counted_on', 'item_type', 'flock_id', 'produce_lot_id', 'store_item_id', 'item_name', 'expected', 'counted', 'difference', 'unit',
        'unit_value', 'value_difference', 'counted_by', 'witness', 'explanation', 'stock_adjusted', 'loss_event_id', 'recorded_by'];

    protected $casts = ['counted_on' => 'date', 'expected' => 'float', 'counted' => 'float', 'difference' => 'float', 'unit_value' => 'float',
        'value_difference' => 'float', 'stock_adjusted' => 'boolean'];

    public function loss()
    {
        return $this->belongsTo(LossEvent::class, 'loss_event_id');
    }

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }
}
