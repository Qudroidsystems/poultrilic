<?php

namespace App\Services\Weather;

/** A weather forecast source. */
interface WeatherProvider
{
    /**
     * @return array{days: array<int, array{day: string, t_max: ?float, t_min: ?float, rain_mm: ?float, rain_chance: ?int, wind_kmh: ?float, humidity: ?int}>,
     *               hours: array<int, array{at: string, temp: ?float, rain_mm: ?float, wind_kmh: ?float}>}
     */
    public function forecast(float $lat, float $lon, string $timezone): array;

    public function name(): string;
}
