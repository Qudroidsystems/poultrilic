<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

/** Something the farm buys and keeps in its input store: feed, seed, fertiliser, chemicals, drugs, packaging, fuel… */
class StoreItem extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'name', 'active_ingredient', 'meat_withdrawal_days', 'label_rate_per_ha', 'rei_hours', 'max_applications', 'category', 'unit', 'enterprise', 'is_feed', 'reorder_level', 'reorder_quantity', 'preferred_supplier_id',
        'withdrawal_days', 'active', 'notes'];

    protected $casts = ['is_feed' => 'boolean', 'active' => 'boolean', 'reorder_level' => 'float', 'reorder_quantity' => 'float', 'withdrawal_days' => 'integer', 'label_rate_per_ha' => 'float', 'rei_hours' => 'integer', 'max_applications' => 'integer', 'meat_withdrawal_days' => 'integer'];

    public const CHEMICALS = ['fungicide', 'insecticide', 'herbicide'];

    /** Crop-protection products: recorded in the spray register rather than issued plainly. */
    public function isChemical(): bool
    {
        return in_array($this->category, self::CHEMICALS, true);
    }

    public function batches()
    {
        return $this->hasMany(StoreBatch::class)->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('received_on')->orderBy('id');
    }

    public function movements()
    {
        return $this->hasMany(StoreMovement::class);
    }

    public function preferredSupplier()
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    public function categoryLabel(): string
    {
        return Expense::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    /** Quantity in store. Feed items are counted in the feed register instead. */
    public function onHand(): float
    {
        if ($this->is_feed) {
            return round((float) (app(\App\Services\FeedStockService::class)->snapshot()['on_hand'] ?? 0), 3);
        }

        return round((float) ($this->batches_sum_remaining ?? $this->batches()->sum('remaining')), 3);
    }

    public function value(): float
    {
        return $this->is_feed ? 0.0 : round((float) StoreBatch::where('store_item_id', $this->id)->where('remaining', '>', 0)->selectRaw('sum(remaining * unit_cost) as v')->value('v'), 2);
    }

    public function isLow(): bool
    {
        if ($this->is_feed) {
            $snap = app(\App\Services\FeedStockService::class)->snapshot();

            return $snap['tracking'] && $snap['needs_reorder'];
        }

        return $this->reorder_level !== null && $this->onHand() <= $this->reorder_level;
    }

    public function lastCost(): ?float
    {
        $line = GoodsReceiptLine::where('store_item_id', $this->id)->where('unit_cost', '>', 0)->latest('id')->first();

        return $line?->unit_cost;
    }
}
