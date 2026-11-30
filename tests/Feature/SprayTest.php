<?php

use App\Models\Crop;
use App\Models\CropPlot;
use App\Models\CropSeason;
use App\Models\Customer;
use App\Models\DiaryEntry;
use App\Models\ProduceLot;
use App\Models\SprayApplication;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DiaryRecorder;
use App\Services\HarvestRecorder;
use App\Services\OrderBook;
use App\Services\ProduceLedger;
use App\Services\Purchasing;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const SPRAY_PERMS = ['View sprays', 'Record sprays', 'Release held produce', 'Record harvest', 'View produce', 'Move produce', 'View crops', 'View store', 'Issue from store'];

function sprayer(array $perms = SPRAY_PERMS): User
{
    $u = User::factory()->create();
    foreach (SPRAY_PERMS as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo($perms);

    return $u;
}

function sd(int $o = 0): string
{
    return Carbon::parse(DiaryRecorder::today())->addDays($o)->toDateString();
}

/** A tomato season with two 500 m² plots, and 4 kg of Mancozeb (label 2 kg/ha, PHI 7 days, REI 24 h, max 3 uses) in store. */
function sprayFarm(): array
{
    $crop = Crop::create(['name' => 'Tomato', 'slug' => 'tomato', 'grades' => ['A', 'B', 'Reject']]);
    $season = CropSeason::create(['crop_id' => $crop->id, 'name' => 'Tomato trial', 'type' => 'trial']);
    $p1 = CropPlot::create(['crop_season_id' => $season->id, 'block_no' => 1, 'strip_order' => 1, 'label' => 'C26-B1', 'area_value' => 500, 'area_unit' => 'm2']);
    $p2 = CropPlot::create(['crop_season_id' => $season->id, 'block_no' => 1, 'strip_order' => 2, 'label' => 'D-B1', 'area_value' => 500, 'area_unit' => 'm2']);
    $m = StoreItem::create(['name' => 'Mancozeb 80WP', 'active_ingredient' => 'Mancozeb 80%', 'category' => 'fungicide', 'unit' => 'kg', 'enterprise' => 'crops',
        'label_rate_per_ha' => 2, 'withdrawal_days' => 7, 'rei_hours' => 24, 'max_applications' => 3]);
    $s = Supplier::create(['name' => 'Agro', 'kind' => 'agro_dealer']);
    app(Purchasing::class)->receive(null, ['supplier_id' => $s->id, 'received_on' => sd(-30), 'lines' => [['store_item_id' => $m->id, 'quantity' => 4, 'unit_cost' => 6000, 'batch_no' => 'MZ-1', 'expires_on' => sd(200)]]],
        User::factory()->create());

    return [$season->fresh('plots'), $p1, $p2, $m];
}

function sprayData(array $plots, StoreItem $m, array $x = []): array
{
    return $x + ['applied_on' => sd(-2), 'start_time' => '07:00', 'end_time' => '08:00', 'store_item_id' => $m->id, 'plot_ids' => array_map(fn ($p) => $p->id, $plots),
        'target' => 'Early blight', 'method' => 'knapsack', 'product_quantity' => 0.2, 'water_litres' => 64, 'operator_name' => 'Kunle',
        'ppe' => ['gloves', 'mask', 'boots', 'overall'], 'wind' => 'calm', 'late_reason' => 'Recorded from the field book'];
}

it('records a spray within the label: store issue, cost to the season, diary entry, PHI and re-entry', function () {
    $u = sprayer();
    [$season, $p1, $p2, $m] = sprayFarm();

    $this->actingAs($u)->post(route('sprays.store', $season), sprayData([$p1, $p2], $m))->assertSessionHasNoErrors();
    $s = SprayApplication::first();
    expect($s->rate_per_ha)->toBe(2.0)->and($s->area_m2)->toBe(1000.0)->and($s->harvest_allowed_from->toDateString())->toBe(sd(5))
        ->and($s->reentry_after->timezone('Africa/Lagos')->format('Y-m-d H:i'))->toBe(Carbon::parse(sd(-1))->format('Y-m-d') . ' 08:00')
        ->and($s->flags)->toBeNull()->and($s->number)->toStartWith('SPR-');
    expect($m->onHand())->toBe(3.8)->and($s->expense->amount)->toEqual(1200)->and($s->expense->crop_season_id)->toBe($season->id)->and($s->expense->category)->toBe('fungicide');
    $d = DiaryEntry::find($s->diary_entry_id);
    expect($d->activity_type)->toBe('spraying')->and($d->plot_ids)->toEqual([$p1->id, $p2->id])->and($d->area_m2)->toEqual(1000)
        ->and($d->inputs->first()->batch)->toBe('MZ-1')->and($d->workers->first()->name)->toBe('Kunle');

    $this->actingAs($u)->get(route('sprays.show', $s))->assertOk()->assertSee('Mancozeb 80%');
    $this->actingAs($u)->get(route('sprays.index'))->assertOk()->assertSee($s->number);
    $this->actingAs($u)->get(route('crops.seasons.show', $season))->assertOk()->assertSee('no harvest before');
});

it('refuses doses above the label, too many applications, strong wind; flags low doses and missing gear', function () {
    $u = sprayer();
    [$season, $p1, $p2, $m] = sprayFarm();

    // 0.25 kg on 1,000 m² = 2.5 kg/ha > 2 × 1.1
    $this->actingAs($u)->post(route('sprays.store', $season), sprayData([$p1, $p2], $m, ['product_quantity' => 0.25]))->assertSessionHasErrors('product_quantity');
    $this->actingAs($u)->post(route('sprays.store', $season), sprayData([$p1, $p2], $m, ['wind' => 'strong']))->assertSessionHasErrors('wind');
    expect($m->onHand())->toBe(4.0);   // nothing taken from the store

    $this->actingAs($u)->post(route('sprays.store', $season), sprayData([$p1], $m, ['product_quantity' => 0.04, 'ppe' => ['gloves'], 'rain_expected' => 1]))->assertSessionHasNoErrors();
    expect(SprayApplication::first()->flags)->toBe(['under_label', 'rain_expected', 'missing_ppe']);
    $this->actingAs($u)->post(route('sprays.store', $season), sprayData([$p1], $m, ['product_quantity' => 0.1]))->assertSessionHasNoErrors();
    $this->actingAs($u)->post(route('sprays.store', $season), sprayData([$p1], $m, ['product_quantity' => 0.1]))->assertSessionHasNoErrors();
    $this->actingAs($u)->post(route('sprays.store', $season), sprayData([$p1], $m, ['product_quantity' => 0.1]))->assertSessionHasErrors('store_item_id');   // 4th use > 3

    // Chemicals for crops go through the register, not a plain store issue
    $this->actingAs($u)->post(route('store.issue'), ['store_item_id' => $m->id, 'moved_on' => sd(), 'quantity' => 0.1, 'enterprise' => 'crops', 'crop_season_id' => $season->id])
        ->assertSessionHasErrors('store_item_id');
});

it('blocks harvest inside the PHI, holds produce picked anyway, and keeps it out of sales until released', function () {
    $u = sprayer();
    [$season, $p1, $p2, $m] = sprayFarm();
    $this->actingAs($u)->post(route('sprays.store', $season), sprayData([$p1], $m, ['product_quantity' => 0.1]))->assertSessionHasNoErrors();   // PHI until sd(5)

    // Harvest today: plot 1 is blocked without a reason; plot 2 was not sprayed
    $rows = [['plot_id' => $p1->id, 'grades' => ['A' => 20]], ['plot_id' => $p2->id, 'grades' => ['A' => 15]]];
    $this->actingAs($u)->post(route('harvests.store', $season), ['harvest_date' => sd(), 'rows' => $rows])->assertSessionHasErrors('phi_reason');
    expect(ProduceLot::count())->toBe(0);
    $this->actingAs($u)->post(route('harvests.store', $season), ['harvest_date' => sd(), 'rows' => [$rows[1]]])->assertSessionHasNoErrors();
    $this->actingAs($u)->post(route('harvests.store', $season), ['harvest_date' => sd(), 'rows' => [$rows[0]], 'phi_reason' => 'Pickers went into the wrong block'])->assertSessionHasNoErrors();
    $held = ProduceLot::where('crop_plot_id', $p1->id)->first();
    $ok = ProduceLot::where('crop_plot_id', $p2->id)->first();
    expect($held->on_hold)->toBeTrue()->and($held->hold_reason)->toContain('Picked 2 days after Mancozeb 80WP')->and($held->hold_reason)->toContain('wait 7 days')
        ->and($ok->on_hold)->toBeFalse()->and(\App\Models\CropHarvest::find($held->crop_harvest_id)->phi_reason)->toBe('Pickers went into the wrong block');

    // Cannot be sold or used in an order
    expect(fn () => app(ProduceLedger::class)->move($held, 'sold', 5, sd()))->toThrow(ValidationException::class);
    $c = Customer::create(['name' => 'Shop', 'kind' => 'retailer']);
    $o = app(OrderBook::class)->save(['customer_id' => $c->id, 'ordered_on' => sd(), 'delivery_method' => 'pickup',
        'lines' => [['produce_product_id' => $held->produce_product_id, 'grade' => 'A', 'quantity' => 30, 'unit_price' => 500]]], null, $u);
    $short = app(OrderBook::class)->confirm($o, $u);
    expect(array_values($short))->toBe([15.0]);   // only the 15 kg from plot 2 could be reserved
    expect(fn () => app(OrderBook::class)->pack($o->fresh(), [$o->lines[0]->id => [$held->id => 5]]))->toThrow(ValidationException::class);

    // Release needs the permission and a note
    $clerk = sprayer(['View produce', 'Record harvest']);
    $this->actingAs($clerk)->post(route('produce.release', $held), ['release_note' => 'x'])->assertForbidden();
    $this->actingAs($u)->post(route('produce.release', $held), ['release_note' => 'Residue test passed, lab ref NAFDAC-0091'])->assertSessionHasNoErrors();
    expect($held->fresh()->on_hold)->toBeFalse()->and($held->fresh()->hold_released_by)->toBe($u->id);
    app(ProduceLedger::class)->move($held->fresh(), 'sold', 5, sd(), ['unit_price' => 500]);
    expect($held->fresh()->on_hand)->toBe(15.0);

    // Manual hold
    $this->actingAs($u)->post(route('produce.hold', $ok), ['hold_reason' => 'Customer complaint'])->assertSessionHasNoErrors();
    expect($ok->fresh()->on_hold)->toBeTrue();
    $this->actingAs($u)->get(route('produce.show', $held))->assertOk()->assertSee('Residue test passed');
    $this->actingAs($u)->get(route('sprays.index'))->assertOk()->assertSee('On hold', false);

    // After the PHI ends, harvest needs no reason
    $this->actingAs($u)->post(route('harvests.store', $season), ['harvest_date' => sd(), 'rows' => [$rows[1]]])->assertSessionHasNoErrors();
    expect(app(\App\Services\SprayRegister::class)->blocks($season, [$p1->id], sd(5)))->toHaveCount(0)
        ->and(app(\App\Services\SprayRegister::class)->blocks($season, [$p1->id], sd(4)))->toHaveCount(1);
});
