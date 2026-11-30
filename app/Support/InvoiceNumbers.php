<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One invoice sequence for the whole farm, INV-<year>-<4 digits>, shared by egg sales and produce orders. */
class InvoiceNumbers
{
    public static function next(int $year): string
    {
        $prefix = "INV-$year-";
        $last = collect([DB::table('sales')->where('invoice_number', 'like', $prefix . '%')->max('invoice_number')]);
        if (Schema::hasTable('orders')) {
            $last->push(DB::table('orders')->where('invoice_number', 'like', $prefix . '%')->max('invoice_number'));
        }
        $n = $last->filter()->map(fn ($v) => (int) substr($v, strlen($prefix)))->max() ?? 0;

        return $prefix . str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT);
    }
}
