<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('poultry:rebuild {flock? : Flock id (all flocks when omitted)}', function (?string $flock = null) {
    if ($flock) {
        \App\Services\FlockLedger::rebuild((int) $flock);
        $this->info("Flock {$flock} recalculated.");

        return;
    }
    $n = \App\Services\FlockLedger::rebuildAll();
    $this->info("{$n} flock(s) recalculated.");
})->purpose('Recalculate birds alive, deaths, feed and egg stock to date from the daily records');

Artisan::command('orders:standing', function () {
    $made = app(\App\Services\OrderBook::class)->runStandingOrders();
    $this->info(count($made) . ' draft order(s) created from standing orders.');
})->purpose('Create the draft orders for standing orders that are due');

\Illuminate\Support\Facades\Schedule::command('orders:standing')->dailyAt('05:30')->timezone(config('poultrilic.timezone', 'Africa/Lagos'));

Artisan::command('ledger:sync', function () {
    $n = app(\App\Services\Ledger::class)->syncAll();
    \App\Models\Setting::updateOrCreate(['key' => 'ledger_built_at'], ['value' => now()->toDateTimeString()]);
    $this->info($n . ' journal entr' . ($n === 1 ? 'y' : 'ies') . ' written or brought up to date.');
})->purpose('Post or re-check the double-entry journals for every money record');

\Illuminate\Support\Facades\Schedule::command('ledger:sync')->dailyAt('02:15')->timezone(config('poultrilic.timezone', 'Africa/Lagos'));

Artisan::command('equipment:depreciate {--to=}', function () {
    $n = app(\App\Services\EquipmentBook::class)->depreciate($this->option('to'));
    $this->info("{$n} month(s) of depreciation posted.");
})->purpose('Post monthly straight-line depreciation for the equipment register');
\Illuminate\Support\Facades\Schedule::command('equipment:depreciate')->monthlyOn(1, '03:10')->timezone(config('poultrilic.timezone', 'Africa/Lagos'));
