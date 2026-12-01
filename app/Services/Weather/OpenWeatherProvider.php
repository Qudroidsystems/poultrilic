<?php

namespace App\Services\Weather;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

/** OpenWeather 5-day / 3-hour forecast (needs an API key), summed into days. */
class OpenWeatherProvider implements WeatherProvider
{
    public function __construct(private string $key)
    {
    }

    public function name(): string
    {
        return 'openweather';
    }

    public function forecast(float $lat, float $lon, string $timezone): array
    {
        $r = Http::timeout(20)->retry(2, 500)->get('https://api.openweathermap.org/data/2.5/forecast', ['lat' => $lat, 'lon' => $lon, 'units' => 'metric', 'appid' => $this->key])->throw()->json();
        $slots = collect($r['list'] ?? [])->map(fn ($x) => ['at' => Carbon::createFromTimestamp($x['dt'], 'UTC')->timezone($timezone), 'temp' => $x['main']['temp'] ?? null,
            'rain' => (float) ($x['rain']['3h'] ?? 0), 'pop' => (float) ($x['pop'] ?? 0), 'wind' => isset($x['wind']['speed']) ? round($x['wind']['speed'] * 3.6, 1) : null, 'hum' => $x['main']['humidity'] ?? null]);
        $days = $slots->groupBy(fn ($s) => $s['at']->toDateString())->map(fn ($g, $day) => ['day' => $day, 't_max' => $g->max('temp'), 't_min' => $g->min('temp'), 'rain_mm' => round($g->sum('rain'), 1),
            'rain_chance' => (int) round($g->max('pop') * 100), 'wind_kmh' => $g->max('wind'), 'humidity' => (int) round($g->avg('hum'))])->values()->all();
        $hours = $slots->take(24)->map(fn ($s) => ['at' => $s['at']->format('Y-m-d H:i:s'), 'temp' => $s['temp'], 'rain_mm' => $s['rain'], 'wind_kmh' => $s['wind']])->all();

        return ['days' => $days, 'hours' => $hours];
    }
}
