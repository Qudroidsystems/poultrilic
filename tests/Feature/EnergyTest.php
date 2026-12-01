<?php

use App\Models\Expense;
use App\Models\PowerEvent;
use App\Models\User;
use App\Services\DiaryRecorder;
use App\Services\EnergyBook;
use App\Services\EquipmentBook;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function enuser(): User
{
    $u = User::factory()->create();
    foreach (['View equipment', 'Record maintenance'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo(['View equipment', 'Record maintenance']);

    return $u;
}

function end_(int $o = 0): string
{
    return Carbon::parse(DiaryRecorder::today())->addDays($o)->toDateString();
}

it('tracks fuel bought into drums and drawn into the generator without charging it twice', function () {
    $u = enuser();
    $g = app(EquipmentBook::class)->save(['name' => 'Generator', 'category' => 'generator', 'enterprise' => 'poultry', 'meter' => 'hours', 'meter_reading' => 100, 'fuel_type' => 'diesel',
        'status' => 'in_use', 'capitalised' => false, 'funding' => 'opening']);
    $this->actingAs($u)->post(route('energy.fuel.store'), ['bought_on' => end_(-5), 'fuel_type' => 'diesel', 'litres' => 200, 'cost' => 230000, 'vendor' => 'NNPC Akure'])->assertSessionHasNoErrors();
    expect(Expense::where('category', 'fuel')->sum('amount'))->toEqual(230000);

    $this->actingAs($u)->post(route('equipment.logs.store', $g), ['kind' => 'fuel', 'logged_on' => end_(-1), 'fuel_litres' => 40, 'from_fuel_stock' => 1, 'cost' => 46000, 'meter_reading' => 110])->assertSessionHasNoErrors();
    $this->actingAs($u)->post(route('equipment.logs.store', $g), ['kind' => 'fuel', 'logged_on' => end_(), 'fuel_litres' => 30, 'from_fuel_stock' => 1, 'meter_reading' => 120])->assertSessionHasNoErrors();
    expect(Expense::where('category', 'fuel')->sum('amount'))->toEqual(230000);   // no second charge
    $st = app(EnergyBook::class)->fuelStock()['diesel'];
    expect($st['on_hand'])->toEqual(130.0)->and($st['per_day'])->toEqual(5.0)->and($st['days_left'])->toEqual(26.0);
    $this->actingAs($u)->post(route('equipment.logs.store', $g), ['kind' => 'fuel', 'logged_on' => end_(), 'fuel_litres' => 500, 'from_fuel_stock' => 1])->assertSessionHasErrors('fuel_litres');
});

it('logs power cuts and prepaid units and works out power cost per crate', function () {
    $u = enuser();
    $this->actingAs($u)->post(route('energy.power.store'), ['kind' => 'outage', 'event_on' => end_(-1), 'start_time' => '18:30', 'end_on' => end_(), 'end_time' => '06:00'])->assertSessionHasNoErrors();
    expect(PowerEvent::first()->hours)->toEqual(11.5);
    $this->actingAs($u)->post(route('energy.power.store'), ['kind' => 'outage', 'event_on' => end_(), 'start_time' => '09:00'])->assertSessionHasNoErrors();
    $open = PowerEvent::whereNull('ended_at')->first();
    $this->actingAs($u)->post(route('energy.power.back', $open), ['end_on' => end_(), 'end_time' => '08:00'])->assertSessionHasErrors('end_time');
    $this->actingAs($u)->post(route('energy.power.back', $open), ['end_on' => end_(), 'end_time' => '11:15'])->assertSessionHasNoErrors();
    expect($open->fresh()->hours)->toEqual(2.25);

    $this->actingAs($u)->post(route('energy.power.store'), ['kind' => 'grid_token', 'event_on' => end_(), 'amount' => 20000, 'kwh' => 95.2, 'reference' => '1234-5678'])->assertSessionHasNoErrors();
    expect(Expense::where('description', 'like', 'Electricity units%')->value('amount'))->toEqual(20000);
    $s = app(EnergyBook::class)->summary();
    expect($s['outages_30'])->toBe(2)->and($s['off_hours_30'])->toEqual(13.8)->and($s['cost_30'])->toEqual(20000.0);

    $this->actingAs($u)->get(route('energy.index'))->assertOk()->assertSee('Power cost by month');
});
