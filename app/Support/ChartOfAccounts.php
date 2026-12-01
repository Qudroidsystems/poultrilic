<?php

namespace App\Support;

use App\Models\Expense;
use App\Models\LedgerAccount;

/** The farm's starting chart of accounts. Codes follow the usual 1 assets, 2 liabilities, 3 equity, 4 income, 5 expenses. */
class ChartOfAccounts
{
    public const BASE = [
        // code, name, type, system key, is money, payment methods, description
        ['1000', 'Cash on hand', 'asset', 'cash', true, ['cash', 'other'], 'Cash kept at the farm office'],
        ['1010', 'Bank – main account', 'asset', 'bank', true, ['transfer', 'pos'], 'Transfers and POS payments land here'],
        ['1100', 'Customers owe us (receivables)', 'asset', 'receivables', false, null, 'Unpaid egg and produce invoices'],
        ['1200', 'Input store (stock at cost)', 'asset', 'inventory', false, null, 'Seeds, fertiliser, chemicals, drugs, packaging and other store stock'],
        ['1300', 'Advances paid to suppliers', 'asset', 'supplier_advances', false, null, 'Paid before the supplier\'s bill'],
        ['1500', 'Equipment and buildings', 'asset', 'fixed_assets', false, null, 'Equipment in the equipment register posts here; buildings by journal'],
        ['1590', 'Accumulated depreciation', 'asset', 'accum_depreciation', false, null, 'Shown as a minus against equipment and buildings'],
        ['2000', 'Suppliers we owe (payables)', 'liability', 'payables', false, null, 'Posted supplier bills not yet paid'],
        ['2010', 'Goods received, bill not yet in', 'liability', 'grni', false, null, 'Clears when the supplier\'s bill is posted'],
        ['2100', 'Loans', 'liability', null, false, null, 'Bank and other loans'],
        ['3000', 'Owner\'s capital', 'equity', 'capital', false, null, 'Money put into the farm by the owner'],
        ['3100', 'Retained profit', 'equity', 'retained', false, null, 'Profits of earlier years kept in the farm'],
        ['3200', 'Owner\'s drawings', 'equity', 'drawings', false, null, 'Money taken out by the owner'],
        ['3900', 'Opening balances', 'equity', 'opening', false, null, 'Balancing figure for opening balances; move to capital when agreed'],
        ['4000', 'Egg sales', 'income', 'sales_eggs', false, null, null],
        ['4010', 'Crop sales', 'income', 'sales_crops', false, null, null],
        ['4020', 'Other produce sales', 'income', 'sales_other', false, null, 'Manure, birds, livestock and other produce'],
        ['4050', 'Delivery charges received', 'income', 'delivery_income', false, null, null],
        ['4060', 'Discounts given', 'income', 'discounts', false, null, 'Reduces sales'],
        ['4090', 'Other income', 'income', 'other_income', false, null, null],
        ['4095', 'Stock count gains', 'income', 'stock_gains', false, null, 'Extra stock found at a count'],
    ];

    /** Expense accounts follow the expense categories, 5000 onwards in the same order. */
    public static function expenseRows(): array
    {
        $rows = [];
        $n = 5000;
        foreach (Expense::CATEGORIES as $key => $label) {
            $rows[] = [(string) $n, $label, 'expense', 'expense_' . $key, false, null, null];
            $n += 10;
        }

        return $rows;
    }

    /** Create any missing standard accounts; existing ones (and their edits) are left alone. */
    public static function seed(int $farmId = 1): void
    {
        foreach (array_merge(self::BASE, self::expenseRows()) as [$code, $name, $type, $key, $money, $methods, $desc]) {
            $exists = LedgerAccount::where('farm_id', $farmId)->where(fn ($q) => $q->where('code', $code)->when($key, fn ($w) => $w->orWhere('system_key', $key)))->exists();
            if (! $exists) {
                LedgerAccount::create(['farm_id' => $farmId, 'code' => $code, 'name' => $name, 'type' => $type, 'system_key' => $key,
                    'is_money' => $money, 'methods' => $methods, 'description' => $desc]);
            }
        }
    }
}
