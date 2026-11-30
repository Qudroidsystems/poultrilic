<?php

use App\Models\CropHarvest;
use App\Models\CropSeason;
use App\Models\Customer;
use App\Models\DiaryEntry;
use App\Models\LandUnit;
use App\Models\ProduceLot;
use App\Models\ProduceProduct;
use App\Models\User;
use App\Services\CropSeasonBuilder;
use App\Services\DiaryRecorder;
use App\Services\HarvestStats;
use App\Services\ProduceLedger;
use App\Support\CropTemplates;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const PRODUCE_PERMS = ['View produce', 'Record harvest', 'Move produce', 'Manage produce products', 'View crops', 'View diary'];

function produceUser(array $perms = PRODUCE_PERMS): User
{
    $user = User::factory()->create();
    foreach ($perms as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $user->givePermissionTo($perms);

    return $user;
}

/** Trial in week 10, blocks in a fixed order: C26, D, P. */
function harvestSeason(): CropSeason
{
    $crop = CropTemplates::install('tomato');
    $field = LandUnit::create(['name' => 'Trial field', 'kind' => 'field', 'area_value' => 750, 'area_unit' => 'm2']);
    $season = CropSeason::create(['crop_id' => $crop->id, 'land_unit_id' => $field->id, 'name' => 'Tomato trial', 'type' => 'trial',
        'transplant_date' => Carbon::parse(DiaryRecorder::today())->subDays(64), 'row_spacing_m' => 1, 'plant_spacing_m' => 0.5, 'cost_allocation' => 'plants']);
    $v = $crop->varieties->keyBy('code');
    app(CropSeasonBuilder::class)->build($season, [['variety_id' => $v['C26']->id, 'plants' => 400], ['variety_id' => $v['D']->id, 'plants' => 350], ['variety_id' => $v['P']->id, 'plants' => 250]], 4, false);

    return $season->fresh(['plots.variety', 'crop']);
}

function pickForm(CropSeason $season, array $byLabel, array $extra = []): array
{
    $rows = [];
    foreach ($season->plots as $i => $p) {
        $rows[$i] = ['plot_id' => $p->id, 'grades' => $byLabel[$p->label]['grades'] ?? []] + array_diff_key($byLabel[$p->label] ?? [], ['grades' => 1]);
    }

    return $extra + ['harvest_date' => DiaryRecorder::today(), 'rows' => $rows, 'workers' => [['name' => 'Bisi', 'hours' => 3, 'units' => 4]]];
}

it('records a pick by plot and grade as lots, a diary entry and the first harvest date', function () {
    $season = harvestSeason();
    $user = produceUser();

    $this->actingAs($user)->get(route('harvests.create', $season))->assertOk()->assertSee('C26-B1')->assertSee('Reject (kg)');
    $this->actingAs($user)->post(route('harvests.store', $season), pickForm($season, [
        'C26-B1' => ['grades' => ['A' => 30, 'B' => 10, 'C' => 5, 'Reject' => 2.5], 'crates' => 2, 'sample_fruits' => 20, 'sample_grams' => 2400],
        'D-B1' => ['grades' => ['A' => 20, 'B' => 8, 'Reject' => 1]],
    ]))->assertRedirect(route('crops.seasons.show', $season));

    expect(CropHarvest::count())->toBe(2)->and(ProduceLot::count())->toBe(7);
    $date = Carbon::parse(DiaryRecorder::today())->format('ymd');
    $lot = ProduceLot::where('lot_code', "TOM-{$date}-C26B1-A")->first();
    expect($lot)->not->toBeNull()
        ->and($lot->on_hand)->toBe(30.0)
        ->and($lot->product->name)->toBe('Tomatoes')
        ->and($lot->qr_token)->toHaveLength(10)
        ->and($lot->movements()->first()->type)->toBe('harvested');

    $entry = DiaryEntry::first();
    expect($entry->activity_type)->toBe('harvest')->and($entry->quantity)->toBe(76.5)->and($entry->area_m2)->toBe(94.0)
        ->and($entry->workers->first()->units)->toBe(4.0);
    expect($season->fresh()->actual_first_harvest->toDateString())->toBe(DiaryRecorder::today());
});

it('works out the variety scorecard: marketable kg, Grade A share, crates, per plant, per m² and fruit weight', function () {
    $season = harvestSeason();
    app(\App\Services\HarvestRecorder::class)->record($season, DiaryRecorder::today(), [
        ['plot_id' => $season->plots->firstWhere('label', 'C26-B1')->id, 'grades' => ['A' => 30, 'B' => 10, 'C' => 5, 'Reject' => 5], 'sample_fruits' => 20, 'sample_grams' => 2400],
        ['plot_id' => $season->plots->firstWhere('label', 'C26-B2')->id, 'grades' => ['A' => 20, 'B' => 10]],
    ], [['name' => 'Bisi', 'hours' => 2]], null, null);

    $stats = app(HarvestStats::class)->forSeason($season->fresh());
    $c26 = $stats['varieties']->firstWhere('label', 'Cobra 26 F1');
    expect($c26['marketable_kg'])->toBe(75.0)
        ->and($c26['reject_kg'])->toBe(5.0)
        ->and($c26['grade_a_share'])->toBe(66.7)
        ->and($c26['crates'])->toBe(3.0)                 // 75 / 25 kg
        ->and($c26['kg_per_plant'])->toBe(0.188)         // 75 / 400
        ->and($c26['kg_per_m2'])->toBe(0.375)            // 75 / 200 m²
        ->and($c26['avg_fruit_g'])->toBe(120.0)
        ->and($stats['total']['marketable_kg'])->toBe(75.0)
        ->and($stats['picks'])->toBe(1);
});

it('asks why when a harvest is recorded after the day', function () {
    $season = harvestSeason();
    $form = pickForm($season, ['P-B1' => ['grades' => ['A' => 5]]], ['harvest_date' => Carbon::parse(DiaryRecorder::today())->subDay()->toDateString()]);
    $this->actingAs(produceUser())->post(route('harvests.store', $season), $form)->assertSessionHasErrors('late_reason');
    $this->actingAs(produceUser())->post(route('harvests.store', $season), $form + ['late_reason' => 'Scale was at the other site'])->assertRedirect();
    expect(DiaryEntry::first()->is_late)->toBeTrue();
});

it('sells, spoils and adjusts lots, keeping stock on hand right and refusing to oversell', function () {
    $season = harvestSeason();
    $user = produceUser();
    app(\App\Services\HarvestRecorder::class)->record($season, DiaryRecorder::today(), [['plot_id' => $season->plots->first()->id, 'grades' => ['A' => 40]]], [], null, $user);
    $lot = ProduceLot::first();
    $buyer = Customer::create(['name' => 'Mama Nkechi (Oja Oba)']);
    $today = DiaryRecorder::today();

    $this->actingAs($user)->post(route('produce.move', $lot), ['type' => 'sold', 'quantity' => 25, 'unit_price' => 600, 'customer_id' => $buyer->id, 'moved_on' => $today])->assertSessionHas('success');
    expect($lot->fresh()->on_hand)->toBe(15.0)->and($lot->movements()->reorder('id', 'desc')->first()->amount)->toBe(15000.0);

    $this->actingAs($user)->post(route('produce.move', $lot), ['type' => 'sold', 'quantity' => 20, 'moved_on' => $today])->assertSessionHasErrors('quantity');
    $this->actingAs($user)->post(route('produce.move', $lot), ['type' => 'spoiled', 'quantity' => 2, 'moved_on' => $today])->assertSessionHasErrors('reason');
    $this->actingAs($user)->post(route('produce.move', $lot), ['type' => 'spoiled', 'quantity' => 2, 'moved_on' => $today, 'reason' => 'Heat in the store'])->assertSessionHas('success');
    $this->actingAs($user)->post(route('produce.move', $lot), ['type' => 'adjusted', 'quantity' => 12.5, 'moved_on' => $today, 'reason' => 'Evening count'])->assertSessionHas('success');
    expect($lot->fresh()->on_hand)->toBe(12.5)->and($lot->movements()->reorder('id', 'desc')->first()->quantity)->toBe(-0.5);

    $stats = app(HarvestStats::class)->forSeason($season->fresh());
    expect($stats['total']['sold_kg'])->toBe(25.0)->and($stats['total']['avg_price'])->toBe(600.0);

    $this->actingAs($user)->post(route('produce.recall', $lot))->assertSessionHas('success');
    $this->actingAs($user)->post(route('produce.move', $lot), ['type' => 'sold', 'quantity' => 1, 'moved_on' => $today])->assertSessionHasErrors('type');

    $this->actingAs($user)->get(route('produce.show', $lot))->assertOk()->assertSee('Mama Nkechi')->assertSee('Heat in the store')->assertSee('recalled');
    $this->actingAs($user)->get(route('produce.index'))->assertOk()->assertSee('Tomatoes in store')->assertSee($lot->lot_code);
});

it('only deletes a harvest that has not been sold or moved', function () {
    $season = harvestSeason();
    $user = produceUser();
    $h = app(\App\Services\HarvestRecorder::class)->record($season, DiaryRecorder::today(), [['plot_id' => $season->plots->first()->id, 'grades' => ['A' => 10]]], [], null, $user)[0];
    app(ProduceLedger::class)->move(ProduceLot::first(), 'sold', 1, DiaryRecorder::today());
    $this->actingAs($user)->delete(route('harvests.destroy', [$season, $h]))->assertSessionHas('warning');

    $h2 = app(\App\Services\HarvestRecorder::class)->record($season, DiaryRecorder::today(), [['plot_id' => $season->plots->last()->id, 'grades' => ['B' => 4]]], [], null, $user)[0];
    $this->actingAs($user)->delete(route('harvests.destroy', [$season, $h2]))->assertSessionHas('success');
    expect(CropHarvest::count())->toBe(1)->and(ProduceLot::count())->toBe(1)->and(DiaryEntry::count())->toBe(1);
});

it('prints QR labels and shows buyers a public lot page without costs', function () {
    $season = harvestSeason();
    app(\App\Services\HarvestRecorder::class)->record($season, DiaryRecorder::today(), [['plot_id' => $season->plots->first()->id, 'grades' => ['A' => 10]]], [], null, null);
    $lot = ProduceLot::first();
    app(ProduceLedger::class)->move($lot, 'sold', 4, DiaryRecorder::today(), ['unit_price' => 777]);

    $this->actingAs(produceUser())->get(route('produce.labels', ['entry' => DiaryEntry::first()->id]))->assertOk()
        ->assertSee($lot->lot_code)->assertSee($lot->traceUrl())->assertSee('qrcode.js');

    auth()->logout();
    $this->get('/t/' . $lot->qr_token)->assertOk()->assertSee('Tomatoes · Grade A')->assertSee('Cobra 26 F1')->assertSee($lot->lot_code)
        ->assertDontSee('777')->assertDontSee('recalled');
    $lot->update(['recalled' => true]);
    $this->get('/t/' . $lot->qr_token)->assertSee('has been recalled');
    $this->get('/t/nosuchtoken')->assertNotFound();
});

it('adds lots that are not crop harvests, such as eggs', function () {
    $user = produceUser();
    $eggs = ProduceProduct::firstWhere('code', 'EGG');
    $this->actingAs($user)->post(route('produce.lots.store'), ['produce_product_id' => $eggs->id, 'grade' => 'Large', 'produced_on' => DiaryRecorder::today(), 'quantity' => 1230])
        ->assertRedirect();
    $lot = ProduceLot::first();
    expect($lot->on_hand)->toBe(1230.0)->and($lot->best_before->toDateString())->toBe(Carbon::parse(DiaryRecorder::today())->addDays(21)->toDateString())
        ->and($lot->lot_code)->toContain('EGG-');
});

it('keeps produce behind its permissions', function () {
    $season = harvestSeason();
    $viewer = produceUser(['View produce', 'View crops']);
    $this->actingAs($viewer)->get(route('produce.index'))->assertOk();
    $this->actingAs($viewer)->get(route('harvests.create', $season))->assertForbidden();
    $this->actingAs($viewer)->post(route('produce.lots.store'), [])->assertForbidden();
    $this->actingAs(produceUser(['View crops']))->get(route('produce.index'))->assertForbidden();
});
