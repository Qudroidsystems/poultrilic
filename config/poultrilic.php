<?php

return [
    // Let people create their own account on the sign-up page (they get no role until an admin assigns one).
    'allow_registration' => (bool) env('ALLOW_REGISTRATION', true),

    // The farm's name when none is saved in Prices & Costs › Business details. "Poultrilic" is the
    // software; the farm is Prime Farm.
    'farm_name' => env('FARM_NAME', 'Prime Farm'),

    // The farm's local time zone, used for "today" in the daily diary (late entries, day approval).
    'timezone' => env('FARM_TIMEZONE', 'Africa/Lagos'),

    // Weather forecasts. open-meteo needs no key but its free tier is for non-commercial use: for a business,
    // take an Open-Meteo API plan (set WEATHER_API_KEY) or use openweather with your OpenWeather key.
    'weather' => [
        'provider' => env('WEATHER_PROVIDER', 'open-meteo'),
        'key' => env('WEATHER_API_KEY'),
    ],
];
