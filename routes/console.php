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
