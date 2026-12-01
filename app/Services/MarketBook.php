<?php

namespace App\Services;

use App\Models\MarketItem;
use App\Models\MarketPrice;
use App\Models\OrderLine;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Market price tracker: latest prices by market, trends, and how the farm's own prices compare. */
class MarketBook
{
    public const STARTER_ITEMS = [
        ['Eggs – crate of 30 (medium)', 'sell', 'crate of 30', 'EGG', 30], ['Tomato – 50 kg basket', 'sell', '50 kg basket', null, 50],
        ['Spent layers (live)', 'sell', 'bird', null, null], ['Poultry manure – bag', 'sell', 'bag', 'MAN', 1],
        ['Maize – 100 kg bag', 'buy', '100 kg bag', null, 100], ['Soybean meal – 50 kg', 'buy', '50 kg bag', null, 50],
        ['Layer mash – 25 kg', 'buy', '25 kg bag', null, null], ['Point-of-lay pullets', 'buy', 'bird', null, null], ['Day-old chicks (layer)', 'buy', 'chick', null, null],
    ];

    public function seedStarters(): int
    {
        $n = 0;
        foreach (self::STARTER_ITEMS as [$name, $side, $unit, $code, $factor]) {
            if (MarketItem::where('name', $name)->exists()) {
                continue;
            }
            $product = $code ? \App\Models\ProduceProduct::where('code', $code)->first() : null;
            MarketItem::create(['name' => $name, 'side' => $side, 'unit' => $unit, 'produce_product_id' => $product?->id, 'our_units' => $product ? $factor : null]);
            $n++;
        }

        return $n;
    }

    /** The farm's own price for one market unit: average selling price (30 days) or last buying cost. */
    public function ourPrice(MarketItem $i): ?float
    {
        if (! $i->our_units) {
            return null;
        }
        $from = Carbon::parse(DiaryRecorder::today())->subDays(29)->toDateString();
        if ($i->side === 'sell' && $i->product) {
            $lines = OrderLine::whereHas('order', fn ($q) => $q->where('status', '!=', 'cancelled')->whereDate('ordered_on', '>=', $from))
                ->where('produce_product_id', $i->produce_product_id)->get(['quantity', 'unit_price']);
            $qty = (float) $lines->sum('quantity');
            $value = (float) $lines->sum(fn ($l) => $l->quantity * $l->unit_price);
            if ($i->product->code === 'EGG') {
                $sales = Sale::whereDate('sale_date', '>=', $from)->get(['eggs', 'price_per_egg']);
                $qty += (float) $sales->sum('eggs');
                $value += (float) $sales->sum(fn ($s) => $s->eggs * $s->price_per_egg);
            }

            return $qty > 0 ? round($value / $qty * $i->our_units, 2) : null;
        }
        if ($i->side === 'buy' && $i->storeItem && ($c = $i->storeItem->lastCost()) !== null) {
            return round($c * $i->our_units, 2);
        }

        return null;
    }

    /** One row per item: latest price per market (30 days), the average, change from about 4 weeks before, the farm's own price and the gap. */
    public function board(): Collection
    {
        $t = Carbon::parse(DiaryRecorder::today());
        $recent = MarketPrice::with('market')->whereDate('seen_on', '>=', $t->copy()->subDays(29)->toDateString())->orderByDesc('seen_on')->orderByDesc('id')->get()->groupBy('market_item_id');
        $before = MarketPrice::whereDate('seen_on', '>=', $t->copy()->subDays(42)->toDateString())->whereDate('seen_on', '<', $t->copy()->subDays(21)->toDateString())->get()->groupBy('market_item_id');

        return MarketItem::with('product', 'storeItem')->where('active', true)->orderBy('side', 'desc')->orderBy('name')->get()->map(function ($i) use ($recent, $before) {
            $latest = ($recent[$i->id] ?? collect())->unique('market_id')->values();
            $avg = $latest->isNotEmpty() ? round($latest->avg('price'), 2) : null;
            $prev = isset($before[$i->id]) ? round($before[$i->id]->avg('price'), 2) : null;
            $ours = $this->ourPrice($i);

            return ['item' => $i, 'latest' => $latest, 'avg' => $avg, 'low' => $latest->min('price'), 'high' => $latest->max(fn ($p) => $p->price_high ?? $p->price),
                'change' => $avg && $prev ? round(($avg - $prev) / $prev * 100, 1) : null, 'ours' => $ours,
                'gap' => $avg && $ours ? round(($ours - $avg) / $avg * 100, 1) : null, 'last_seen' => $latest->max('seen_on')];
        });
    }

    /** Weekly average price for an item over the last N weeks. */
    public function history(MarketItem $i, int $weeks = 12): Collection
    {
        $t = Carbon::parse(DiaryRecorder::today());
        $rows = MarketPrice::where('market_item_id', $i->id)->whereDate('seen_on', '>=', $t->copy()->subWeeks($weeks)->toDateString())->get();

        return collect(range($weeks - 1, 0))->map(function ($w) use ($t, $rows) {
            $end = $t->copy()->subWeeks($w);
            $start = $end->copy()->subDays(6);
            $in = $rows->filter(fn ($p) => $p->seen_on->between($start, $end));

            return ['week' => $start, 'avg' => $in->isNotEmpty() ? round($in->avg('price'), 2) : null, 'n' => $in->count()];
        });
    }

    /** Alerts: selling well below the market, or an input price jumping. */
    public function alerts(): iterable
    {
        foreach ($this->board() as $r) {
            $i = $r['item'];
            if ($i->side === 'sell' && $r['gap'] !== null && $r['gap'] < -10) {
                yield ['key' => 'market:below:' . $i->id . ':' . $r['last_seen']?->format('Ymd'), 'module' => 'money', 'level' => 'warning', 'title' => 'Selling below market: ' . $i->name,
                    'message' => 'Our price ₦' . number_format($r['ours']) . ' per ' . $i->unit . ' is ' . abs($r['gap']) . '% below the market average ₦' . number_format($r['avg']) . '.',
                    'url' => route('market.index'), 'permission' => 'View market prices'];
            }
            if ($i->side === 'buy' && $r['change'] !== null && $r['change'] > 15) {
                yield ['key' => 'market:up:' . $i->id . ':' . $r['last_seen']?->format('Ymd'), 'module' => 'money', 'level' => 'info', 'title' => 'Input price rising: ' . $i->name,
                    'message' => 'Up ' . $r['change'] . '% in about four weeks (now ₦' . number_format($r['avg']) . ' per ' . $i->unit . '). Consider buying ahead.',
                    'url' => route('market.index'), 'permission' => 'View market prices'];
            }
        }
    }
}
