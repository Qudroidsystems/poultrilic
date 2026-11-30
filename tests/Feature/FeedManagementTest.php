<?php

use App\Models\DailyEntry;
use App\Models\Expense;
use App\Models\FeedFormula;
use App\Models\FeedIngredient;
use App\Models\FeedMixing;
use App\Models\FeedPurchase;
use App\Models\FeedType;
use App\Models\Flock;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WeekEntry;
use App\Services\DiaryRecorder;
use App\Services\FeedBook;
use App\Services\FeedStockService;
use App\Services\Purchasing;
use App\Support\FeedStarter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const FEED_PERMS = ['View feed', 'Create feed', 'Update feed', 'Delete feed', 'Manage feed formulas', 'Mix feed', 'View store'];

function feeder(array $perms = FEED_PERMS): User
{
    $u = User::factory()->create();
    foreach (FEED_PERMS as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo($perms);

    return $u;
}

function fd(int $o = 0): string
{
    return Carbon::parse(DiaryRecorder::today())->addDays($o)->toDateString();
}

function dayFed(Flock $f, string $date, float $bags, int $birds = 1000, int $eggs = 0): DailyEntry
{
    $w = WeekEntry::firstOrCreate(['flock_id' => $f->id, 'week_name' => 'W']);

    return DailyEntry::create(['week_entry_id' => $w->id, 'flock_id' => $f->id, 'day_number' => 1, 'entry_date' => $date, 'daily_feeds' => $bags, 'available_feeds' => 0,
        'total_feeds_consumed' => 0, 'daily_mortality' => 0, 'sick_bay' => 0, 'total_mortality' => 0, 'current_birds' => $birds, 'eggs_produced' => $eggs,
        'daily_egg_production' => '0 Cr 0PC', 'daily_sold_egg' => '0 Cr 0PC', 'total_sold_egg' => '0 Cr 0PC', 'broken_egg' => 0, 'outstanding_egg' => '0 Cr 0PC', 'total_egg_in_farm' => '0 Cr 0PC']);
}

it('seeds starter feed and analyses the example layer formula against its targets', function () {
    $u = feeder();
    $this->actingAs($u)->post(route('feed.starter'))->assertSessionHasNoErrors();
    expect(FeedType::count())->toBe(5)->and(FeedIngredient::count())->toBe(13);
    $f = FeedFormula::first();
    $a = app(FeedBook::class)->analyse($f);
    expect($a['total_kg'])->toBe(1000.0)
        ->and($a['per_kg']['cp'])->toBeGreaterThan(15.9)->toBeLessThan(16.3)
        ->and($a['checks']['cp'])->toBe('ok')->and($a['checks']['ca'])->toBe('ok')->and($a['checks']['avp'])->toBe('ok')
        ->and($a['cost_per_kg'])->toBeNull();   // no prices yet

    FeedIngredient::query()->update(['price_per_kg' => 400]);
    expect(app(FeedBook::class)->analyse($f->fresh())['cost_per_bag'])->toBe(400.0 * 50);

    // Too much of one ingredient is flagged; a total off 1,000 kg too
    $f->lines()->where('feed_ingredient_id', FeedIngredient::where('name', 'Fish meal (65%)')->value('id'))->update(['kg_per_tonne' => 90]);
    $w = app(FeedBook::class)->analyse($f->fresh())['warnings'];
    expect(implode(' ', $w))->toContain('Fish meal (65%) is')->toContain('not 1,000 kg');

    $this->actingAs($u)->get(route('feed.setup'))->assertOk()->assertSee('Layer mash – example');
    $this->actingAs($u)->get(route('feed.formula', $f))->assertOk()->assertSee('Available phosphorus');
});

it('mixes a batch from store ingredients into feed stock with its cost', function () {
    $u = feeder();
    FeedStarter::seed();
    $s = Supplier::create(['name' => 'Grain seller', 'kind' => 'feed_mill']);
    $maize = StoreItem::create(['name' => 'Maize', 'category' => 'feed', 'unit' => 'kg', 'enterprise' => 'poultry']);
    $soy = StoreItem::create(['name' => 'Soybean meal', 'category' => 'feed', 'unit' => 'kg', 'enterprise' => 'poultry']);
    app(Purchasing::class)->receive(null, ['supplier_id' => $s->id, 'received_on' => fd(-5), 'lines' => [
        ['store_item_id' => $maize->id, 'quantity' => 2000, 'unit_cost' => 450], ['store_item_id' => $soy->id, 'quantity' => 500, 'unit_cost' => 900]]], $u);
    FeedIngredient::where('name', 'Maize')->update(['store_item_id' => $maize->id]);
    FeedIngredient::where('name', 'Soybean meal (44%)')->update(['store_item_id' => $soy->id]);
    FeedIngredient::whereNull('store_item_id')->update(['price_per_kg' => 300]);
    $f = FeedFormula::first();

    $this->actingAs($u)->post(route('feed.mix', $f), ['batch_kg' => 500, 'mixed_on' => fd(), 'operator_name' => 'Tunde'])->assertSessionHasNoErrors();
    $m = FeedMixing::first();
    // 500 kg: maize 295.75 kg × 450, soy 60 kg × 900, the other 144.25 kg × 300
    expect($m->bags)->toBe(10.0)->and($m->cost_total)->toBe(round(295.75 * 450 + 60 * 900 + 144.25 * 300, 2))
        ->and($maize->onHand())->toBe(2000 - 295.75)->and($m->number)->toStartWith('MIX-');
    expect(Expense::where('category', 'feed')->where('enterprise', 'poultry')->sum('amount'))->toEqual($m->cost_total);
    expect(app(FeedStockService::class)->snapshot()['purchased'])->toBe(10.0);
    // Average bag cost blends bought and own-mixed bags of the same feed
    FeedPurchase::create(['feed_type_id' => $m->feed_type_id, 'purchase_date' => fd(-1), 'bags' => 10, 'cost_per_bag' => 20000]);
    expect(app(FeedBook::class)->costPerBag($m->feed_type_id))->toBe(round(($m->cost_per_bag * 10 + 200000) / 20, 2));
    $this->actingAs($u)->get(route('feed.mixing', $m))->assertOk()->assertSee('Maize');

    // Ingredients in another unit cannot be mixed by weight
    $maize->update(['unit' => 'bags']);
    $this->actingAs($u)->post(route('feed.mix', $f), ['batch_kg' => 100, 'mixed_on' => fd()])->assertSessionHasErrors('batch_kg');
});

it('splits feeding by the flock\'s feed on each date, and flags a drop in intake', function () {
    $u = feeder();
    FeedStarter::seed();
    $grower = FeedType::where('stage', 'grower')->first();
    $layer = FeedType::where('stage', 'layer')->first();
    $flock = Flock::create(['name' => 'Pen A', 'initial_bird_count' => 1000, 'current_bird_count' => 1000, 'status' => 'active', 'date_of_arrival' => fd(-60), 'age_in_weeks' => 12]);
    FeedPurchase::create(['feed_type_id' => $grower->id, 'purchase_date' => fd(-20), 'bags' => 40, 'cost_per_bag' => 12000]);
    FeedPurchase::create(['feed_type_id' => $layer->id, 'purchase_date' => fd(-20), 'bags' => 60, 'cost_per_bag' => 15000]);
    $this->actingAs($u)->post(route('feed.ration', $flock), ['feed_type_id' => $grower->id, 'from_date' => fd(-20)]);
    $this->actingAs($u)->post(route('feed.ration', $flock), ['feed_type_id' => $layer->id, 'from_date' => fd(-6)]);

    // 14 days: days −13..−7 at 2.4 bags (120 g/bird), days −6..0 at 2.0 bags (100 g/bird); 800 eggs a day
    for ($d = -13; $d <= 0; $d++) {
        dayFed($flock, fd($d), $d <= -7 ? 2.4 : 2.0, 1000, 800);
    }
    $stock = app(FeedBook::class)->stockByType()->keyBy(fn ($b) => $b['type']?->stage);
    expect(round($stock['grower']['used'], 2))->toBe(16.8)->and(round($stock['layer']['used'], 2))->toBe(14.0)->and(round($stock['layer']['on_hand'], 2))->toBe(46.0);

    $layer->update(['target_g_bird_day' => 125]);
    $eff = app(FeedBook::class)->efficiency($flock->fresh(), 2);
    $last = $eff['weeks']->last();
    expect($last['g_bird_day'])->toBe(100.0)->and($last['eggs'])->toBe(5600)->and($last['kg_per_dozen'])->toBe(round(700 / (5600 / 12), 2))
        ->and($last['cost'])->toBe(14 * 15000.0)->and($last['cost_per_crate'])->toBe(round(210000 / (5600 / 30), 2))
        ->and($eff['weeks']->first()['cost'])->toBe(7 * 2.4 * 12000.0)
        ->and($eff['ration']->id)->toBe($layer->id);
    expect($eff['alerts'][0][1])->toContain('Feed intake fell from 120 g to 100 g')
        ->and($eff['alerts'][1][1])->toContain('well below the 125 g');

    $this->actingAs($u)->get(route('feed.efficiency', $flock))->assertOk()->assertSee('Feed intake fell');
    $this->actingAs($u)->get(route('feed.index'))->assertOk()->assertSee('Layer mash')->assertSee('What each flock is eating');
});

it('locks feed purchases that came through a purchase order', function () {
    $u = feeder();
    FeedStarter::seed();
    $item = StoreItem::create(['name' => 'Layer mash 25kg', 'category' => 'feed', 'unit' => 'bags', 'enterprise' => 'poultry', 'is_feed' => true]);
    FeedType::where('stage', 'layer')->update(['store_item_id' => $item->id]);
    $s = Supplier::create(['name' => 'Mill', 'kind' => 'feed_mill']);
    app(Purchasing::class)->receive(null, ['supplier_id' => $s->id, 'received_on' => fd(), 'lines' => [['store_item_id' => $item->id, 'quantity' => 30, 'unit_cost' => 15000]]], $u);
    $p = FeedPurchase::first();
    expect($p->feed_type_id)->toBe(FeedType::where('stage', 'layer')->value('id'));
    $this->actingAs($u)->put(route('feed.update', $p), ['purchase_date' => fd(), 'bags' => 1, 'cost_per_bag' => 1])->assertSessionHasErrors('feed');
    $this->actingAs($u)->delete(route('feed.destroy', $p))->assertSessionHasErrors('feed');
});
