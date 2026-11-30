<?php

namespace App\Services;

use App\Models\DailyEntry;
use App\Models\Expense;
use App\Models\FeedFormula;
use App\Models\FeedMixing;
use App\Models\FeedPurchase;
use App\Models\FeedType;
use App\Models\Flock;
use App\Models\FlockFeedChange;
use App\Models\User;
use App\Support\FarmSettings;
use App\Support\Sequence;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Feed by type: stock in (bought and own-mixed) and out (daily feeding, counted against the feed each flock was on
 * that day), formula analysis against the feed type's targets, mixing batches, and feed efficiency per flock.
 * Daily feeding is recorded in bags of the farm's standard bag weight.
 */
class FeedBook
{
    public function __construct(private InputStore $store, private DiaryRecorder $diary)
    {
    }

    public static function bagKg(): float
    {
        return (float) FarmSettings::get('bag_weight_kg') ?: 50.0;
    }

    /** @return Collection<int, Collection<int, FlockFeedChange>> flock id => changes, oldest first */
    private function changes(): Collection
    {
        return FlockFeedChange::orderBy('from_date')->get()->groupBy('flock_id');
    }

    public function rationOn(int $flockId, string $date, ?Collection $changes = null): ?int
    {
        $c = ($changes ?? $this->changes())->get($flockId, collect())->filter(fn ($ch) => $ch->from_date->toDateString() <= $date)->last();

        return $c?->feed_type_id;
    }

    /**
     * Stock per feed type, plus "not assigned" for feed bought without a type and feeding of flocks with no feed set.
     *
     * @return Collection<int|string, array{type: ?FeedType, in: float, used: float, on_hand: float, since: ?string, cost_per_bag: float}>
     */
    public function stockByType(): Collection
    {
        $changes = $this->changes();
        $buckets = [];
        $add = function ($key, $field, $qty, $date) use (&$buckets) {
            $buckets[$key] ??= ['in' => 0.0, 'used' => 0.0, 'since' => null];
            $buckets[$key][$field] += $qty;
            if ($field === 'in' && ($buckets[$key]['since'] === null || $date < $buckets[$key]['since'])) {
                $buckets[$key]['since'] = $date;
            }
        };
        foreach (FeedPurchase::get(['feed_type_id', 'bags', 'purchase_date']) as $p) {
            $add($p->feed_type_id ?? 0, 'in', (float) $p->bags, $p->purchase_date->toDateString());
        }
        foreach (FeedMixing::get(['feed_type_id', 'bags', 'mixed_on']) as $m) {
            $add($m->feed_type_id, 'in', (float) $m->bags, $m->mixed_on->toDateString());
        }
        $first = collect($buckets)->pluck('since')->filter()->min();
        if ($first) {
            foreach (DailyEntry::whereDate('entry_date', '>=', $first)->where('daily_feeds', '>', 0)->get(['flock_id', 'entry_date', 'daily_feeds']) as $d) {
                $date = $d->entry_date->toDateString();
                $key = $this->rationOn($d->flock_id, $date, $changes) ?? 0;
                if (isset($buckets[$key]['since']) && $date >= $buckets[$key]['since']) {
                    $add($key, 'used', (float) $d->daily_feeds, $date);
                } elseif (! isset($buckets[$key])) {
                    $add($key, 'used', (float) $d->daily_feeds, $date);   // fed a type never stocked: shows as negative
                }
            }
        }
        $types = FeedType::all()->keyBy('id');

        return collect($buckets)->map(fn ($b, $key) => $b + ['type' => $types->get($key), 'on_hand' => round($b['in'] - $b['used'], 2),
            'cost_per_bag' => $this->costPerBag($key ?: null)])->sortBy(fn ($b) => $b['type']?->name ?? 'zzz');
    }

    /** Average cost of a bag of this feed over the last 120 days of purchases and mixings (else the price in settings). */
    public function costPerBag(?int $typeId): float
    {
        $since = Carbon::parse(DiaryRecorder::today())->subDays(120)->toDateString();
        $rows = FeedPurchase::where('cost_per_bag', '>', 0)->whereDate('purchase_date', '>=', $since)->where('feed_type_id', $typeId)->get(['bags', 'cost_per_bag'])->toBase()
            ->map(fn ($p) => [(float) $p->bags, (float) $p->cost_per_bag])
            ->merge($typeId ? FeedMixing::where('feed_type_id', $typeId)->whereDate('mixed_on', '>=', $since)->where('cost_per_bag', '>', 0)->get(['bags', 'cost_per_bag'])->toBase()
                ->map(fn ($m) => [(float) $m->bags, (float) $m->cost_per_bag]) : []);
        $bags = $rows->sum(fn ($r) => $r[0]);

        return $bags > 0 ? round($rows->sum(fn ($r) => $r[0] * $r[1]) / $bags, 2) : (float) FarmSettings::feedCostPerBag();
    }

    /**
     * Nutrients and cost of a formula, checked against its feed type's targets.
     *
     * @return array{lines: Collection, total_kg: float, per_kg: array, cost_per_kg: ?float, cost_per_bag: ?float, checks: array, warnings: array}
     */
    public function analyse(FeedFormula $formula): array
    {
        $formula->loadMissing('lines.ingredient.storeItem', 'feedType');
        $total = round($formula->lines->sum('kg_per_tonne'), 2);
        $n = ['cp' => 0, 'me' => 0, 'ca' => 0, 'avp' => 0, 'lys' => 0, 'met' => 0];
        $cost = 0;
        $priced = true;
        $warnings = [];
        $lines = $formula->lines->map(function ($l) use ($total, &$n, &$cost, &$priced, &$warnings) {
            $i = $l->ingredient;
            $share = $total > 0 ? $l->kg_per_tonne / $total : 0;
            foreach (['cp' => 'cp_pct', 'me' => 'me_kcal', 'ca' => 'ca_pct', 'avp' => 'avp_pct', 'lys' => 'lys_pct', 'met' => 'met_pct'] as $k => $col) {
                $n[$k] += $share * (float) $i->$col;
            }
            $price = $i->pricePerKg();
            if ($price === null) {
                $priced = false;
            } else {
                $cost += $l->kg_per_tonne * $price;
            }
            if ($i->max_pct && $share * 100 > $i->max_pct + 0.001) {
                $warnings[] = sprintf('%s is %.1f%% of the feed; it is usually kept under %s%%.', $i->name, $share * 100, rtrim(rtrim(number_format($i->max_pct, 1), '0'), '.'));
            }

            return ['line' => $l, 'ingredient' => $i, 'pct' => round($share * 100, 2), 'price' => $price, 'cost' => $price !== null ? round($l->kg_per_tonne * $price, 2) : null];
        });
        if (abs($total - 1000) > 0.5) {
            $warnings[] = 'The ingredients add up to ' . rtrim(rtrim(number_format($total, 2), '0'), '.') . ' kg, not 1,000 kg; the analysis uses their shares.';
        }
        $t = $formula->feedType;
        $check = function ($v, $min, $max) {
            if ($min !== null && $v < $min - 0.0001) {
                return 'low';
            }
            if ($max !== null && $v > $max + 0.0001) {
                return 'high';
            }

            return $min === null && $max === null ? 'no target' : 'ok';
        };
        $per = ['cp' => round($n['cp'], 2), 'me' => (int) round($n['me']), 'ca' => round($n['ca'], 2), 'avp' => round($n['avp'], 2), 'lys' => round($n['lys'], 2), 'met' => round($n['met'], 2)];
        $checks = [
            'cp' => $check($per['cp'], $t?->target_cp_min, $t?->target_cp_max),
            'me' => $check($per['me'], $t?->target_me_min, $t?->target_me_max),
            'ca' => $check($per['ca'], $t?->target_ca_min, $t?->target_ca_max),
            'avp' => $check($per['avp'], $t?->target_avp_min, null),
        ];
        $perKg = $priced && $total > 0 ? round($cost / $total, 2) : null;

        return ['lines' => $lines, 'total_kg' => $total, 'per_kg' => $per, 'cost_per_kg' => $perKg, 'cost_per_bag' => $perKg !== null ? round($perKg * self::bagKg(), 2) : null,
            'checks' => $checks, 'warnings' => $warnings];
    }

    /** Mix a batch: ingredients come out of the store (charged to poultry feed), bags of feed go into stock. */
    public function mix(FeedFormula $formula, float $batchKg, string $date, ?string $operator, ?string $notes, User $user): FeedMixing
    {
        $formula->loadMissing('lines.ingredient.storeItem', 'feedType');
        $total = $formula->lines->sum('kg_per_tonne');
        if ($total <= 0 || $batchKg <= 0) {
            throw ValidationException::withMessages(['batch_kg' => 'Enter the batch size.']);
        }
        foreach ($formula->lines as $l) {
            if ($l->ingredient->storeItem && strtolower($l->ingredient->storeItem->unit) !== 'kg') {
                throw ValidationException::withMessages(['batch_kg' => "{$l->ingredient->storeItem->name} is counted in {$l->ingredient->storeItem->unit} in the store; mixing needs it in kg."]);
            }
        }

        return DB::transaction(function () use ($formula, $batchKg, $date, $operator, $notes, $user, $total) {
            $number = Sequence::next('feed_mixings', 'number', 'MIX', (int) substr($date, 0, 4));
            $mix = FeedMixing::create(['number' => $number, 'feed_formula_id' => $formula->id, 'feed_type_id' => $formula->feed_type_id, 'mixed_on' => $date,
                'batch_kg' => round($batchKg, 2), 'bags' => round($batchKg / self::bagKg(), 2), 'operator_name' => $operator, 'notes' => $notes, 'created_by' => $user->id]);
            $cost = 0;
            foreach ($formula->lines as $l) {
                $kg = round($l->kg_per_tonne * $batchKg / $total, 2);
                if ($kg <= 0) {
                    continue;
                }
                $i = $l->ingredient;
                $expense = null;
                if ($i->storeItem) {
                    $expense = $this->store->issue($i->storeItem, $kg, $date, ['enterprise' => 'poultry', 'issued_to' => $operator, 'reason' => 'Feed mixing ' . $number . ' (' . $formula->feedType->name . ')'], $user);
                    $lineCost = (float) $expense->amount;
                } else {
                    $lineCost = round($kg * (float) $i->price_per_kg, 2);
                    if ($lineCost > 0) {
                        $expense = Expense::create(['enterprise' => 'poultry', 'expense_date' => $date, 'category' => 'feed',
                            'description' => rtrim(rtrim(number_format($kg, 2), '0'), '.') . ' kg ' . $i->name . ' for feed mixing ' . $number, 'quantity' => $kg, 'unit' => 'kg',
                            'unit_cost' => $i->price_per_kg, 'amount' => $lineCost, 'created_by' => $user->id]);
                    }
                }
                $mix->lines()->create(['feed_ingredient_id' => $i->id, 'kg' => $kg, 'cost' => $lineCost, 'expense_id' => $expense?->id]);
                $cost += $lineCost;
            }
            $mix->update(['cost_total' => round($cost, 2), 'cost_per_bag' => $mix->bags > 0 ? round($cost / $mix->bags, 2) : 0]);
            $entry = $this->diary->save(['entry_date' => $date, 'activity_type' => 'other', 'title' => 'Feed mixed: ' . rtrim(rtrim(number_format($batchKg, 1), '0'), '.') . ' kg ' . $formula->feedType->name . ' (' . $number . ')',
                'quantity' => $mix->bags, 'quantity_unit' => 'bags', 'notes' => $notes, 'workers' => filled($operator) ? [['name' => $operator]] : [],
                'inputs' => $mix->lines()->with('ingredient')->get()->map(fn ($ml) => ['item' => $ml->ingredient->name, 'quantity' => $ml->kg, 'unit' => 'kg'])->all(),
                'late_reason' => $date < DiaryRecorder::today() ? 'Mixing recorded afterwards' : null], null, $user);
            $mix->update(['diary_entry_id' => $entry->id]);

            return $mix->fresh('lines.ingredient', 'feedType');
        });
    }

    /**
     * Weekly feed efficiency for a flock (weeks ending today).
     *
     * @return array{weeks: Collection, alerts: array, ration: ?FeedType}
     */
    public function efficiency(Flock $flock, int $weeks = 8): array
    {
        $today = Carbon::parse(DiaryRecorder::today());
        $from = $today->copy()->subDays(7 * $weeks - 1);
        $changes = $this->changes();
        $types = FeedType::all()->keyBy('id');
        $costs = [];
        $entries = DailyEntry::where('flock_id', $flock->id)->whereDate('entry_date', '>=', $from->toDateString())->whereDate('entry_date', '<=', $today->toDateString())->get();
        $rows = collect();
        for ($w = 0; $w < $weeks; $w++) {
            $start = $from->copy()->addDays(7 * $w);
            $end = $start->copy()->addDays(6);
            $days = $entries->filter(fn ($e) => $e->entry_date->between($start, $end));
            $bags = (float) $days->sum('daily_feeds');
            $birdDays = (int) $days->sum('current_birds');
            $eggs = (int) $days->sum('eggs_produced');
            $cost = $days->sum(function ($e) use ($changes, &$costs) {
                $t = $this->rationOn($e->flock_id, $e->entry_date->toDateString(), $changes);

                return (float) $e->daily_feeds * ($costs[$t ?? 0] ??= $this->costPerBag($t));
            });
            $kg = $bags * self::bagKg();
            $rows->push(['start' => $start, 'end' => $end, 'days' => $days->count(), 'bags' => round($bags, 2), 'kg' => round($kg, 1),
                'g_bird_day' => $birdDays > 0 ? round($kg * 1000 / $birdDays, 1) : null, 'eggs' => $eggs,
                'kg_per_dozen' => $eggs > 0 ? round($kg / ($eggs / 12), 2) : null, 'eggs_per_bag' => $bags > 0 ? round($eggs / $bags) : null,
                'cost' => round($cost, 2), 'cost_per_crate' => $eggs > 0 ? round($cost / ($eggs / 30), 2) : null]);
        }
        $ration = ($id = $this->rationOn($flock->id, $today->toDateString(), $changes)) ? $types->get($id) : null;
        $alerts = [];
        $last = $rows->last();
        $prev = $rows->count() > 1 ? $rows[$rows->count() - 2] : null;
        if ($last && $prev && $last['g_bird_day'] && $prev['g_bird_day'] && $last['g_bird_day'] < $prev['g_bird_day'] * 0.9) {
            $alerts[] = ['danger', sprintf('Feed intake fell from %.0f g to %.0f g per bird per day this week. A sudden drop is often the first sign of disease, heat stress, water problems or bad feed: check the birds, drinkers and the feed batch.', $prev['g_bird_day'], $last['g_bird_day'])];
        }
        if ($last && $last['g_bird_day'] && $ration?->target_g_bird_day) {
            $diff = ($last['g_bird_day'] - $ration->target_g_bird_day) / $ration->target_g_bird_day;
            if ($diff > 0.15) {
                $alerts[] = ['warning', sprintf('%.0f g per bird per day is well above the %s g expected on %s: check for feed wastage (trough height, filling, rats) and spillage.', $last['g_bird_day'], rtrim(rtrim(number_format($ration->target_g_bird_day, 1), '0'), '.'), $ration->name)];
            } elseif ($diff < -0.15) {
                $alerts[] = ['warning', sprintf('%.0f g per bird per day is well below the %s g expected on %s.', $last['g_bird_day'], rtrim(rtrim(number_format($ration->target_g_bird_day, 1), '0'), '.'), $ration->name)];
            }
        }

        return ['weeks' => $rows, 'alerts' => $alerts, 'ration' => $ration];
    }
}
