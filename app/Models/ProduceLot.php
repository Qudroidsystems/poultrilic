<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

/** A numbered lot of produce, followed from harvest to sale, use or loss. */
class ProduceLot extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'lot_code', 'qr_token', 'produce_product_id', 'grade', 'produced_on', 'best_before', 'crop_season_id', 'crop_plot_id',
        'crop_harvest_id', 'flock_id', 'livestock_unit_id', 'storage_unit_id', 'quantity', 'on_hand', 'recalled', 'notes', 'created_by'];

    protected $casts = ['produced_on' => 'date', 'best_before' => 'date', 'quantity' => 'float', 'on_hand' => 'float', 'recalled' => 'boolean'];

    public function product()
    {
        return $this->belongsTo(ProduceProduct::class, 'produce_product_id');
    }

    public function movements()
    {
        return $this->hasMany(ProduceMovement::class)->orderBy('moved_on')->orderBy('id');
    }

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }

    public function plot()
    {
        return $this->belongsTo(CropPlot::class, 'crop_plot_id');
    }

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function storage()
    {
        return $this->belongsTo(LandUnit::class, 'storage_unit_id');
    }

    public function sourceLabel(): string
    {
        return $this->plot ? ($this->season?->name . ' · ' . $this->plot->label . ($this->plot->variety ? ' (' . $this->plot->variety->name . ')' : ''))
            : ($this->flock?->name ?? $this->season?->name ?? '—');
    }

    public function ageDays(): int
    {
        return (int) $this->produced_on->diffInDays(now());
    }

    public function traceUrl(): string
    {
        return route('trace.show', $this->qr_token);
    }
}
