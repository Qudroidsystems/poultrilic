<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

/** Price list: a product's price for a type of customer and/or grade. Blank kind or grade means "all". */
class ProducePrice extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'produce_product_id', 'customer_kind', 'grade', 'unit_price', 'effective_from'];

    protected $casts = ['unit_price' => 'float', 'effective_from' => 'date'];

    public function product()
    {
        return $this->belongsTo(ProduceProduct::class, 'produce_product_id');
    }

    /** The best price for a product: kind + grade, then kind, then grade, then any, then the product's default price. */
    public static function lookup(ProduceProduct $product, ?string $kind, ?string $grade, $on = null): ?float
    {
        $on = \Carbon\Carbon::parse($on ?? today())->toDateString();
        $rows = static::where('produce_product_id', $product->id)
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $on))
            ->get();
        $score = fn ($r) => ($r->customer_kind !== null ? 2 : 0) + ($r->grade !== null ? 1 : 0);
        $match = $rows->filter(fn ($r) => ($r->customer_kind === null || $r->customer_kind === $kind) && ($r->grade === null || $r->grade === $grade))
            ->sortByDesc(fn ($r) => $score($r) * 100000000 + ($r->effective_from?->timestamp ?? 0) / 100)
            ->first();

        return $match?->unit_price ?? $product->default_price;
    }
}
