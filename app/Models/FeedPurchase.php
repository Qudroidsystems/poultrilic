<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeedPurchase extends Model
{
    protected $fillable = ['feed_type_id', 'purchase_date', 'bags', 'cost_per_bag', 'vendor', 'notes', 'expense_id', 'goods_receipt_line_id', 'created_by'];

    protected $casts = [
        'purchase_date' => 'date:Y-m-d',
        'bags' => 'decimal:2',
        'cost_per_bag' => 'decimal:2',
    ];

    public function feedType()
    {
        return $this->belongsTo(FeedType::class);
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function getTotalCostAttribute(): float
    {
        return round((float) $this->bags * (float) $this->cost_per_bag, 2);
    }

    public function getIsOpeningStockAttribute(): bool
    {
        return (float) $this->cost_per_bag === 0.0;
    }

    /**
     * Keep one feed expense in step with the purchase so the Expenses page and
     * the dashboard (in recorded-expense mode) include what was spent on feed.
     * Opening stock (no cost) has no expense.
     */
    public function syncExpense(): void
    {
        $total = $this->total_cost;

        if ($total <= 0) {
            if ($this->expense_id) {
                $this->expense()->delete();
                $this->update(['expense_id' => null]);
            }

            return;
        }

        $attributes = [
            'expense_date' => $this->purchase_date->toDateString(),
            'category' => 'feed',
            'amount' => $total,
            'vendor' => $this->vendor,
            'enterprise' => 'poultry',
            'description' => 'Feed purchase: ' . rtrim(rtrim(number_format((float) $this->bags, 2, '.', ''), '0'), '.') . ' bags',
        ];

        if ($this->expense_id && $expense = Expense::find($this->expense_id)) {
            $expense->update($attributes);

            return;
        }

        $expense = Expense::create($attributes + ['created_by' => $this->created_by]);
        $this->update(['expense_id' => $expense->id]);
    }
}
