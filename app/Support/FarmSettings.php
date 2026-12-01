<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Farm-wide prices and costs, editable from the Settings page.
 *
 * Values live in the `settings` table; anything not stored falls back to DEFAULTS
 * (the numbers that used to be hardcoded in DashboardController). If the table
 * does not exist yet (migration not run) the defaults are used, so the app keeps working.
 */
class FarmSettings
{
    private const CACHE_KEY = 'farm_settings';

    public const DEFAULTS = [
        'egg_price'             => 250,    // ₦ per egg
        'feed_cost_per_bag'     => 15000,  // ₦ per bag
        'bird_cost'             => 2000,   // ₦ per bird (point-of-lay purchase cost)
        'drug_cost_per_day'     => 5000,   // ₦ per day on which drugs were given
        'daily_labor_cost'      => 10000,  // ₦ per day
        'bag_weight_kg'         => 50,     // kg per feed bag
        'feed_reorder_days'     => 7,      // warn when feed on hand covers this many days or fewer
        'use_recorded_expenses' => 0,      // 1 = dashboard uses recorded expenses instead of the estimates above
        'plot_size_m2'          => 464.5152, // one "plot" of land in m² (50 × 100 ft); change to the local size
        'scorecard_block_share' => 50,       // flag a variety when one block gives more than this % of its marketable kg
        'scorecard_sale_share'  => 40,       // flag a variety when one sale gives more than this % of its revenue
        'po_approval_limit'     => 200000,   // purchase orders above this need someone with "Approve purchases"
        'biosecurity_contact_hours' => 72,   // visitors who touched other poultry within this many hours stay out of bird areas
        'competency_rule'       => 2,        // high-risk work by untrained staff: 2 refuse, 1 flag for the supervisor, 0 off
        'heat_stress_c'         => 32,       // daily maximum (°C) from which birds need heat-stress care
        'spray_wind_kmh'        => 15,       // no spraying when wind is at or above this
        'heavy_rain_mm'         => 20,       // a day with this much rain or more
    ];

    /** Human labels, units and validation used by the settings page. */
    public const FIELDS = [
        'egg_price'             => ['label' => 'Egg price', 'unit' => '₦ per egg'],
        'feed_cost_per_bag'     => ['label' => 'Feed cost', 'unit' => '₦ per bag'],
        'bag_weight_kg'         => ['label' => 'Feed bag weight', 'unit' => 'kg'],
        'feed_reorder_days'     => ['label' => 'Feed reorder warning', 'unit' => 'days of feed left'],
        'bird_cost'             => ['label' => 'Cost per bird', 'unit' => '₦ per bird'],
        'drug_cost_per_day'     => ['label' => 'Drug cost', 'unit' => '₦ per day drugs are given'],
        'daily_labor_cost'      => ['label' => 'Labor cost', 'unit' => '₦ per day'],
        'plot_size_m2'          => ['label' => 'Size of one plot of land', 'unit' => 'm² (50 × 100 ft = 464.5 m²)'],
        'scorecard_block_share' => ['label' => 'Trial check: one block gives more than', 'unit' => '% of a variety\'s marketable kg'],
        'scorecard_sale_share'  => ['label' => 'Trial check: one sale gives more than', 'unit' => '% of a variety\'s revenue'],
        'po_approval_limit'     => ['label' => 'Purchase orders need approval above', 'unit' => '₦'],
        'biosecurity_contact_hours' => ['label' => 'Visitors kept out of bird areas after contact with other poultry for', 'unit' => 'hours'],
        'competency_rule'       => ['label' => 'Spraying, vaccinating or treating by untrained staff (2 = refuse, 1 = flag for review, 0 = allow)', 'unit' => ''],
        'heat_stress_c'         => ['label' => 'Heat-stress warning from a daily maximum of', 'unit' => '°C'],
        'spray_wind_kmh'        => ['label' => 'No spraying when wind reaches', 'unit' => 'km/h'],
        'heavy_rain_mm'         => ['label' => 'Heavy-rain warning from', 'unit' => 'mm a day'],
    ];

    /** Business details printed on invoices and receipts (text, not numbers). */
    public const TEXT_FIELDS = [
        'farm_name'      => ['label' => 'Business name', 'default' => ''],
        'farm_address'   => ['label' => 'Address', 'default' => ''],
        'farm_phone'     => ['label' => 'Phone', 'default' => ''],
        'invoice_footer' => ['label' => 'Invoice footer note', 'default' => 'Thank you for your patronage.'],
        'farm_latitude'  => ['label' => 'Farm latitude (for weather, e.g. 7.25)', 'default' => ''],
        'farm_longitude' => ['label' => 'Farm longitude (for weather, e.g. 5.19)', 'default' => ''],
    ];

    private static ?array $memo = null;
    private static ?int $memoApp = null;   // app instance the memo belongs to

    public static function all(): array
    {
        $appId = spl_object_id(app());
        if (self::$memo !== null && self::$memoApp === $appId) {
            return self::$memo;
        }

        $stored = self::stored();

        $merged = self::DEFAULTS;
        foreach ($stored as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS) && $value !== null && $value !== '' && is_numeric($value)) {
                $merged[$key] = $value + 0;
            }
        }

        self::$memoApp = $appId;

        return self::$memo = $merged;
    }

    /** Raw stored key => value pairs (empty if the settings table does not exist yet). */
    private static function stored(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => Setting::pluck('value', 'key')->all());
        } catch (\Throwable $e) {
            return []; // table missing (pre-migration) or cache unavailable
        }
    }

    /** A business-detail text value; the business name falls back to config('poultrilic.farm_name') (Prime Farm). */
    public static function text(string $key): string
    {
        $value = trim((string) (self::stored()[$key] ?? ''));
        if ($value !== '') {
            return $value;
        }

        return $key === 'farm_name' ? (string) config('poultrilic.farm_name', 'Prime Farm') : (self::TEXT_FIELDS[$key]['default'] ?? '');
    }

    public static function get(string $key): float|int
    {
        return self::all()[$key] ?? self::DEFAULTS[$key];
    }

    /**
     * Persist one or more settings. Unknown keys are ignored.
     */
    public static function set(array $values): void
    {
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::DEFAULTS) && ! array_key_exists($key, self::TEXT_FIELDS)) {
                continue;
            }
            Setting::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }

        self::flush();
    }

    public static function flush(): void
    {
        self::$memo = null;
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    public static function eggPrice(): float|int          { return self::get('egg_price'); }
    public static function feedCostPerBag(): float|int    { return self::get('feed_cost_per_bag'); }
    public static function birdCost(): float|int          { return self::get('bird_cost'); }
    public static function drugCostPerDay(): float|int    { return self::get('drug_cost_per_day'); }
    public static function dailyLaborCost(): float|int    { return self::get('daily_labor_cost'); }
    public static function bagWeightKg(): float|int       { return self::get('bag_weight_kg'); }
    public static function useRecordedExpenses(): bool    { return (bool) self::get('use_recorded_expenses'); }
}
