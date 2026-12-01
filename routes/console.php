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

Artisan::command('alerts:digest', function () {
    $center = app(\App\Services\AlertCenter::class);
    $center->all(true);
    $sent = 0;
    foreach (\App\Models\User::whereIn('alert_digest', ['danger', 'all'])->whereNotNull('email')->get() as $u) {
        $list = $center->forUser($u)->when($u->alert_digest === 'danger', fn ($c) => $c->where('level', 'danger'))->values();
        if ($list->isEmpty()) {
            continue;
        }
        \Illuminate\Support\Facades\Mail::send('emails.alert-digest', ['alerts' => $list, 'farm' => \App\Support\FarmSettings::text('farm_name'), 'date' => now()->timezone(config('poultrilic.timezone'))->format('l j F Y')],
            fn ($m) => $m->to($u->email)->subject(\App\Support\FarmSettings::text('farm_name') . ': ' . $list->count() . ' thing' . ($list->count() === 1 ? '' : 's') . ' need attention'));
        $sent++;
    }
    $this->info("{$sent} digest(s) sent.");
})->purpose('Email each person who asked for it the alerts that need attention');
\Illuminate\Support\Facades\Schedule::command('alerts:digest')->dailyAt('06:00')->timezone(config('poultrilic.timezone', 'Africa/Lagos'));

Artisan::command('weather:fetch', function () {
    try {
        $n = app(\App\Services\WeatherBook::class)->fetch();
        $this->info("Forecast updated ({$n} days).");
    } catch (\Throwable $e) {
        $this->warn('Weather not updated: ' . $e->getMessage());
    }
})->purpose('Fetch the weather forecast for the farm');
\Illuminate\Support\Facades\Schedule::command('weather:fetch')->everyThreeHours()->timezone(config('poultrilic.timezone', 'Africa/Lagos'));
