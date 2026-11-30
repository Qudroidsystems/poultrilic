<?php

use App\Models\CropSeason;
use App\Models\DailyEntry;
use App\Models\DiaryEntry;
use App\Models\Expense;
use App\Models\Flock;
use App\Models\LandUnit;
use App\Models\User;
use App\Models\WaterDraw;
use App\Models\WaterSource;
use App\Models\WaterTank;
use App\Models\WaterUse;
use App\Models\WeekEntry;
use App\Services\DiaryRecorder;
use App\Services\WaterBook;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function waterer(): User
{
    $u = User::factory()->create();
    foreach (['View water', 'Record water', 'Manage water sources'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo(['View water', 'Record water', 'Manage water sources']);

    return $u;
}

function wd(int $o = 0): string
{
    return Carbon::parse(DiaryRecorder::today())->addDays($o)->toDateString();
}

it('works out litres drawn from meter readings, pump time and tanker deliveries', function () {
    $u = waterer();
    $this->actingAs($u)->post(route('water.sources.store'), ['name' => 'Main borehole', 'kind' => 'borehole', 'measured_by' => 'meter', 'meter_unit' => 'm3', 'pump_flow_lph' => 6000])->assertSessionHasNoErrors();
    $bh = WaterSource::first();

    // First reading only sets the starting point
    $this->actingAs($u)->post(route('water.draws.store'), ['water_source_id' => $bh->id, 'drawn_on' => wd(-2), 'method' => 'meter', 'meter_reading' => 1520.5]);
    $this->actingAs($u)->post(route('water.draws.store'), ['water_source_id' => $bh->id, 'drawn_on' => wd(-1), 'method' => 'meter', 'meter_reading' => 1526.75]);
    expect(WaterDraw::orderBy('id')->pluck('litres')->all())->toBe([0.0, 6250.0])->and(WaterDraw::first()->meter_baseline)->toBeTrue();

    // A lower reading is refused unless the meter was replaced
    $this->actingAs($u)->post(route('water.draws.store'), ['water_source_id' => $bh->id, 'drawn_on' => wd(), 'method' => 'meter', 'meter_reading' => 3])->assertSessionHasErrors('meter_reading');
    $this->actingAs($u)->post(route('water.draws.store'), ['water_source_id' => $bh->id, 'drawn_on' => wd(), 'method' => 'meter', 'meter_reading' => 3, 'meter_reset' => 1])->assertSessionHasNoErrors();
    expect(WaterDraw::latest('id')->first()->litres)->toBe(0.0);

    // 45 minutes at 6,000 L/h
    $this->actingAs($u)->post(route('water.draws.store'), ['water_source_id' => $bh->id, 'drawn_on' => wd(), 'method' => 'pump_minutes', 'pump_minutes' => 45]);
    expect(WaterDraw::latest('id')->first()->litres)->toBe(4500.0);

    // A paid tanker delivery becomes a utilities expense; deleting it removes the expense
    $tk = WaterSource::create(['name' => 'Tanker', 'kind' => 'tanker', 'measured_by' => 'delivery']);
    $this->actingAs($u)->post(route('water.draws.store'), ['water_source_id' => $tk->id, 'drawn_on' => wd(), 'method' => 'delivery', 'litres' => 10000, 'cost' => 25000, 'supplier' => 'Akure Water Tankers'])->assertSessionHasNoErrors();
    $d = WaterDraw::latest('id')->first();
    expect($d->expense->amount)->toEqual(25000)->and($d->expense->category)->toBe('utilities')->and($d->expense->enterprise)->toBe('general');
    $this->actingAs($u)->delete(route('water.draws.destroy', $d));
    expect(Expense::count())->toBe(0);
});

it('records water used, insists on the area for water on land, and takes litres from the diary', function () {
    $u = waterer();
    $field = LandUnit::create(['name' => 'Field 2', 'kind' => 'field', 'area_value' => 1, 'area_unit' => 'acre', 'area_m2' => 4046.86]);
    $src = WaterSource::create(['name' => 'Borehole', 'kind' => 'borehole', 'measured_by' => 'pump_minutes', 'pump_flow_lph' => 3000]);

    $this->actingAs($u)->post(route('water.uses.store'), ['used_on' => wd(), 'purpose' => 'irrigation', 'method' => 'estimate', 'litres' => 2000])->assertSessionHasErrors('area_value');
    $this->actingAs($u)->post(route('water.uses.store'), ['used_on' => wd(), 'purpose' => 'irrigation', 'method' => 'pump_minutes', 'pump_minutes' => 30, 'water_source_id' => $src->id, 'land_unit_id' => $field->id])->assertSessionHasNoErrors();
    $use = WaterUse::first();
    expect($use->litres)->toBe(1500.0)->and(round($use->area_m2))->toBe(4047.0);

    $this->actingAs($u)->post(route('water.uses.store'), ['used_on' => wd(), 'purpose' => 'cleaning', 'method' => 'containers', 'containers' => 8, 'container_litres' => 25])->assertSessionHasNoErrors();
    expect(WaterUse::latest('id')->first()->litres)->toBe(200.0);
    $this->actingAs($u)->post(route('water.uses.store'), ['used_on' => wd(), 'purpose' => 'poultry_drinking', 'method' => 'meter', 'litres' => 500])->assertSessionHasErrors('flock_id');

    // Diary litres flow in, follow edits and go when removed
    $e = DiaryEntry::create(['entry_date' => wd(), 'activity_type' => 'irrigation', 'title' => 'Drip irrigation', 'land_unit_id' => $field->id, 'area_value' => 0.5, 'area_unit' => 'acre', 'water_litres' => 3000, 'recorded_by' => $u->id]);
    $fromDiary = WaterUse::where('diary_entry_id', $e->id)->first();
    expect($fromDiary->purpose)->toBe('irrigation')->and($fromDiary->litres)->toBe(3000.0)->and(round($fromDiary->area_m2))->toBe(2023.0);
    $e->update(['water_litres' => 2500]);
    expect($fromDiary->fresh()->litres)->toBe(2500.0);
    $this->actingAs($u)->delete(route('water.uses.destroy', $fromDiary))->assertSessionHasErrors('water');
    $e->update(['water_litres' => null]);
    expect(WaterUse::where('diary_entry_id', $e->id)->exists())->toBeFalse();

    $this->actingAs($u)->get(route('water.index'))->assertOk()->assertSee('Irrigation')->assertSee('1,500');
});

it('shows the daily balance, tank days left and a fall in birds\' drinking', function () {
    $u = waterer();
    $src = WaterSource::create(['name' => 'Borehole', 'kind' => 'borehole', 'measured_by' => 'estimate']);
    $flock = Flock::create(['name' => 'Pen A', 'initial_bird_count' => 1000, 'current_bird_count' => 1000, 'status' => 'active', 'date_of_arrival' => wd(-200), 'age_in_weeks' => 18]);
    $w = WeekEntry::create(['flock_id' => $flock->id, 'week_name' => 'W']);
    for ($d = -9; $d <= 0; $d++) {
        // 250 L a day (250 ml/bird), then 180 L for the last 3 days
        app(WaterBook::class)->recordUse(['used_on' => wd($d), 'purpose' => 'poultry_drinking', 'method' => 'meter', 'litres' => $d >= -2 ? 180 : 250, 'flock_id' => $flock->id], $u);
        DailyEntry::create(['week_entry_id' => $w->id, 'flock_id' => $flock->id, 'day_number' => 1, 'entry_date' => wd($d), 'daily_feeds' => 2.4, 'available_feeds' => 0,
            'total_feeds_consumed' => 0, 'daily_mortality' => 0, 'sick_bay' => 0, 'total_mortality' => 0, 'current_birds' => 1000, 'eggs_produced' => 850,
            'daily_egg_production' => '0 Cr 0PC', 'daily_sold_egg' => '0 Cr 0PC', 'total_sold_egg' => '0 Cr 0PC', 'broken_egg' => 0, 'outstanding_egg' => '0 Cr 0PC', 'total_egg_in_farm' => '0 Cr 0PC']);
    }
    $i = app(WaterBook::class)->flockIntake($flock, 10);
    $today = $i['rows']->last();
    expect($today['ml_bird'])->toEqual(180)->and($today['feed_kg'])->toBe(120.0)->and($today['ratio'])->toBe(1.5)->and($today['l_per_1000_eggs'])->toBe(211.8)
        ->and($i['alerts'][0][1])->toContain('Drinking fell from 250 ml to 180 ml');

    // Drawn 1,000 L today but only 180 L recorded used → flagged
    app(WaterBook::class)->recordDraw($src, ['drawn_on' => wd(), 'method' => 'estimate', 'litres' => 1000], $u);
    $day = app(WaterBook::class)->daily(wd(-1), wd())->first();
    expect($day['drawn'])->toBe(1000.0)->and($day['used'])->toBe(180.0)->and($day['gap'])->toBe(820.0)->and($day['flag'])->toBeTrue();

    // Tank: 3,000 L stored ÷ average use of the last 7 days
    $tank = WaterTank::create(['name' => 'Overhead', 'capacity_l' => 5000]);
    $this->actingAs($u)->post(route('water.level', $tank), ['read_on' => wd(), 'percent' => 60])->assertSessionHasNoErrors();
    $this->actingAs($u)->post(route('water.level', $tank), ['read_on' => wd(), 'litres' => 9000])->assertSessionHasErrors('litres');
    $left = app(WaterBook::class)->daysLeft();
    $perDay = (4 * 250 + 3 * 180) / 7;
    expect($left['stored'])->toBe(3000.0)->and($left['days_left'])->toBe(round(3000 / $perDay, 1));

    $this->actingAs($u)->get(route('water.flock', $flock))->assertOk()->assertSee('Drinking fell');
    $this->actingAs($u)->get(route('water.index'))->assertOk()->assertSee('not recorded as used')->assertSee('Pen A');
    $this->actingAs($u)->get(route('water.sources'))->assertOk()->assertSee('Overhead');
});
