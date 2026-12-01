<?php

namespace App\Services\Weather;

use Illuminate\Support\Facades\Http;

/** Open-Meteo (https://open-meteo.com). Free tier is non-commercial; with a key it uses the customer API. */
class OpenMeteoProvider implements WeatherProvider
{
    public function __construct(private ?string $key = null)
    {
    }

    public function name(): string
    {
        return 'open-meteo';
    }

    public function forecast(float $lat, float $lon, string $timezone): array
    {
        $url = $this->key ? 'https://customer-api.open-meteo.com/v1/forecast' : 'https://api.open-meteo.com/v1/forecast';
        $r = Http::timeout(20)->retry(2, 500)->get($url, array_filter([
            'latitude' => $lat, 'longitude' => $lon, 'timezone' => $timezone, 'forecast_days' => 7, 'wind_speed_unit' => 'kmh', 'apikey' => $this->key,
            'daily' => 'temperature_2m_max,temperature_2m_min,precipitation_sum,precipitation_probability_max,wind_speed_10m_max,relative_humidity_2m_mean',
            'hourly' => 'temperature_2m,precipitation,wind_speed_10m',
        ]))->throw()->json();
        $d = $r['daily'] ?? [];
        $days = [];
        foreach ($d['time'] ?? [] as $i => $day) {
            $days[] = ['day' => $day, 't_max' => $d['temperature_2m_max'][$i] ?? null, 't_min' => $d['temperature_2m_min'][$i] ?? null, 'rain_mm' => $d['precipitation_sum'][$i] ?? null,
                'rain_chance' => $d['precipitation_probability_max'][$i] ?? null, 'wind_kmh' => $d['wind_speed_10m_max'][$i] ?? null,
                'humidity' => isset($d['relative_humidity_2m_mean'][$i]) ? (int) round($d['relative_humidity_2m_mean'][$i]) : null];
        }
        $h = $r['hourly'] ?? [];
        $hours = [];
        foreach (array_slice($h['time'] ?? [], 0, 72) as $i => $at) {
            $hours[] = ['at' => str_replace('T', ' ', $at) . (strlen($at) === 16 ? ':00' : ''), 'temp' => $h['temperature_2m'][$i] ?? null, 'rain_mm' => $h['precipitation'][$i] ?? null, 'wind_kmh' => $h['wind_speed_10m'][$i] ?? null];
        }

        return ['days' => $days, 'hours' => $hours];
    }
}
