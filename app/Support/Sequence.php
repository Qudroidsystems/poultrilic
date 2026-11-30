<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Numbers like PO-2026-0001: one running sequence per prefix and year. */
class Sequence
{
    public static function next(string $table, string $column, string $prefix, int $year): string
    {
        $p = "$prefix-$year-";
        $last = DB::table($table)->where($column, 'like', $p . '%')->max($column);

        return $p . str_pad((string) (($last ? (int) substr($last, strlen($p)) : 0) + 1), 4, '0', STR_PAD_LEFT);
    }
}
