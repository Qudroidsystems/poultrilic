<?php

use App\Models\Market;
use App\Models\MarketItem;
use App\Models\ProduceProduct;
use App\Models\Sale;
use App\Models\User;
use App\Services\AlertCenter;
use App\Services\DiaryRecorder;
use App\Services\MarketBook;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

it('tracks market prices, compares our egg price and warns when we sell below market', function () {
    foreach (['View market prices', 'Record market prices'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u = User::factory()->create();
    $u->givePermissionTo(['View market prices', 'Record market prices']);
    ProduceProduct::firstOrCreate(['code' => 'EGG'], ['name' => 'Eggs', 'category' => 'eggs', 'unit' => 'pieces']);
    $this->actingAs($u)->post(route('market.starter'))->assertSessionHasNoErrors();
    $egg = MarketItem::where('name', 'like', 'Eggs%')->first();
    expect($egg->our_units)->toEqual(30.0);
    $this->actingAs($u)->post(route('market.markets.store'), ['name' => 'Oja Oba', 'town' => 'Akure']);
    $this->actingAs($u)->post(route('market.markets.store'), ['name' => 'Ondo main market', 'town' => 'Ondo']);
    [$a, $b] = Market::orderBy('id')->get()->all();
    $t = Carbon::parse(DiaryRecorder::today());
    $this->actingAs($u)->post(route('market.store'), ['market_item_id' => $egg->id, 'market_id' => $a->id, 'seen_on' => $t->copy()->subDays(28)->toDateString(), 'price' => 4000, 'source' => 'visit']);
    $this->actingAs($u)->post(route('market.store'), ['market_item_id' => $egg->id, 'market_id' => $a->id, 'seen_on' => $t->toDateString(), 'price' => 4600, 'source' => 'visit'])->assertSessionHasNoErrors();
    $this->actingAs($u)->post(route('market.store'), ['market_item_id' => $egg->id, 'market_id' => $b->id, 'seen_on' => $t->copy()->subDays(2)->toDateString(), 'price' => 4400, 'price_high' => 4800, 'source' => 'phone']);

    // We sold at ₦130 an egg = ₦3,900 a crate
    Sale::create(['invoice_number' => 'INV-1', 'sale_date' => $t->toDateString(), 'eggs' => 300, 'price_per_egg' => 130, 'total' => 39000]);
    $r = app(MarketBook::class)->board()->firstWhere('item.id', $egg->id);
    expect($r['avg'])->toEqual(4500.0)->and($r['ours'])->toEqual(3900.0)->and($r['gap'])->toEqual(-13.3)->and($r['high'])->toEqual(4800.0)->and($r['latest'])->toHaveCount(2);
    expect(app(AlertCenter::class)->all(true)->pluck('title')->implode('|'))->toContain('Selling below market');

    $this->actingAs($u)->get(route('market.index'))->assertOk()->assertSee('Oja Oba');
    $this->actingAs($u)->get(route('market.item', $egg))->assertOk();
});
