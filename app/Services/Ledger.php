<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\FeedPurchase;
use App\Models\GoodsReceiptLine;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Setting;
use App\Models\StoreMovement;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Support\Sequence;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Double-entry postings from the farm's own records.
 *
 * Each record has one source key (e.g. "order:12") and the journal it should produce. Syncing compares that with
 * what is already posted for the key: in an open month the entry is rewritten in place; once a month is closed,
 * the difference is posted as a dated adjustment in the first open month, so closed months never change.
 *
 * What posts what:
 *  - egg invoice:            Dr receivables / Cr egg sales
 *  - order invoice:          Dr receivables / Cr sales by product (eggs, crops, other), delivery income; Dr discounts
 *  - customer payment:       Dr cash or bank (by method) / Cr receivables
 *  - expense:                Dr expense (by category) / Cr input store (issued from store), payables (from a supplier
 *                            bill), goods-received-not-billed (feed received on an order) or the account it was paid from
 *  - store delivery:         Dr input store / Cr goods-received-not-billed
 *  - store count surplus:    Dr input store / Cr stock count gains
 *  - supplier bill:          Dr goods-received-not-billed / Cr payables, for store goods (services post as expenses)
 *  - supplier payment:       Dr payables (or advances when no bill) / Cr cash or bank
 *  - equipment (capitalised): Dr equipment / Cr opening balances (owned before the books), the account paid from, or payables
 *  - monthly depreciation:   Dr depreciation (enterprise of the equipment) / Cr accumulated depreciation
 *  - insurance claim paid:   Dr the account it was paid into / Cr other income
 */
class Ledger
{
    public const SOURCES = [
        'sale' => Sale::class, 'sale_payment' => SalePayment::class, 'order' => Order::class, 'order_payment' => OrderPayment::class,
        'expense' => Expense::class, 'grn_line' => GoodsReceiptLine::class, 'store_move' => StoreMovement::class,
        'bill' => SupplierBill::class, 'supplier_payment' => SupplierPayment::class,
        'equipment' => \App\Models\Equipment::class, 'depreciation' => \App\Models\EquipmentDepreciation::class,
        'claim' => \App\Models\InsuranceClaim::class,
    ];

    // ------------------------------------------------------------------ closing months

    public static function lockedUntil(): ?string
    {
        $v = Setting::where('key', 'ledger_locked_until')->value('value');

        return $v ?: null;
    }

    public function lock(string $date): void
    {
        $date = Carbon::parse($date)->endOfMonth()->toDateString();
        if ($date >= DiaryRecorder::today()) {
            throw ValidationException::withMessages(['locked_until' => 'Only months that have ended can be closed.']);
        }
        Setting::updateOrCreate(['key' => 'ledger_locked_until'], ['value' => $date]);
    }

    public function unlock(?string $date): void
    {
        Setting::updateOrCreate(['key' => 'ledger_locked_until'], ['value' => $date ? Carbon::parse($date)->endOfMonth()->toDateString() : '']);
    }

    public static function isLocked(string $date): bool
    {
        $l = self::lockedUntil();

        return $l !== null && $date <= $l;
    }

    public static function firstOpenDate(): string
    {
        $l = self::lockedUntil();

        return $l ? Carbon::parse($l)->addDay()->toDateString() : '1900-01-01';
    }

    // ------------------------------------------------------------------ syncing

    public static function keyFor(Model $m): ?string
    {
        $type = array_search(get_class($m), self::SOURCES, true);

        return $type ? $type . ':' . $m->getKey() : null;
    }

    public function syncKey(string $key): void
    {
        [$type, $id] = explode(':', $key, 2);
        $class = self::SOURCES[$type] ?? null;
        if (! $class) {
            return;
        }
        $this->apply($key, ($m = $class::find($id)) ? $this->desired($type, $m) : null);
    }

    /** Re-check every record and every automatic entry. Returns the number of entries written or changed. */
    public function syncAll(): int
    {
        $changed = 0;
        $seen = [];
        foreach (self::SOURCES as $type => $class) {
            $class::query()->orderBy('id')->chunkById(500, function ($rows) use ($type, &$changed, &$seen) {
                foreach ($rows as $m) {
                    $key = $type . ':' . $m->getKey();
                    $seen[$key] = true;
                    $changed += $this->apply($key, $this->desired($type, $m)) ? 1 : 0;
                }
            });
        }
        // Entries whose record has been deleted
        foreach (JournalEntry::whereNotNull('source_key')->where('source_key', 'not like', 'manual%')->distinct()->pluck('source_key') as $key) {
            if (! isset($seen[$key])) {
                $changed += $this->apply($key, null) ? 1 : 0;
            }
        }

        return $changed;
    }

    /**
     * @param array|null $want ['date', 'description', 'url', 'lines' => [[account id, debit, credit, memo, enterprise, customer_id, supplier_id]]]
     */
    private function apply(string $key, ?array $want): bool
    {
        return DB::transaction(function () use ($key, $want) {
            $existing = JournalEntry::with('lines')->where('source_key', $key)->orderBy('id')->get();
            $have = $this->net($existing->flatMap->lines->map(fn ($l) => [$l->ledger_account_id, $l->debit, $l->credit, $l->memo, $l->enterprise, $l->customer_id, $l->supplier_id])->all());
            $wantNet = $want ? $this->net($want['lines']) : [];
            $sameMoney = $this->sameNet($have, $wantNet);

            if ($sameMoney && ($existing->count() !== 1 || ! $want
                || ($existing[0]->entry_date->toDateString() === $want['date'] && $existing[0]->description === $want['description']))) {
                return false;
            }
            $allOpen = $existing->every(fn ($e) => ! self::isLocked($e->entry_date->toDateString()));
            if ($allOpen && (! $want || ! self::isLocked($want['date']))) {
                if (! $want) {
                    $existing->each->delete();

                    return true;
                }
                $entry = $existing->first() ?? new JournalEntry(['source_key' => $key]);
                if ($existing->count() > 1) {
                    $existing->slice(1)->each->delete();
                }
                $this->write($entry, $want['date'], $want['description'], $want['url'] ?? null, $want['lines']);

                return true;
            }
            if ($sameMoney) {
                return false;     // only the date or wording changed inside a closed month: leave it
            }
            // Closed month: post the difference as an adjustment
            $delta = [];
            foreach (array_unique(array_merge(array_keys($have), array_keys($wantNet))) as $k) {
                $d = round(($wantNet[$k] ?? 0) - ($have[$k] ?? 0), 2);
                if (abs($d) >= 0.005) {
                    [$acc, $ent, $cust, $sup] = explode('|', $k);
                    $delta[] = [(int) $acc, max($d, 0), max(-$d, 0), 'Adjustment', $ent ?: null, $cust ?: null, $sup ?: null];
                }
            }
            $date = max($want['date'] ?? '1900-01-01', self::firstOpenDate(), $existing->max(fn ($e) => $e->entry_date->toDateString()));
            $this->write(new JournalEntry(['source_key' => $key, 'is_adjustment' => true]), $date,
                'Change to ' . ($want['description'] ?? $existing->first()->description) . ' after its month was closed', $want['url'] ?? $existing->first()->source_url, $delta);

            return true;
        });
    }

    /** Write an entry's header and lines; lines must balance. */
    public function write(JournalEntry $entry, string $date, string $description, ?string $url, array $lines, ?int $userId = null): JournalEntry
    {
        $lines = array_values(array_filter($lines, fn ($l) => abs((float) $l[1]) >= 0.005 || abs((float) $l[2]) >= 0.005));
        $dr = round(array_sum(array_column($lines, 1)), 2);
        $cr = round(array_sum(array_column($lines, 2)), 2);
        if (abs($dr - $cr) >= 0.01) {
            throw new \RuntimeException("Journal for {$description} does not balance: debits {$dr}, credits {$cr}.");
        }
        $entry->fill(['entry_date' => $date, 'description' => mb_substr($description, 0, 255), 'source_url' => $url]);
        if (! $entry->exists) {
            $entry->number = Sequence::next('journal_entries', 'number', 'JE', (int) substr($date, 0, 4));
            $entry->created_by = $entry->created_by ?? $userId;
        }
        $entry->save();
        $entry->lines()->delete();
        foreach ($lines as [$acc, $d, $c, $memo, $ent, $cust, $sup]) {
            $entry->lines()->create(['ledger_account_id' => $acc, 'debit' => round((float) $d, 2), 'credit' => round((float) $c, 2), 'memo' => $memo,
                'enterprise' => $ent, 'customer_id' => $cust, 'supplier_id' => $sup]);
        }

        return $entry;
    }

    /** @return array<string, float> "account|enterprise|customer|supplier" => debit − credit */
    private function net(array $lines): array
    {
        $out = [];
        foreach ($lines as [$acc, $d, $c, $memo, $ent, $cust, $sup]) {
            $k = $acc . '|' . ($ent ?? '') . '|' . ($cust ?? '') . '|' . ($sup ?? '');
            $out[$k] = round(($out[$k] ?? 0) + (float) $d - (float) $c, 2);
        }

        return array_filter($out, fn ($v) => abs($v) >= 0.005);
    }

    private function sameNet(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }
        foreach ($a as $k => $v) {
            if (! isset($b[$k]) || abs($b[$k] - $v) >= 0.005) {
                return false;
            }
        }

        return true;
    }

    // ------------------------------------------------------------------ what each record should post

    public function desired(string $type, Model $m): ?array
    {
        $k = fn (string $key) => LedgerAccount::key($key)->id;

        switch ($type) {
            case 'sale':
                /** @var Sale $m */
                if ((float) $m->total <= 0) {
                    return null;
                }

                return ['date' => $m->sale_date->toDateString(), 'description' => 'Egg invoice ' . $m->invoice_number . ($m->customer ? ' – ' . $m->customer->name : ''),
                    'url' => route('sales.show', $m), 'lines' => [
                        [$k('receivables'), (float) $m->total, 0, $m->invoice_number, 'poultry', $m->customer_id, null],
                        [$k('sales_eggs'), 0, (float) $m->total, $m->quantity_label ?? null, 'poultry', null, null],
                    ]];

            case 'sale_payment':
                /** @var SalePayment $m */
                $sale = $m->sale;

                return ['date' => $m->paid_on->toDateString(), 'description' => 'Payment for ' . $sale->invoice_number . ($sale->customer ? ' – ' . $sale->customer->name : ''),
                    'url' => route('sales.show', $sale), 'lines' => [
                        [LedgerAccount::forMethod($m->method)->id, (float) $m->amount, 0, $m->method_label . ($m->reference ? ' ' . $m->reference : ''), null, null, null],
                        [$k('receivables'), 0, (float) $m->amount, $sale->invoice_number, 'poultry', $sale->customer_id, null],
                    ]];

            case 'order':
                /** @var Order $m */
                if (! $m->invoice_number || $m->status === 'cancelled' || $m->total <= 0) {
                    return null;
                }
                $m->loadMissing('lines.product', 'customer');
                $lines = [[$k('receivables'), $m->total, 0, $m->invoice_number, null, $m->customer_id, null]];
                foreach ($m->lines->groupBy(fn ($l) => $this->productSales($l->product->category)) as $acc => $group) {
                    $ent = $this->productEnterprise($group->first()->product->category);
                    $lines[] = [$k($acc), 0, round($group->sum('line_total'), 2), $group->map(fn ($l) => $l->product->name)->unique()->implode(', '), $ent, null, null];
                }
                if ($m->delivery_fee > 0) {
                    $lines[] = [$k('delivery_income'), 0, $m->delivery_fee, 'Delivery', null, null, null];
                }
                $credits = array_sum(array_column($lines, 2));
                if ($credits - $m->total > 0.004) {   // discount (or a total floored at zero)
                    $lines[] = [$k('discounts'), round($credits - $m->total, 2), 0, 'Discount', null, null, null];
                }

                return ['date' => $m->invoiced_on->toDateString(), 'description' => 'Invoice ' . $m->invoice_number . ' (' . $m->order_number . ') – ' . $m->customer->name,
                    'url' => route('orders.show', $m), 'lines' => $lines];

            case 'order_payment':
                /** @var OrderPayment $m */
                $o = $m->order;

                return ['date' => $m->paid_on->toDateString(), 'description' => 'Payment for ' . $o->invoice_number . ' – ' . $o->customer->name, 'url' => route('orders.show', $o),
                    'lines' => [
                        [LedgerAccount::forMethod($m->method)->id, $m->amount, 0, $m->method_label . ($m->reference ? ' ' . $m->reference : ''), null, null, null],
                        [$k('receivables'), 0, $m->amount, $o->invoice_number, null, $o->customer_id, null],
                    ]];

            case 'expense':
                /** @var Expense $m */
                $amount = round((float) $m->amount, 2);
                if (abs($amount) < 0.005) {
                    return null;
                }
                [$creditAcc, $sup, $how] = $this->expenseCredit($m);
                $exp = [$k('expense_' . $m->category), max($amount, 0), max(-$amount, 0), $m->description, $m->enterprise ?: 'general', null, null];
                $cr = [$creditAcc, max(-$amount, 0), max($amount, 0), $how, null, null, $sup];

                return ['date' => $m->expense_date->toDateString(), 'description' => ($m->description ?: $m->category_label) . ($m->vendor ? ' – ' . $m->vendor : ''),
                    'url' => route('expenses.index', ['from' => $m->expense_date->toDateString(), 'to' => $m->expense_date->toDateString()]), 'lines' => [$exp, $cr]];

            case 'grn_line':
                /** @var GoodsReceiptLine $m */
                $m->loadMissing('item', 'receipt.supplier');
                $value = round($m->quantity * $m->unit_cost, 2);
                if (! $m->item || $m->item->is_feed || $value <= 0) {
                    return null;
                }

                return ['date' => $m->receipt->received_on->toDateString(), 'description' => $m->receipt->grn_number . ' – ' . $m->description . ' from ' . $m->receipt->supplier->name,
                    'url' => route('purchases.receipts.show', $m->receipt), 'lines' => [
                        [$k('inventory'), $value, 0, $m->description, $m->item->enterprise, null, null],
                        [$k('grni'), 0, $value, $m->receipt->grn_number, null, null, $m->receipt->supplier_id],
                    ]];

            case 'store_move':
                /** @var StoreMovement $m */
                $value = round($m->quantity * $m->unit_cost, 2);
                if ($m->type !== 'adjusted' || $m->quantity <= 0 || $value <= 0) {
                    return null;
                }
                $m->loadMissing('item');

                return ['date' => $m->moved_on->toDateString(), 'description' => 'Stock count surplus – ' . $m->item->name, 'url' => route('store.show', $m->item), 'lines' => [
                    [$k('inventory'), $value, 0, $m->reason, $m->item->enterprise, null, null],
                    [$k('stock_gains'), 0, $value, $m->reason, $m->item->enterprise, null, null],
                ]];

            case 'bill':
                /** @var SupplierBill $m */
                if ($m->status !== 'posted') {
                    return null;
                }
                $stock = round((float) $m->lines()->whereNotNull('store_item_id')->sum('amount'), 2);
                if ($stock <= 0) {
                    return null;
                }

                return ['date' => $m->bill_date->toDateString(), 'description' => 'Bill ' . $m->bill_number . ($m->supplier_invoice_no ? ' (' . $m->supplier_invoice_no . ')' : '') . ' – ' . $m->supplier->name,
                    'url' => route('purchases.bills.show', $m), 'lines' => [
                        [$k('grni'), $stock, 0, 'Store goods billed', null, null, $m->supplier_id],
                        [$k('payables'), 0, $stock, $m->bill_number, null, null, $m->supplier_id],
                    ]];

            case 'supplier_payment':
                /** @var SupplierPayment $m */
                $m->loadMissing('bill', 'supplier');

                return ['date' => $m->paid_on->toDateString(), 'description' => ($m->bill ? 'Payment for ' . $m->bill->bill_number : 'Advance') . ' – ' . $m->supplier->name,
                    'url' => $m->bill ? route('purchases.bills.show', $m->bill) : route('suppliers.show', $m->supplier), 'lines' => [
                        [$k($m->bill ? 'payables' : 'supplier_advances'), $m->amount, 0, $m->voucher_number, null, null, $m->supplier_id],
                        [LedgerAccount::forMethod($m->method)->id, 0, $m->amount, $m->method_label . ($m->reference ? ' ' . $m->reference : ''), null, null, null],
                    ]];

            case 'equipment':
                /** @var \App\Models\Equipment $m */
                if (! $m->capitalised || $m->cost <= 0 || ! $m->bought_on) {
                    return null;
                }
                $credit = match ($m->funding) {
                    'paid' => [$m->paid_from_account_id ?: $k('cash'), null, 'Paid'],
                    'payable' => [$k('payables'), $m->supplier_id, 'Owed to supplier'],
                    default => [$k('opening'), null, 'Owned before the books started'],
                };

                return ['date' => $m->bought_on->toDateString(), 'description' => 'Equipment: ' . $m->label(), 'url' => route('equipment.show', $m), 'lines' => [
                    [$k('fixed_assets'), $m->cost, 0, $m->label(), $m->enterprise, null, null],
                    [$credit[0], 0, $m->cost, $credit[2], null, null, $credit[1]],
                ]];

            case 'claim':
                /** @var \App\Models\InsuranceClaim $m */
                if ($m->status !== 'paid' || ! $m->amount_paid || ! $m->paid_on) {
                    return null;
                }
                $m->loadMissing('policy');

                return ['date' => $m->paid_on->toDateString(), 'description' => 'Insurance claim ' . $m->number . ' paid – ' . $m->policy->insurer, 'url' => route('risk.claim', $m), 'lines' => [
                    [$m->paid_into_account_id ?: $k('bank'), $m->amount_paid, 0, $m->reference, null, null, null],
                    [$k('other_income'), 0, $m->amount_paid, $m->number, null, null, null],
                ]];

            case 'depreciation':
                /** @var \App\Models\EquipmentDepreciation $m */
                $m->loadMissing('equipment');
                if ($m->amount <= 0) {
                    return null;
                }

                return ['date' => $m->month_end->toDateString(), 'description' => 'Depreciation ' . $m->month_end->format('M Y') . ' – ' . $m->equipment->label(), 'url' => route('equipment.show', $m->equipment), 'lines' => [
                    [$k('expense_depreciation'), $m->amount, 0, $m->equipment->label(), $m->equipment->enterprise, null, null],
                    [$k('accum_depreciation'), 0, $m->amount, $m->equipment->label(), $m->equipment->enterprise, null, null],
                ]];
        }

        return null;
    }

    /** Where an expense was paid from. @return array{0: int, 1: ?int, 2: string} account id, supplier id, memo */
    private function expenseCredit(Expense $e): array
    {
        if (StoreMovement::where('expense_id', $e->id)->exists()) {
            return [LedgerAccount::key('inventory')->id, null, 'From the input store'];
        }
        if ($e->supplier_bill_id && ($bill = SupplierBill::find($e->supplier_bill_id))) {
            return [LedgerAccount::key('payables')->id, $bill->supplier_id, $bill->bill_number];
        }
        $feed = FeedPurchase::where('expense_id', $e->id)->first();
        if ($feed?->goods_receipt_line_id) {
            $gl = GoodsReceiptLine::with('receipt')->find($feed->goods_receipt_line_id);

            return [LedgerAccount::key('grni')->id, $gl?->receipt?->supplier_id, $gl?->receipt?->grn_number ?? 'Feed received'];
        }
        $acc = $e->paid_from_account_id ? LedgerAccount::find($e->paid_from_account_id) : null;
        $acc = $acc ?? LedgerAccount::key('cash');

        return [$acc->id, null, 'Paid from ' . $acc->name];
    }

    private function productSales(?string $category): string
    {
        return match ($category) { 'eggs' => 'sales_eggs', 'crop' => 'sales_crops', default => 'sales_other' };
    }

    private function productEnterprise(?string $category): string
    {
        return match ($category) { 'eggs', 'byproduct' => 'poultry', 'crop' => 'crops', 'livestock', 'fish' => 'livestock', default => 'general' };
    }
}
