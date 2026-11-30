<?php

use App\Models\DiaryEntry;
use App\Models\Flock;
use App\Models\HealthEvent;
use App\Models\ProduceLot;
use App\Models\ProduceProduct;
use App\Models\Sale;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WeekEntry;
use App\Services\DiaryRecorder;
use App\Services\FlockHealth;
use App\Services\ProduceLedger;
use App\Services\Purchasing;
use App\Support\VaccinationTemplates;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const HEALTH_PERMS = ['View health', 'Record health', 'Manage health programmes', 'View flock', 'Create daily-entry', 'Update daily-entry', 'View daily-entry',
    'Create sale', 'View sale', 'Update sale', 'View store', 'Issue from store', 'View produce', 'Move produce', 'View diary'];

function vet(array $perms = HEALTH_PERMS): User
{
    $u = User::factory()->create();
    foreach (HEALTH_PERMS as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo($perms);

    return $u;
}

function hd(int $o = 0): string
{
    return Carbon::parse(DiaryRecorder::today())->addDays($o)->toDateString();
}

/** A 20-week-old layer flock (arrived 4 weeks ago at 16 weeks) and an antibiotic in store (egg withdrawal 7 days, meat 14). */
function healthFarm(): array
{
    $flock = Flock::create(['name' => 'Pen A', 'flock_type' => 'layer', 'initial_bird_count' => 1000, 'current_bird_count' => 980, 'status' => 'active',
        'date_of_arrival' => hd(-28), 'age_in_weeks' => 16]);
    $drug = StoreItem::create(['name' => 'Oxytetracycline 20%', 'active_ingredient' => 'Oxytetracycline', 'category' => 'drugs', 'unit' => 'g', 'enterprise' => 'poultry',
        'withdrawal_days' => 7, 'meat_withdrawal_days' => 14]);
    $s = Supplier::create(['name' => 'Vet shop', 'kind' => 'vet']);
    app(Purchasing::class)->receive(null, ['supplier_id' => $s->id, 'received_on' => hd(-10), 'lines' => [['store_item_id' => $drug->id, 'quantity' => 500, 'unit_cost' => 20, 'batch_no' => 'OX-9', 'expires_on' => hd(300)]]],
        User::factory()->create());

    return [$flock, $drug];
}

it('records a treatment: store issue to the flock, diary, and egg and meat withdrawal dates', function () {
    $u = vet();
    [$flock, $drug] = healthFarm();
    $this->actingAs($u)->post(route('health.store'), ['flock_id' => $flock->id, 'event_date' => hd(), 'kind' => 'treatment', 'store_item_id' => $drug->id,
        'quantity' => 100, 'course_days' => 5, 'reason' => 'CRD', 'signs' => 'Sneezing, wet eyes', 'egg_withdrawal_days' => 3, 'operator_name' => 'Bola'])->assertSessionHasNoErrors();
    $e = HealthEvent::first();
    // 5-day course: last dose on day 5 (hd(4)); 7 days (label beats the 3 typed) → eggs OK from hd(12); meat 14 → hd(19)
    expect($e->egg_withdrawal_days)->toBe(7)->and($e->eggs_ok_from->toDateString())->toBe(hd(12))->and($e->meat_ok_from->toDateString())->toBe(hd(19))
        ->and($e->batch_no)->toBe('OX-9')->and($e->expense->amount)->toEqual(2000)->and($e->expense->flock_id)->toBe($flock->id)->and($e->expense->enterprise)->toBe('poultry');
    expect(DiaryEntry::find($e->diary_entry_id)->activity_type)->toBe('medication')->and($drug->onHand())->toBe(400.0);
    expect(app(FlockHealth::class)->eggWithdrawal($flock->id, hd(11)))->not->toBeNull()->and(app(FlockHealth::class)->eggWithdrawal($flock->id, hd(12)))->toBeNull();

    $this->actingAs($u)->get(route('health.flock', $flock))->assertOk()->assertSee('Eggs not for sale until');
    $this->actingAs($u)->get(route('health.index'))->assertOk()->assertSee('eggs not for sale until', false);
    $this->actingAs($u)->get(route('health.show', $e))->assertOk()->assertSee('Oxytetracycline');
    $this->actingAs($u)->get(route('poultry.flocks.show', $flock))->assertOk()->assertSee('Eggs not for sale until');

    // Drugs for birds go through the health record, not a plain store issue
    $this->actingAs($u)->post(route('store.issue'), ['store_item_id' => $drug->id, 'moved_on' => hd(), 'quantity' => 1, 'enterprise' => 'poultry'])->assertSessionHasErrors('store_item_id');
});

it('stops eggs from a flock under withdrawal being sold: daily record, egg lots and egg invoices', function () {
    $u = vet();
    [$flock, $drug] = healthFarm();
    app(FlockHealth::class)->record($flock, ['event_date' => hd(-1), 'kind' => 'treatment', 'store_item_id' => $drug->id, 'quantity' => 50, 'course_days' => 3], $u);

    // Daily record: eggs sold refused, bad eggs fine
    $week = WeekEntry::create(['flock_id' => $flock->id, 'week_name' => 'Week 1']);
    $payload = ['entry_date' => hd(), 'day_number' => 1, 'daily_feeds' => 4, 'available_feeds' => 10, 'daily_mortality' => 0, 'sick_bay' => 0,
        'daily_egg_production_crates' => 20, 'daily_egg_production_pieces' => 0, 'daily_sold_egg_crates' => 5, 'daily_sold_egg_pieces' => 0, 'broken_egg_crates' => 0, 'broken_egg_pieces' => 0];
    $this->actingAs($u)->postJson("/daily-entries/{$week->id}", $payload)->assertStatus(422)->assertJsonValidationErrors('daily_sold_egg_crates');
    $this->actingAs($u)->postJson("/daily-entries/{$week->id}", array_merge($payload, ['daily_sold_egg_crates' => 0, 'bad_eggs' => 600]))->assertSuccessful();

    // Egg batch in the produce register is held
    $egg = ProduceProduct::where('code', 'EGG')->first() ?? ProduceProduct::create(['name' => 'Eggs', 'code' => 'EGG', 'category' => 'eggs', 'unit' => 'crates', 'active' => true]);
    $lot = app(ProduceLedger::class)->createLot($egg, ['produced_on' => hd(), 'flock_id' => $flock->id], 20, $u->id, 'PENA');
    expect($lot->on_hold)->toBeTrue()->and($lot->hold_reason)->toContain('withdrawal period of Oxytetracycline');
    $later = app(ProduceLedger::class)->createLot($egg, ['produced_on' => hd(10), 'flock_id' => $flock->id], 20, $u->id, 'PENA');
    expect($later->on_hold)->toBeFalse();

    // Egg invoice needs confirmation while any flock is withheld
    $this->actingAs($u)->post(route('sales.store'), ['sale_date' => hd(), 'crates' => 2, 'price_per_egg' => 100])->assertSessionHasErrors('withdrawal_confirmed');
    $this->actingAs($u)->post(route('sales.store'), ['sale_date' => hd(), 'crates' => 2, 'price_per_egg' => 100, 'withdrawal_confirmed' => 1])->assertSessionHasNoErrors();
    expect(Sale::first()->withdrawal_note)->toContain('no eggs from Pen A');
    $this->actingAs($u)->get(route('sales.index'))->assertOk()->assertSee('None of the eggs in this sale come from these flocks');
});

it('builds a vaccination calendar from the flock age, marks what is done, and repeats boosters', function () {
    $u = vet();
    [$flock] = healthFarm();   // hatched 20 weeks ago (140 days)
    $this->actingAs($u)->post(route('health.programmes.store'), ['template' => 'layer'])->assertSessionHasNoErrors();
    $prog = \App\Models\VaccinationProgramme::first();
    $this->actingAs($u)->put(route('health.assign', $flock), ['vaccination_programme_id' => $prog->id])->assertSessionHasNoErrors();

    $cal = app(FlockHealth::class)->calendar($flock->fresh());
    $hatch = $flock->hatchDate();
    expect($hatch->toDateString())->toBe(hd(-140));
    // Before arrival (16 weeks = 112 days): not chased
    expect($cal->firstWhere(fn ($c) => $c['item']->age_days === 7)['status'])->toBe('before_arrival');
    // EDS at day 119 is after arrival (day 112) and 21 days ago → late
    $eds = $cal->first(fn ($c) => $c['item']->age_days === 119);
    expect($eds['status'])->toBe('overdue');
    // Newcastle in lay: day 140 (today, due) and repeats every 56 days
    $nd = $cal->filter(fn ($c) => $c['item']->age_days === 140)->values();
    expect($nd[0]['due']->toDateString())->toBe(hd())->and($nd[0]['status'])->toBe('due')->and($nd[1]['due']->toDateString())->toBe(hd(56))->and($nd[1]['status'])->toBe('upcoming');

    // Record the due vaccination from the calendar link
    $this->actingAs($u)->get(route('health.create', ['flock' => $flock->id, 'item' => $nd[0]['item']->id, 'due' => hd()]))->assertOk()->assertSee('Programme vaccination');
    $this->actingAs($u)->post(route('health.store'), ['flock_id' => $flock->id, 'event_date' => hd(), 'kind' => 'vaccination', 'vaccination_programme_item_id' => $nd[0]['item']->id,
        'due_date' => hd(), 'product_name' => 'Lasota', 'route' => 'water', 'operator_name' => 'Bola'])->assertSessionHasNoErrors();
    $cal = app(FlockHealth::class)->calendar($flock->fresh());
    expect($cal->first(fn ($c) => $c['item']->age_days === 140)['status'])->toBe('done')
        ->and(HealthEvent::first()->eggs_ok_from)->toBeNull();   // vaccines here carry no withdrawal
    expect(app(FlockHealth::class)->dueAcrossFlocks()->pluck('item.age_days')->all())->toBe([112, 119]);   // day 112 fell on the arrival day

    $this->actingAs($u)->get(route('health.flock', $flock))->assertOk()->assertSee('Egg drop syndrome');
    $this->actingAs($u)->get(route('health.programmes'))->assertOk()->assertSee('check with your vet', false);
});

it('records a disease case with signs and deaths, and protects programme editing', function () {
    $u = vet();
    [$flock] = healthFarm();
    $this->actingAs($u)->post(route('health.store'), ['flock_id' => $flock->id, 'event_date' => hd(), 'kind' => 'disease'])->assertSessionHasErrors('signs');
    $this->actingAs($u)->post(route('health.store'), ['flock_id' => $flock->id, 'event_date' => hd(), 'kind' => 'disease', 'reason' => 'Suspected coccidiosis',
        'signs' => 'Bloody droppings', 'deaths' => 6, 'vet_name' => 'Dr Ade'])->assertSessionHasNoErrors();
    expect(HealthEvent::first()->deaths)->toBe(6)->and(HealthEvent::first()->diary_entry_id)->toBeNull();

    $clerk = vet(['View health', 'Record health']);
    $this->actingAs($clerk)->post(route('health.programmes.store'), ['template' => 'broiler'])->assertForbidden();
});
