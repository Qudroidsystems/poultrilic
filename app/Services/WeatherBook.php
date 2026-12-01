<?php

namespace App\Services;

use App\Models\CropSeason;
use App\Models\User;
use App\Models\WeatherDay;
use App\Models\WeatherHour;
use App\Services\Weather\OpenMeteoProvider;
use App\Services\Weather\OpenWeatherProvider;
use App\Services\Weather\WeatherProvider;
use App\Support\FarmSettings;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Weather forecasts for the farm and simple, rule-based advice (thresholds set in Prices & Costs): heat stress for the birds,
 * heavy rain, spraying windows, harmattan dryness and dry spells while crops are in the ground. Predictions from the farm's own
 * history come later (C8), once a season of records exists.
 */
class WeatherBook
{
    public function provider(): WeatherProvider
    {
        $c = config('poultrilic.weather');

        return ($c['provider'] ?? 'open-meteo') === 'openweather' && ! empty($c['key']) ? new OpenWeatherProvider($c['key']) : new OpenMeteoProvider($c['key'] ?? null);
    }

    /** @return array{0: float, 1: float}|null */
    public function location(): ?array
    {
        $lat = FarmSettings::text('farm_latitude');
        $lon = FarmSettings::text('farm_longitude');

        return is_numeric($lat) && is_numeric($lon) ? [(float) $lat, (float) $lon] : null;
    }

    public function fetch(): int
    {
        if (! $loc = $this->location()) {
            throw ValidationException::withMessages(['weather' => 'Set the farm\'s latitude and longitude in Prices & Costs › Business details first.']);
        }
        $p = $this->provider();
        $f = $p->forecast($loc[0], $loc[1], config('poultrilic.timezone'));
        DB::transaction(function () use ($f, $p) {
            foreach ($f['days'] as $d) {
                WeatherDay::updateOrCreate(['farm_id' => 1, 'day' => $d['day'], 'kind' => 'forecast'], $d + ['source' => $p->name()]);
            }
            if ($f['hours']) {
                WeatherHour::where('at', '>=', $f['hours'][0]['at'])->delete();
                foreach ($f['hours'] as $h) {
                    WeatherHour::create($h);
                }
            }
        });

        return count($f['days']);
    }

    public function observe(array $d, User $user): WeatherDay
    {
        return WeatherDay::updateOrCreate(['farm_id' => 1, 'day' => $d['day'], 'kind' => 'observed'],
            ['source' => 'farm', 't_max' => $d['t_max'] ?? null, 't_min' => $d['t_min'] ?? null, 'rain_mm' => $d['rain_mm'] ?? null, 'notes' => $d['notes'] ?? null, 'recorded_by' => $user->id]);
    }

    public function forecast(): Collection
    {
        return WeatherDay::where('kind', 'forecast')->whereDate('day', '>=', DiaryRecorder::today())->orderBy('day')->limit(7)->get();
    }

    /** Advice per day from the forecast. @return array<int, array{level: string, title: string, message: string, day: Carbon}> */
    public function advice(): array
    {
        $heat = (float) FarmSettings::get('heat_stress_c');
        $rain = (float) FarmSettings::get('heavy_rain_mm');
        $wind = (float) FarmSettings::get('spray_wind_kmh');
        $out = [];
        foreach ($this->forecast() as $d) {
            if ($d->t_max !== null && $d->t_max >= $heat) {
                $out[] = ['level' => $d->t_max >= $heat + 3 ? 'danger' : 'warning', 'day' => $d->day, 'title' => 'Hot: ' . round($d->t_max) . ' °C',
                    'message' => 'Heat stress for the birds: plenty of cool, clean water (shade the tanks and pipes), open the sides and run fans, feed early morning and evening, don\'t move or handle birds in the afternoon, collect eggs more often.'];
            }
            if ($d->rain_mm !== null && $d->rain_mm >= $rain) {
                $out[] = ['level' => 'warning', 'day' => $d->day, 'title' => 'Heavy rain: ' . round($d->rain_mm) . ' mm',
                    'message' => 'Don\'t spray or apply fertiliser before it; clear drains around the houses and fields; keep litter and feed dry; refresh footbaths after.'];
            }
            if ($d->wind_kmh !== null && $d->wind_kmh >= $wind * 2) {
                $out[] = ['level' => 'info', 'day' => $d->day, 'title' => 'Strong wind: ' . round($d->wind_kmh) . ' km/h', 'message' => 'Check roofs, nets and stakes; no spraying.'];
            }
            if ($d->humidity !== null && $d->humidity < 40) {
                $out[] = ['level' => 'info', 'day' => $d->day, 'title' => 'Dry air: ' . $d->humidity . '% humidity',
                    'message' => 'Harmattan-like conditions: dust and respiratory problems in birds (dampen dusty areas), crops and nursery need more water.'];
            }
        }
        // Dry spell with crops in the ground: rain in the last 10 days (farm gauge, else forecast records) and the next 3
        if (CropSeason::where('closed', false)->exists()) {
            $t = Carbon::parse(DiaryRecorder::today());
            $past = WeatherDay::whereDate('day', '>=', $t->copy()->subDays(10)->toDateString())->whereDate('day', '<', $t->toDateString())->get()->groupBy(fn ($w) => $w->day->toDateString())
                ->map(fn ($g) => ($g->firstWhere('kind', 'observed') ?? $g->first())->rain_mm ?? 0);
            $next = $this->forecast()->take(3)->sum('rain_mm');
            if ($past->count() >= 7 && $past->sum() < 3 && $next < 3) {
                $out[] = ['level' => 'warning', 'day' => $t, 'title' => 'Dry spell', 'message' => 'Under 3 mm of rain in the last 10 days and little expected: check soil moisture and irrigate the crops.'];
            }
        }

        return $out;
    }

    /** Daylight hours in the next 48 that suit spraying: wind below the limit and no rain in that hour or the 4 after. */
    public function sprayWindows(): array
    {
        $wind = (float) FarmSettings::get('spray_wind_kmh');
        $now = now()->timezone(config('poultrilic.timezone'))->format('Y-m-d H:00:00');
        $hours = WeatherHour::where('at', '>=', $now)->orderBy('at')->limit(48)->get()->values();
        $windows = [];
        $cur = null;
        foreach ($hours as $i => $h) {
            $hr = (int) $h->at->format('G');
            $rainSoon = (float) $hours->slice($i, 5)->sum('rain_mm');
            $ok = $hr >= 6 && $hr < 18 && $h->wind_kmh !== null && $h->wind_kmh < $wind && $rainSoon < 0.2 && ($h->temp === null || $h->temp < 32);
            if ($ok) {
                $cur ??= ['from' => $h->at, 'to' => $h->at, 'max_wind' => 0];
                $cur['to'] = $h->at->copy()->addHour();
                $cur['max_wind'] = max($cur['max_wind'], $h->wind_kmh);
            } elseif ($cur) {
                $windows[] = $cur;
                $cur = null;
            }
        }
        if ($cur) {
            $windows[] = $cur;
        }

        return array_values(array_filter($windows, fn ($w) => $w['from']->diffInHours($w['to']) >= 2));
    }

    public function rainfall(): array
    {
        $t = Carbon::parse(DiaryRecorder::today());
        $sum = fn ($from, $to) => (float) WeatherDay::where('kind', 'observed')->whereDate('day', '>=', $from)->whereDate('day', '<=', $to)->sum('rain_mm');

        return ['this_month' => $sum($t->copy()->startOfMonth()->toDateString(), $t->toDateString()),
            'last_month' => $sum($t->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $t->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()),
            'year' => $sum($t->copy()->startOfYear()->toDateString(), $t->toDateString())];
    }

    public function alerts(): iterable
    {
        $soon = Carbon::parse(DiaryRecorder::today())->addDay();
        foreach ($this->advice() as $a) {
            if ($a['day']->lte($soon) && $a['level'] !== 'info') {
                yield ['key' => 'weather:' . md5($a['title']) . ':' . $a['day']->format('Ymd'), 'module' => 'weather', 'level' => $a['level'],
                    'title' => ($a['day']->isSameDay(Carbon::parse(DiaryRecorder::today())) ? 'Today' : 'Tomorrow') . ' – ' . $a['title'], 'message' => $a['message'], 'url' => route('weather.index'), 'permission' => null];
            }
        }
    }
}
