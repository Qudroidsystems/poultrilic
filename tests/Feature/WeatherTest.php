<?php

use App\Models\User;
use App\Models\WeatherDay;
use App\Services\AlertCenter;
use App\Services\DiaryRecorder;
use App\Services\WeatherBook;
use App\Support\FarmSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('fetches the forecast, gives heat and rain advice, finds spraying windows and records the rain gauge', function () {
    $u = User::factory()->create();
    $this->actingAs($u)->post(route('weather.refresh'))->assertSessionHasErrors('weather');
    FarmSettings::set(['farm_latitude' => '7.10', 'farm_longitude' => '4.84']);

    $t = Carbon::parse(DiaryRecorder::today());
    $days = collect(range(0, 6))->map(fn ($i) => $t->copy()->addDays($i)->toDateString())->all();
    $hours = [];
    for ($h = 0; $h < 48; $h++) {
        $hours[] = $t->copy()->setTime(0, 0)->addHours($h)->format('Y-m-d\TH:i');
    }
    Http::fake(['api.open-meteo.com/*' => Http::response([
        'daily' => ['time' => $days, 'temperature_2m_max' => [36, 31, 30, 30, 30, 30, 30], 'temperature_2m_min' => array_fill(0, 7, 22), 'precipitation_sum' => [0, 25, 0, 0, 0, 0, 0],
            'precipitation_probability_max' => [5, 90, 10, 10, 10, 10, 10], 'wind_speed_10m_max' => array_fill(0, 7, 10), 'relative_humidity_2m_mean' => array_fill(0, 7, 70)],
        'hourly' => ['time' => $hours, 'temperature_2m' => array_fill(0, 48, 26), 'precipitation' => array_map(fn ($i) => $i >= 24 + 14 && $i <= 24 + 15 ? 3 : 0, range(0, 47)),
            'wind_speed_10m' => array_map(fn ($i) => ($i % 24) >= 6 && ($i % 24) < 9 ? 20 : 6, range(0, 47))],
    ])]);
    $this->actingAs($u)->post(route('weather.refresh'))->assertSessionHasNoErrors();
    expect(WeatherDay::where('kind', 'forecast')->count())->toBe(7);

    $advice = collect(app(WeatherBook::class)->advice());
    expect($advice->firstWhere('title', 'Hot: 36 °C')['level'])->toBe('danger')->and($advice->pluck('title'))->toContain('Heavy rain: 25 mm');
    expect(app(AlertCenter::class)->all(true)->pluck('title')->all())->toContain('Today – Hot: 36 °C', 'Tomorrow – Heavy rain: 25 mm');

    $this->actingAs($u)->post(route('weather.observe'), ['day' => $t->toDateString(), 'rain_mm' => 12.5])->assertSessionHasNoErrors();
    expect(app(WeatherBook::class)->rainfall()['this_month'])->toEqual(12.5);
    $this->actingAs($u)->get(route('weather.index'))->assertOk()->assertSee('Spraying windows');
});
