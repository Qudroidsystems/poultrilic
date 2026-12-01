<?php

namespace App\Services;

use App\Models\DailyEntry;
use App\Models\Expense;
use App\Models\FeedPurchase;
use App\Models\Flock;
use App\Models\LossEvent;
use App\Models\ProduceLot;
use App\Models\StockCount;
use App\Models\StoreItem;
use App\Models\User;
use App\Support\FarmSettings;
use App\Support\Sequence;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Losses register. Stock counts compare what is physically there with the records and correct the records;
 * a shortage opens a loss case. Loss cases record what went, its value, recovery and follow-up, and take the goods
 * off the books the right way for each kind of stock:
 *  - eggs  → daily record "eggs missing" (lowers the flock's egg stock)
 *  - birds → daily record "stolen / missing" (lowers the bird count)
 *  - feed  → a feed stock adjustment (feed was already charged when bought)
 *  - produce lot → a "stolen" or "spoiled" movement
 *  - store item → store count shortage (a loss expense at cost)
 *  - cash  → an expense (other)
 * Equipment and other losses are recorded with their value only.
 */
class LossBook
{
    public function __construct(private InputStore $store, private ProduceLedger $produce)
    {
    }

    /** What the records say is there now, with unit and unit value. */
    public function expected(string $type, array $ref): array
    {
        return match ($type) {
            'eggs' => ['qty' => (float) $this->eggBook()->sum('stock'), 'unit' => 'eggs', 'value' => (float) FarmSettings::eggPrice(), 'name' => 'Eggs in the egg store'],
            'birds' => (function () use ($ref) {
                $f = Flock::findOrFail($ref['flock_id'] ?? 0);

                return ['qty' => (float) $f->current_bird_count, 'unit' => 'birds', 'value' => (float) FarmSettings::birdCost(), 'name' => 'Birds: ' . $f->display_name];
            })(),
            'feed' => ['qty' => round((float) app(FeedStockService::class)->snapshot()['on_hand'], 2), 'unit' => 'bags', 'value' => app(FeedBook::class)->costPerBag(null), 'name' => 'Feed bags'],
            'produce' => (function () use ($ref) {
                $l = ProduceLot::with('product')->findOrFail($ref['produce_lot_id'] ?? 0);

                return ['qty' => (float) $l->on_hand, 'unit' => $l->product->unit, 'value' => (float) ($l->product->default_price ?? 0), 'name' => $l->lot_code . ' · ' . $l->product->name];
            })(),
            'store' => (function () use ($ref) {
                $i = StoreItem::findOrFail($ref['store_item_id'] ?? 0);

                return ['qty' => $i->onHand(), 'unit' => $i->unit, 'value' => (float) ($i->lastCost() ?? 0), 'name' => $i->name];
            })(),
        };
    }

    /** Egg stock by active flock, from each flock's latest daily record. */
    public function eggBook(): Collection
    {
        return Flock::where('status', 'active')->get()->map(function ($f) {
            $e = DailyEntry::where('flock_id', $f->id)->orderByDesc('entry_date')->orderByDesc('id')->first();

            return ['flock' => $f, 'stock' => max(0, (int) ($e?->egg_stock ?? 0)), 'last' => $e?->entry_date];
        });
    }

    /**
     * Record a physical count. The records are corrected to the count; a shortage opens a loss case (kind "missing")
     * unless an explanation shows it was not a loss (e.g. eggs sold but not yet entered: then fix the record instead).
     */
    public function count(array $d, User $user): StockCount
    {
        $type = $d['item_type'];
        $exp = $this->expected($type, $d);
        $counted = (float) $d['counted'];
        $diff = round($counted - $exp['qty'], 3);
        $date = $d['counted_on'];

        return DB::transaction(function () use ($d, $type, $exp, $counted, $diff, $date, $user) {
            $count = StockCount::create([
                'counted_on' => $date, 'item_type' => $type, 'flock_id' => $d['flock_id'] ?? null, 'produce_lot_id' => $d['produce_lot_id'] ?? null,
                'store_item_id' => $d['store_item_id'] ?? null, 'item_name' => $exp['name'], 'expected' => $exp['qty'], 'counted' => $counted, 'difference' => $diff,
                'unit' => $exp['unit'], 'unit_value' => $exp['value'], 'value_difference' => round($diff * $exp['value'], 2), 'counted_by' => $d['counted_by'] ?? null,
                'witness' => $d['witness'] ?? null, 'explanation' => $d['explanation'] ?? null, 'recorded_by' => $user->id,
            ]);
            if (abs($diff) < 0.0005) {
                return $count;
            }
            $reason = 'Stock count ' . Carbon::parse($date)->format('j M') . ($d['explanation'] ?? null ? ': ' . $d['explanation'] : '');
            $adjusted = match ($type) {
                'eggs' => $this->adjustEggs($diff, $date, $d['flock_id'] ?? null),
                'birds' => $diff < 0 ? $this->adjustBirds(Flock::find($d['flock_id']), -$diff, $date) : false,
                'feed' => $this->adjustFeed($diff, $date, $reason),
                'produce' => (bool) $this->produce->move(ProduceLot::find($d['produce_lot_id']), 'adjusted', $counted, $date, ['reason' => $reason, 'user_id' => $user->id]),
                'store' => $this->countStore(StoreItem::find($d['store_item_id']), $counted, $date, $reason, $user),
            };
            $count->update(['stock_adjusted' => $adjusted]);

            if ($diff < 0 && empty($d['not_a_loss'])) {
                $loss = LossEvent::create([
                    'number' => Sequence::next('loss_events', 'number', 'LOSS', (int) substr($date, 0, 4)), 'found_on' => $date, 'kind' => 'missing',
                    'item_type' => $type, 'item_name' => $exp['name'], 'flock_id' => $d['flock_id'] ?? null, 'produce_lot_id' => $d['produce_lot_id'] ?? null,
                    'store_item_id' => $d['store_item_id'] ?? null, 'quantity' => -$diff, 'unit' => $exp['unit'], 'unit_value' => $exp['value'],
                    'value' => round(-$diff * $exp['value'], 2), 'description' => 'Short at the stock count: records ' . $this->q($exp['qty']) . ', counted ' . $this->q($counted) . '.'
                        . ($d['explanation'] ?? null ? ' ' . $d['explanation'] : ''), 'stock_adjusted' => $adjusted, 'found_by' => $d['counted_by'] ?? null, 'recorded_by' => $user->id,
                    'expense_id' => $type === 'store' ? $this->lastCountExpense((int) $d['store_item_id']) : null,
                ]);
                $count->update(['loss_event_id' => $loss->id]);
            }

            return $count->fresh('loss');
        });
    }

    /** Record a loss case found outside a count (theft, predator, damage, spoilage, cash). */
    public function record(array $d, User $user): LossEvent
    {
        $type = $d['item_type'];
        $qty = (float) $d['quantity'];
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Enter how much was lost.']);
        }
        $ref = ['flock_id' => $d['flock_id'] ?? null, 'produce_lot_id' => $d['produce_lot_id'] ?? null, 'store_item_id' => $d['store_item_id'] ?? null];
        if ($type === 'birds' && ! $ref['flock_id']) {
            throw ValidationException::withMessages(['flock_id' => 'Choose the flock the birds were taken from.']);
        }
        if ($type === 'produce' && ! $ref['produce_lot_id']) {
            throw ValidationException::withMessages(['produce_lot_id' => 'Choose the produce lot.']);
        }
        if ($type === 'store' && ! $ref['store_item_id']) {
            throw ValidationException::withMessages(['store_item_id' => 'Choose the store item.']);
        }
        $equipment = $type === 'equipment' && ! empty($d['equipment_id']) ? \App\Models\Equipment::find($d['equipment_id']) : null;
        $info = in_array($type, ['eggs', 'birds', 'feed', 'produce', 'store'], true) ? $this->expected($type, $ref)
            : ($equipment ? ['unit' => 'items', 'value' => $equipment->capitalised ? $equipment->bookValue() : $equipment->cost, 'name' => $equipment->label(), 'qty' => 1]
            : ['unit' => $d['unit'] ?? ($type === 'cash' ? '₦' : 'items'), 'value' => $type === 'cash' ? 1.0 : 0.0, 'name' => null, 'qty' => null]);
        $unitValue = isset($d['unit_value']) && $d['unit_value'] !== '' ? (float) $d['unit_value'] : (float) $info['value'];
        $date = $d['found_on'];
        $apply = ! empty($d['adjust_stock']);

        return DB::transaction(function () use ($d, $type, $qty, $ref, $info, $unitValue, $date, $apply, $user, $equipment) {
            $loss = LossEvent::create([
                'number' => Sequence::next('loss_events', 'number', 'LOSS', (int) substr($date, 0, 4)), 'found_on' => $date, 'occurred_on' => $d['occurred_on'] ?? null,
                'kind' => $d['kind'], 'item_type' => $type, 'item_name' => $d['item_name'] ?? $info['name'], 'flock_id' => $ref['flock_id'], 'produce_lot_id' => $ref['produce_lot_id'],
                'store_item_id' => $ref['store_item_id'], 'feed_type_id' => $d['feed_type_id'] ?? null, 'equipment_id' => $equipment?->id, 'land_unit_id' => $d['land_unit_id'] ?? $equipment?->land_unit_id,
                'quantity' => $qty, 'unit' => $info['unit'], 'unit_value' => $unitValue, 'value' => round($qty * $unitValue, 2),
                'description' => $d['description'] ?? null, 'suspected' => $d['suspected'] ?? null, 'reported_to_police' => ! empty($d['reported_to_police']),
                'police_reference' => $d['police_reference'] ?? null, 'action_taken' => $d['action_taken'] ?? null, 'found_by' => $d['found_by'] ?? null, 'recorded_by' => $user->id,
            ]);
            $reason = LossEvent::KINDS[$d['kind']] . ' (' . $loss->number . ')';
            $expense = null;
            $adjusted = false;
            if ($apply || $type === 'cash') {
                switch ($type) {
                    case 'eggs':
                        $adjusted = $this->adjustEggs(-$qty, $date, $ref['flock_id']);
                        break;
                    case 'birds':
                        $adjusted = $this->adjustBirds(Flock::find($ref['flock_id']), (int) $qty, $date);
                        break;
                    case 'feed':
                        $adjusted = $this->adjustFeed(-$qty, $date, $reason, $d['feed_type_id'] ?? null);
                        break;
                    case 'produce':
                        $lot = ProduceLot::find($ref['produce_lot_id']);
                        $this->produce->move($lot, $d['kind'] === 'spoilage' ? 'spoiled' : 'stolen', $qty, $date, ['reason' => $reason, 'user_id' => $user->id]);
                        $adjusted = true;
                        break;
                    case 'store':
                        $item = StoreItem::find($ref['store_item_id']);
                        if ($qty - $item->onHand() > 0.0005) {
                            throw ValidationException::withMessages(['quantity' => 'Only ' . $this->q($item->onHand()) . ' ' . $item->unit . ' of ' . $item->name . ' is on the store records.']);
                        }
                        $this->store->count($item, round($item->onHand() - $qty, 3), $date, $reason, $user);
                        $expense = Expense::find($this->lastCountExpense($item->id));
                        $adjusted = true;
                        break;
                    case 'equipment':
                        if ($equipment) {
                            $equipment->update(['status' => in_array($d['kind'], ['theft', 'missing'], true) ? 'stolen' : 'written_off', 'disposed_on' => $date, 'disposal_value' => 0]);
                            $adjusted = true;
                        }
                        break;
                    case 'cash':
                        $expense = Expense::create(['enterprise' => 'general', 'expense_date' => $date, 'category' => 'other', 'description' => 'Cash loss: ' . $reason . ($loss->description ? ' – ' . $loss->description : ''),
                            'amount' => $qty, 'created_by' => $user->id]);
                        $adjusted = true;
                        break;
                }
            }
            $loss->update(['stock_adjusted' => $adjusted, 'expense_id' => $expense?->id]);

            return $loss->fresh();
        });
    }

    public function close(LossEvent $loss, array $d): void
    {
        $loss->update(['status' => 'closed', 'closed_on' => DiaryRecorder::today(), 'action_taken' => $d['action_taken'] ?? $loss->action_taken,
            'recovered_quantity' => (float) ($d['recovered_quantity'] ?? $loss->recovered_quantity),
            'recovered_value' => isset($d['recovered_value']) && $d['recovered_value'] !== '' ? (float) $d['recovered_value'] : round((float) ($d['recovered_quantity'] ?? 0) * $loss->unit_value, 2)]);
    }

    /** Eggs off (negative diff) or back on (positive) the flocks' egg stock, on the daily record of that date; split by each flock's stock. */
    private function adjustEggs(float $diff, string $date, ?int $flockId): bool
    {
        $book = $flockId ? $this->eggBook()->where('flock.id', $flockId) : $this->eggBook()->where('stock', '>', 0);
        if ($book->isEmpty()) {
            $book = $this->eggBook();
        }
        $entries = $book->mapWithKeys(fn ($b) => [$b['flock']->id => DailyEntry::where('flock_id', $b['flock']->id)->whereDate('entry_date', $date)->first()]);
        if ($missing = $entries->filter(fn ($e) => ! $e)->keys()->first()) {
            throw ValidationException::withMessages(['counted_on' => 'Enter the daily record for ' . Flock::find($missing)->display_name . ' on ' . Carbon::parse($date)->format('j M') . ' first; the eggs are taken off that day\'s record.']);
        }
        $total = max(1, $book->sum('stock'));
        $left = (int) round(-$diff);
        $i = 0;
        foreach ($book as $b) {
            $share = ++$i === $book->count() ? $left : (int) round(-$diff * ($book->count() === 1 ? 1 : $b['stock'] / $total));
            $left -= $share;
            $e = $entries[$b['flock']->id];
            $e->update(['eggs_missing' => (int) $e->eggs_missing + $share]);
        }

        return true;
    }

    private function lastCountExpense(int $itemId): ?int
    {
        return \App\Models\StoreMovement::where('store_item_id', $itemId)->where('type', 'adjusted')->whereNotNull('expense_id')->latest('id')->value('expense_id');
    }

    private function countStore(StoreItem $item, float $counted, string $date, string $reason, User $user): bool
    {
        $this->store->count($item, $counted, $date, $reason, $user);

        return true;
    }

    private function adjustBirds(Flock $flock, int $missing, string $date): bool
    {
        $e = DailyEntry::where('flock_id', $flock->id)->whereDate('entry_date', $date)->first();
        if (! $e) {
            throw ValidationException::withMessages(['counted_on' => 'Enter the daily record for ' . $flock->display_name . ' on ' . Carbon::parse($date)->format('j M') . ' first; the birds are taken off that day\'s record.']);
        }
        $e->update(['birds_stolen' => (int) $e->birds_stolen + $missing]);

        return true;
    }

    /** A feed stock adjustment row (no cost: the feed was charged when it was bought or mixed). */
    private function adjustFeed(float $diffBags, string $date, string $reason, ?int $typeId = null): bool
    {
        FeedPurchase::create(['purchase_date' => $date, 'bags' => round($diffBags, 2), 'cost_per_bag' => 0, 'vendor' => 'Stock adjustment', 'feed_type_id' => $typeId, 'notes' => $reason]);

        return true;
    }

    /** Overview figures: value lost by month and type, egg and bird losses against production, open cases, last counts. */
    public function summary(): array
    {
        $today = Carbon::parse(DiaryRecorder::today());
        $from = $today->copy()->subDays(29)->toDateString();
        $year = $today->copy()->startOfYear()->toDateString();
        $losses = LossEvent::whereDate('found_on', '>=', $today->copy()->subMonths(5)->startOfMonth()->toDateString())->get();
        $entries = DailyEntry::whereDate('entry_date', '>=', $from)->get();
        $laid = (int) $entries->sum('eggs_produced');

        return [
            'month_value' => (float) LossEvent::whereDate('found_on', '>=', $from)->get()->sum(fn ($l) => $l->netValue()),
            'year_value' => (float) LossEvent::whereDate('found_on', '>=', $year)->get()->sum(fn ($l) => $l->netValue()),
            'open' => LossEvent::where('status', 'open')->count(),
            'eggs_missing' => (int) $entries->sum('eggs_missing'), 'eggs_laid' => $laid,
            'eggs_missing_pct' => $laid ? round($entries->sum('eggs_missing') / $laid * 100, 2) : null,
            'birds_stolen' => (int) $entries->sum('birds_stolen'),
            'by_month' => $losses->groupBy(fn ($l) => $l->found_on->format('Y-m'))->sortKeys()->map(fn ($g) => $g->groupBy('item_type')->map(fn ($x) => (float) $x->sum(fn ($l) => $l->netValue()))),
            'by_kind' => LossEvent::whereDate('found_on', '>=', $year)->get()->groupBy('kind')->map(fn ($g) => ['count' => $g->count(), 'value' => (float) $g->sum(fn ($l) => $l->netValue())])->sortByDesc('value'),
            'by_place' => LossEvent::whereDate('found_on', '>=', $year)->whereNotNull('land_unit_id')->with('land')->get()->groupBy('land_unit_id')
                ->map(fn ($g) => ['land' => $g->first()->land, 'count' => $g->count(), 'value' => (float) $g->sum(fn ($l) => $l->netValue())])->sortByDesc('count')->values(),
            'last_counts' => StockCount::selectRaw('item_type, max(counted_on) as last')->groupBy('item_type')->pluck('last', 'item_type')->map(fn ($d) => Carbon::parse($d)),
        ];
    }

    private function q(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3), '0'), '.');
    }
}
