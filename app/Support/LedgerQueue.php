<?php

namespace App\Support;

use App\Services\Ledger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Collects the records changed during a request and posts their journals once the database transaction commits.
 * Posting problems are logged and never stop the farm work being saved; "Re-check postings" (or the nightly
 * ledger:sync) catches anything missed.
 */
class LedgerQueue
{
    private static array $keys = [];
    private static array $pending = [];
    private static bool $scheduled = false;
    private static ?bool $enabled = null;
    public static bool $paused = false;

    public static function register(): void
    {
        $touch = fn (Model $m) => self::touch(Ledger::keyFor($m));
        foreach (Ledger::SOURCES as $class) {
            $class::saved($touch);
            $class::deleted($touch);
        }
        // Records whose journal depends on another record
        \App\Models\StoreMovement::saved(fn ($m) => $m->expense_id ? self::touch('expense:' . $m->expense_id) : null);
        \App\Models\FeedPurchase::saved(fn ($m) => $m->expense_id ? self::touch('expense:' . $m->expense_id) : null);
        \App\Models\SupplierBill::saved(fn ($b) => \App\Models\Expense::where('supplier_bill_id', $b->id)->pluck('id')->each(fn ($id) => self::touch('expense:' . $id)));
        \App\Models\OrderLine::saved(fn ($l) => self::touch('order:' . $l->order_id));
        // Child rows removed by the database (cascade) fire no events of their own: note them before, re-post after
        $children = [
            \App\Models\Sale::class => fn ($m) => $m->payments()->pluck('id')->map(fn ($id) => 'sale_payment:' . $id),
            \App\Models\Order::class => fn ($m) => $m->payments()->pluck('id')->map(fn ($id) => 'order_payment:' . $id),
            \App\Models\GoodsReceipt::class => fn ($m) => $m->lines()->pluck('id')->map(fn ($id) => 'grn_line:' . $id),
        ];
        foreach ($children as $class => $keys) {
            $class::deleting(function ($m) use ($keys) {
                self::$pending[spl_object_id($m)] = $keys($m)->all();
            });
            $class::deleted(function ($m) {
                foreach (self::$pending[spl_object_id($m)] ?? [] as $k) {
                    self::touch($k);
                }
                unset(self::$pending[spl_object_id($m)]);
            });
        }
    }

    public static function touch(?string $key): void
    {
        if (! $key || self::$paused || ! self::enabled()) {
            return;
        }
        self::$keys[$key] = true;
        if (! self::$scheduled) {
            self::$scheduled = true;
            DB::afterCommit(fn () => self::flush());
        }
    }

    public static function flush(): void
    {
        self::$scheduled = false;
        $ledger = app(Ledger::class);
        while (self::$keys) {
            $key = array_key_first(self::$keys);
            unset(self::$keys[$key]);
            try {
                $ledger->syncKey($key);
            } catch (\Throwable $e) {
                if (app()->environment('testing')) {
                    self::$keys = [];
                    throw $e;
                }
                report($e);
            }
        }
    }

    private static function enabled(): bool
    {
        if (self::$enabled === null) {
            try {
                self::$enabled = Schema::hasTable('journal_entries');
            } catch (\Throwable $e) {
                self::$enabled = false;
            }
        }

        return self::$enabled;
    }

    public static function reset(): void
    {
        self::$keys = [];
        self::$scheduled = false;
        self::$enabled = null;
        \App\Models\LedgerAccount::flush();
    }
}
