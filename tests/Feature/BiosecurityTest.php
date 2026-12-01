<?php

use App\Models\BiosecurityRecord;
use App\Models\BiosecurityStation;
use App\Models\BiosecurityVisit;
use App\Models\DiaryEntry;
use App\Models\Expense;
use App\Models\Flock;
use App\Models\LandUnit;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\BiosecurityLog;
use App\Services\DiaryRecorder;
use App\Services\Purchasing;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const BIO_PERMS = ['View biosecurity', 'Record biosecurity', 'Manage biosecurity', 'View store'];

function biouser(array $perms = BIO_PERMS): User
{
    $u = User::factory()->create();
    foreach (BIO_PERMS as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo($perms);

    return $u;
}

function bd(int $o = 0): string
{
    return Carbon::parse(DiaryRecorder::today())->addDays($o)->toDateString();
}

it('keeps visitors who touched other poultry recently out of the bird houses', function () {
    $keeper = biouser(['View biosecurity', 'Record biosecurity']);
    $manager = biouser();
    $house = LandUnit::create(['name' => 'House 1', 'kind' => 'poultry_house', 'area_value' => 400, 'area_unit' => 'm2']);
    $base = ['visited_on' => bd(), 'time_in' => '10:00', 'name' => 'Mr Bayo', 'purpose' => 'buyer', 'other_poultry_contact' => 1, 'last_contact_on' => bd(-1), 'contact_where' => 'Live-bird market',
        'entered_bird_areas' => 1, 'land_unit_ids' => [$house->id], 'footbath' => 1, 'ppe' => 1];

    $this->actingAs($keeper)->post(route('biosecurity.visits.store'), $base)->assertSessionHasErrors('entered_bird_areas');
    $this->actingAs($keeper)->post(route('biosecurity.visits.store'), $base + ['override_reason' => 'He insisted'])->assertSessionHasErrors('override_reason');
    expect(BiosecurityVisit::count())->toBe(0);

    // Staying at the gate is fine
    $this->actingAs($keeper)->post(route('biosecurity.visits.store'), array_merge($base, ['entered_bird_areas' => 0, 'land_unit_ids' => []]))->assertSessionHasNoErrors();
    // The manager can let in an emergency vet, recorded with the reason
    $this->actingAs($manager)->post(route('biosecurity.visits.store'), array_merge($base, ['name' => 'Dr Adeola', 'purpose' => 'vet', 'override_reason' => 'Emergency post-mortem; full coverall']))->assertSessionHasNoErrors();
    $vet = BiosecurityVisit::where('name', 'Dr Adeola')->first();
    expect($vet->flags)->toBe(['recent_contact'])->and($vet->approved_by)->toBe($manager->id)->and($vet->areas()->pluck('name')->all())->toBe(['House 1']);

    // Contact longer ago than the rule, but no footbath and an undisinfected vehicle → flagged, not refused
    $this->actingAs($keeper)->post(route('biosecurity.visits.store'), array_merge($base, ['name' => 'Feed driver', 'purpose' => 'delivery', 'last_contact_on' => bd(-5), 'footbath' => 0, 'vehicle_reg' => 'AKR 123 XY']))->assertSessionHasNoErrors();
    expect(BiosecurityVisit::where('name', 'Feed driver')->first()->flags)->toBe(['no_footbath', 'vehicle_not_disinfected']);

    $this->actingAs($keeper)->post(route('biosecurity.visits.out', $vet), ['time_out' => '11:30']);
    expect(substr($vet->fresh()->time_out, 0, 5))->toBe('11:30');
    $this->actingAs($keeper)->get(route('biosecurity.visitors'))->assertOk()->assertSee('Emergency post-mortem')->assertSee('Live-bird market');
});

it('tracks footbath refreshing, cleaning with area and store issue, disposal and open problems', function () {
    $u = biouser();
    $house = LandUnit::create(['name' => 'House 1', 'kind' => 'poultry_house', 'area_value' => 400, 'area_unit' => 'm2']);
    $shed = LandUnit::create(['name' => 'Old shed', 'kind' => 'store']);
    $flock = Flock::create(['name' => 'Pen A', 'initial_bird_count' => 1000, 'current_bird_count' => 990, 'status' => 'active', 'date_of_arrival' => bd(-100), 'age_in_weeks' => 18]);
    $this->actingAs($u)->post(route('biosecurity.stations.store'), ['name' => 'House 1 footbath', 'kind' => 'footbath', 'land_unit_id' => $house->id, 'change_every_days' => 3, 'product' => 'Virkon S 1%']);
    $st = BiosecurityStation::first();

    // Never refreshed → due; refreshed 5 days ago → still due; refreshed today → ok
    expect(app(BiosecurityLog::class)->stations()->first()['overdue'])->toBeTrue();
    app(BiosecurityLog::class)->record(['kind' => 'station_change', 'done_on' => bd(-5), 'biosecurity_station_id' => $st->id, 'late_reason' => 'Field book'], $u);
    expect(app(BiosecurityLog::class)->stations()->first()['since'])->toBe(5)->and(app(BiosecurityLog::class)->stations()->first()['overdue'])->toBeTrue();
    $this->actingAs($u)->post(route('biosecurity.stations.quick', $st))->assertSessionHasNoErrors();
    expect(app(BiosecurityLog::class)->stations()->first()['overdue'])->toBeFalse()->and(BiosecurityRecord::latest('id')->first()->product)->toBe('Virkon S 1%');

    // Cleaning: area from the land register (refused where the land has no size), disinfectant issued from the store to poultry
    $dis = StoreItem::create(['name' => 'Virkon S', 'category' => 'drugs', 'unit' => 'kg', 'enterprise' => 'poultry']);
    app(Purchasing::class)->receive(null, ['supplier_id' => Supplier::create(['name' => 'Vet shop', 'kind' => 'vet'])->id, 'received_on' => bd(-3),
        'lines' => [['store_item_id' => $dis->id, 'quantity' => 5, 'unit_cost' => 12000, 'expires_on' => bd(300)]]], $u);
    $this->actingAs($u)->post(route('biosecurity.store'), ['kind' => 'cleaning', 'done_on' => bd(), 'land_unit_id' => $shed->id])->assertSessionHasErrors('area_value');
    $this->actingAs($u)->post(route('biosecurity.store'), ['kind' => 'cleaning', 'done_on' => bd(), 'land_unit_id' => $house->id, 'cleaning_type' => 'terminal',
        'store_item_id' => $dis->id, 'quantity' => 0.5, 'operator_name' => 'Bola'])->assertSessionHasNoErrors();
    $c = BiosecurityRecord::where('kind', 'cleaning')->first();
    expect($c->area_m2)->toEqual(400)->and($c->expense->amount)->toEqual(6000)->and($c->expense->enterprise)->toBe('poultry')->and($dis->onHand())->toBe(4.5)
        ->and(DiaryEntry::find($c->diary_entry_id)->activity_type)->toBe('cleaning');
    expect(app(BiosecurityLog::class)->houses()->firstWhere('land.id', $house->id)['terminal']->id)->toBe($c->id);

    // Disposal needs the flock and the number of birds
    $this->actingAs($u)->post(route('biosecurity.store'), ['kind' => 'disposal', 'done_on' => bd(), 'method' => 'burial_pit'])->assertSessionHasErrors('count');
    $this->actingAs($u)->post(route('biosecurity.store'), ['kind' => 'disposal', 'done_on' => bd(), 'flock_id' => $flock->id, 'count' => 4, 'method' => 'burial_pit'])->assertSessionHasNoErrors();

    // A rat sighting is an open problem until dealt with
    $this->actingAs($u)->post(route('biosecurity.store'), ['kind' => 'pest_control', 'done_on' => bd(), 'land_unit_id' => $house->id, 'method' => 'sighting', 'outcome' => 'problem'])->assertSessionHasErrors('details');
    $this->actingAs($u)->post(route('biosecurity.store'), ['kind' => 'pest_control', 'done_on' => bd(), 'land_unit_id' => $house->id, 'method' => 'sighting', 'outcome' => 'problem',
        'details' => 'Rat droppings near feeders', 'action_taken' => 'Bait topped up'])->assertSessionHasNoErrors();
    $s = app(BiosecurityLog::class)->status();
    expect($s['open'])->toHaveCount(1)->and($s['disposed_30'])->toBe(4)->and($s['on_time'])->toEqual(100);
    $this->actingAs($u)->post(route('biosecurity.resolve', $s['open']->first()), ['resolved_note' => 'Holes blocked, traps set']);
    expect(app(BiosecurityLog::class)->status()['open'])->toHaveCount(0);

    // A record with a store issue cannot be deleted
    $this->actingAs($u)->delete(route('biosecurity.destroy', $c))->assertSessionHasErrors('record');

    $this->actingAs($u)->get(route('biosecurity.index'))->assertOk()->assertSee('House 1 footbath')->assertSee('Full clean-out');
    $this->actingAs($u)->get(route('biosecurity.records', ['kind' => 'pest_control']))->assertOk()->assertSee('Rat droppings');
    $this->actingAs($u)->get(route('biosecurity.stations'))->assertOk();
});
