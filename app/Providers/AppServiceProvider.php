<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Money records post their own double-entry journals.
        \App\Support\LedgerQueue::register();

        // Later modules add their own alerts to the alerts centre.
        \App\Services\AlertCenter::register(fn () => app(\App\Services\MarketBook::class)->alerts());
        \App\Services\AlertCenter::register(fn () => app(\App\Services\BudgetBook::class)->alerts());
        \App\Services\AlertCenter::register(fn () => app(\App\Services\RiskBook::class)->alerts());
        \App\Services\AlertCenter::register(fn () => app(\App\Services\WeatherBook::class)->alerts());

        // Every website page gets the website settings, the farm's name and contacts, and the page menu.
        \Illuminate\Support\Facades\View::composer('website.*', function ($view) {
            $view->with([
                'site' => \App\Services\Website\WebsiteContent::settings(),
                'farm' => \App\Services\Website\WebsiteContent::farm(),
                'menu' => \App\Services\Website\WebsiteContent::menu(),
            ]);
        });
    }
}
