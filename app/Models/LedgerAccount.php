<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class LedgerAccount extends Model
{
    use BelongsToFarm;

    public const TYPES = ['asset' => 'Assets', 'liability' => 'Liabilities', 'equity' => 'Owner\'s equity', 'income' => 'Income', 'expense' => 'Expenses'];

    protected $fillable = ['farm_id', 'code', 'name', 'type', 'system_key', 'is_money', 'methods', 'active', 'description'];

    protected $casts = ['is_money' => 'boolean', 'methods' => 'array', 'active' => 'boolean'];

    private static array $byKey = [];

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }

    /** Debit-normal accounts (assets, expenses) grow with debits; the others with credits. */
    public function isDebitNormal(): bool
    {
        return in_array($this->type, ['asset', 'expense'], true);
    }

    public function label(): string
    {
        return $this->code . ' · ' . $this->name;
    }

    public static function key(string $key): self
    {
        if (! isset(self::$byKey[$key]) || ! self::$byKey[$key]->exists) {
            $acc = static::where('system_key', $key)->first();
            if (! $acc) {
                \App\Support\ChartOfAccounts::seed();
                $acc = static::where('system_key', $key)->first();
            }
            if (! $acc && str_starts_with($key, 'expense_')) {
                $acc = static::where('system_key', 'expense_other')->firstOrFail();
            }
            self::$byKey[$key] = $acc ?? throw new \RuntimeException("Ledger account '$key' is missing.");
        }

        return self::$byKey[$key];
    }

    /** The cash or bank account a payment method lands in. */
    public static function forMethod(?string $method): self
    {
        $acc = static::where('is_money', true)->where('active', true)->get()->first(fn ($a) => in_array($method, (array) $a->methods, true));

        return $acc ?? static::key($method === 'cash' ? 'cash' : 'bank');
    }

    public static function flush(): void
    {
        self::$byKey = [];
    }
}
