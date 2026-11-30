<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\FeedPurchase;
use App\Models\GoodsReceiptLine;
use App\Models\StoreBatch;
use App\Models\StoreItem;
use App\Models\StoreMovement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The farm's input store, batch by batch. Stock costs nothing to the enterprises until it is issued:
 * each issue becomes an expense for the flock, crop season or enterprise it was used on, at the cost of the
 * batches it came from (first to expire, then oldest, first). Feed is received into the feed register instead.
 */
class InputStore
{
    /** Put received goods into the store (or the feed register for feed). */
    public function receive(GoodsReceiptLine $line, string $date, ?string $supplierName, ?User $user): void
    {
        $item = $line->item;
        if (! $item || $line->quantity <= 0) {
            return;
        }
        if ($item->is_feed) {
            $purchase = FeedPurchase::create(['feed_type_id' => \App\Models\FeedType::where('store_item_id', $item->id)->value('id'), 'purchase_date' => $date, 'bags' => $line->quantity, 'cost_per_bag' => $line->unit_cost, 'vendor' => $supplierName,
                'notes' => trim($line->receipt->grn_number . ' ' . $item->name), 'goods_receipt_line_id' => $line->id, 'created_by' => $user?->id]);
            $purchase->syncExpense();

            return;
        }
        $batch = StoreBatch::create(['store_item_id' => $item->id, 'supplier_id' => $line->receipt->supplier_id, 'goods_receipt_line_id' => $line->id,
            'received_on' => $date, 'batch_no' => $line->batch_no, 'expires_on' => $line->expires_on, 'quantity' => $line->quantity,
            'remaining' => $line->quantity, 'unit_cost' => $line->unit_cost]);
        StoreMovement::create(['store_item_id' => $item->id, 'store_batch_id' => $batch->id, 'type' => 'received', 'quantity' => $line->quantity,
            'unit_cost' => $line->unit_cost, 'moved_on' => $date, 'goods_receipt_line_id' => $line->id, 'reference' => $line->receipt->grn_number,
            'created_by' => $user?->id]);
    }

    /**
     * Take stock out for use. The cost becomes an expense for what it was used on.
     *
     * @param array $use enterprise, flock_id, crop_season_id, land_unit_id, area_m2, issued_to, reason, reference
     */
    public function issue(StoreItem $item, float $quantity, string $date, array $use, ?User $user): Expense
    {
        if ($item->is_feed) {
            throw ValidationException::withMessages(['quantity' => 'Feed use is recorded in the daily flock records, not issued from the store.']);
        }
        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Enter how much was issued.']);
        }

        return DB::transaction(function () use ($item, $quantity, $date, $use, $user) {
            $batches = $this->fefo($item, $date, false);
            $free = round($batches->sum('remaining'), 3);
            if ($quantity - $free > 0.0005) {
                $expired = round($this->fefo($item, $date, true)->sum('remaining') - $free, 3);
                throw ValidationException::withMessages(['quantity' => "Only {$this->q($free)} {$item->unit} of {$item->name} is in store" .
                    ($expired > 0 ? " (plus {$this->q($expired)} {$item->unit} past its expiry date, which cannot be issued)" : '') . '.']);
            }
            $taken = $this->take($batches, $quantity);
            $cost = round(collect($taken)->sum(fn ($t) => $t[1] * $t[0]->unit_cost), 2);
            $enterprise = $use['enterprise'] ?? $item->enterprise;
            $expense = Expense::create([
                'enterprise' => $enterprise, 'flock_id' => $use['flock_id'] ?? null, 'crop_season_id' => $use['crop_season_id'] ?? null,
                'expense_date' => $date, 'category' => $item->category,
                'description' => 'From store: ' . $this->q($quantity) . ' ' . $item->unit . ' ' . $item->name . (! empty($use['reason']) ? ' – ' . $use['reason'] : ''),
                'quantity' => $quantity, 'unit' => $item->unit, 'unit_cost' => $quantity > 0 ? round($cost / $quantity, 2) : 0, 'amount' => $cost,
                'created_by' => $user?->id,
            ]);
            foreach ($taken as [$batch, $qty]) {
                StoreMovement::create(['store_item_id' => $item->id, 'store_batch_id' => $batch->id, 'type' => 'issued', 'quantity' => -$qty,
                    'unit_cost' => $batch->unit_cost, 'moved_on' => $date, 'enterprise' => $enterprise, 'flock_id' => $use['flock_id'] ?? null,
                    'crop_season_id' => $use['crop_season_id'] ?? null, 'land_unit_id' => $use['land_unit_id'] ?? null, 'area_m2' => $use['area_m2'] ?? null,
                    'expense_id' => $expense->id, 'issued_to' => $use['issued_to'] ?? null, 'reference' => $use['reference'] ?? null,
                    'reason' => $use['reason'] ?? null, 'created_by' => $user?->id]);
            }

            return $expense;
        });
    }

    /** Stock count: the counted quantity replaces the book quantity. A shortfall is a loss (expense); a surplus is added back. */
    public function count(StoreItem $item, float $counted, string $date, string $reason, ?User $user): float
    {
        if ($item->is_feed) {
            throw ValidationException::withMessages(['counted' => 'Count feed in the feed register.']);
        }

        return DB::transaction(function () use ($item, $counted, $date, $reason, $user) {
            $book = round((float) StoreBatch::where('store_item_id', $item->id)->sum('remaining'), 3);
            $diff = round($counted - $book, 3);
            if (abs($diff) < 0.0005) {
                return 0.0;
            }
            if ($diff < 0) {
                $taken = $this->take($this->fefo($item, $date, true), -$diff);
                $cost = round(collect($taken)->sum(fn ($t) => $t[1] * $t[0]->unit_cost), 2);
                $expense = $cost > 0 ? Expense::create(['enterprise' => $item->enterprise, 'expense_date' => $date, 'category' => $item->category,
                    'description' => 'Store count shortfall: ' . $this->q(-$diff) . ' ' . $item->unit . ' ' . $item->name . ' – ' . $reason,
                    'quantity' => -$diff, 'unit' => $item->unit, 'amount' => $cost, 'created_by' => $user?->id]) : null;
                foreach ($taken as [$batch, $qty]) {
                    StoreMovement::create(['store_item_id' => $item->id, 'store_batch_id' => $batch->id, 'type' => 'adjusted', 'quantity' => -$qty,
                        'unit_cost' => $batch->unit_cost, 'moved_on' => $date, 'expense_id' => $expense?->id, 'reason' => $reason, 'created_by' => $user?->id]);
                }
            } else {
                $batch = StoreBatch::create(['store_item_id' => $item->id, 'received_on' => $date, 'batch_no' => 'count ' . Carbon::parse($date)->format('j M'),
                    'quantity' => $diff, 'remaining' => $diff, 'unit_cost' => $item->lastCost() ?? 0]);
                StoreMovement::create(['store_item_id' => $item->id, 'store_batch_id' => $batch->id, 'type' => 'adjusted', 'quantity' => $diff,
                    'unit_cost' => $batch->unit_cost, 'moved_on' => $date, 'reason' => $reason, 'created_by' => $user?->id]);
            }

            return $diff;
        });
    }

    /** Throw away part of a batch (expired, damaged, contaminated). The value lost is an expense. */
    public function writeOff(StoreBatch $batch, float $quantity, string $date, string $reason, ?User $user): void
    {
        if ($quantity <= 0 || $quantity - $batch->remaining > 0.0005) {
            throw ValidationException::withMessages(['quantity' => 'Write off between 0 and the ' . $this->q($batch->remaining) . ' left in this batch.']);
        }
        DB::transaction(function () use ($batch, $quantity, $date, $reason, $user) {
            $item = $batch->item;
            $cost = round($quantity * $batch->unit_cost, 2);
            $expense = $cost > 0 ? Expense::create(['enterprise' => $item->enterprise, 'expense_date' => $date, 'category' => $item->category,
                'description' => 'Written off: ' . $this->q($quantity) . ' ' . $item->unit . ' ' . $item->name . ' (' . $batch->label() . ') – ' . $reason,
                'quantity' => $quantity, 'unit' => $item->unit, 'unit_cost' => $batch->unit_cost, 'amount' => $cost, 'created_by' => $user?->id]) : null;
            $batch->update(['remaining' => round($batch->remaining - $quantity, 3)]);
            StoreMovement::create(['store_item_id' => $item->id, 'store_batch_id' => $batch->id, 'type' => 'written_off', 'quantity' => -$quantity,
                'unit_cost' => $batch->unit_cost, 'moved_on' => $date, 'expense_id' => $expense?->id, 'reason' => $reason, 'created_by' => $user?->id]);
        });
    }

    /** Batches with stock, first to expire first; expired ones only when asked. */
    public function fefo(StoreItem $item, string $date, bool $includeExpired)
    {
        return StoreBatch::where('store_item_id', $item->id)->where('remaining', '>', 0)
            ->when(! $includeExpired, fn ($q) => $q->where(fn ($w) => $w->whereNull('expires_on')->orWhereDate('expires_on', '>=', $date)))
            ->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('received_on')->orderBy('id')->lockForUpdate()->get();
    }

    /** @return array<int, array{0: StoreBatch, 1: float}> */
    private function take($batches, float $quantity): array
    {
        $taken = [];
        $need = round($quantity, 3);
        foreach ($batches as $b) {
            if ($need <= 0.0005) {
                break;
            }
            $t = round(min($b->remaining, $need), 3);
            $b->update(['remaining' => round($b->remaining - $t, 3)]);
            $taken[] = [$b, $t];
            $need = round($need - $t, 3);
        }

        return $taken;
    }

    private function q($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    }
}
