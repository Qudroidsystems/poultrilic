<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BudgetLine extends Model
{
    protected $fillable = ['budget_id', 'ledger_account_id', 'enterprise', 'months', 'note'];

    protected $casts = ['months' => 'array'];

    public function account()
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function total(): float
    {
        return round(array_sum(array_map('floatval', $this->months ?? [])), 2);
    }
}
