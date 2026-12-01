<?php

use App\Models\DailyEntry;
use App\Models\Expense;
use App\Models\FeedPurchase;
use App\Models\Flock;
use App\Models\LossEvent;
use App\Models\ProduceLot;
use App\Models\ProduceProduct;
use App\Models\StockCount;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WeekEntry;
use App\Services\DiaryRecorder;
use App\Services\FeedStockService;
use App\Services\LossBook;
use App\Services\ProduceLedger;
use App\Services\Purchasing;
use App\Support\FarmSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function lossuser(): User
{
    $u = User::factory()->create();
    foreach (['View losses', 'Record losses', 'Manage losses'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo(['View losses', 'Record losses', 'Manage losses']);

    return $u;
}

function ld(int $o = 0): string
{
    return Carbon::parse(DiaryRecorder::today())->addDays($o)->toDateString();
}

function layDay(Flock $f, string $date, int $eggs, int $sold = 0): DailyEntry
{
    $w = WeekEntry::firstOrCreate(['flock_id' => $f->id, 'week_name' => 'W']);

    return DailyEntry::create(['week_entry_id' => $w->id, 'flock_id' => $f->id, 'day_number' => 1, 'entry_date' => $date, 'daily_feeds' => 2, 'available_feeds' => 0,
        'total_feeds_consumed' => 0, 'daily_mortality' => 0, 'sick_bay' => 0, 'total_mortality' => 0, 'current_birds' => 1000, 'eggs_produced' => $eggs, 'eggs_sold' => $sold,
        'daily_egg_production' => '0 Cr 0PC', 'daily_sold_egg' => '0 Cr 0PC', 'total_sold_egg' => '0 Cr 0PC', 'broken_egg' => 0, 'outstanding_egg' => '0 Cr 0PC', 'total_egg_in_farm' => '0 Cr 0PC']);
}

it('counts eggs and birds against the records, corrects them and opens a loss case for a shortage', function () {
    $u = lossuser();
    $a = Flock::create(['name' => 'Pen A', 'initial_bird_count' => 1000, 'current_bird_count' => 1000, 'status' => 'active', 'date_of_arrival' => ld(-200), 'age_in_weeks' => 18]);
    $b = Flock::create(['name' => 'Pen B', 'initial_bird_count' => 500, 'current_bird_count' => 500, 'status' => 'active', 'date_of_arrival' => ld(-200), 'age_in_weeks' => 18]);
    layDay($a, ld(-1), 900, 300); layDay($a, ld(), 900, 600);      // A: 900 eggs on the records
    layDay($b, ld(-1), 450, 150); layDay($b, ld(), 450, 300);      // B: 450
    $book = app(LossBook::class);
    expect($book->expected('eggs', [])['qty'])->toBe(1350.0);

    // 1,230 counted → 120 short, split 80 / 40 by each flock's stock, valued at the egg price
    $this->actingAs($u)->post(route('losses.counts.store'), ['counted_on' => ld(), 'item_type' => 'eggs', 'counted' => 1230, 'counted_by' => 'Bola', 'witness' => 'Tunde'])->assertSessionHasNoErrors();
    $c = StockCount::first();
    expect($c->difference)->toBe(-120.0)->and($c->value_difference)->toEqual(-120 * FarmSettings::eggPrice())->and($c->loss->kind)->toBe('missing')->and($c->loss->number)->toStartWith('LOSS-');
    expect(DailyEntry::where('flock_id', $a->id)->whereDate('entry_date', ld())->value('eggs_missing'))->toBe(80)
        ->and(DailyEntry::where('flock_id', $b->id)->whereDate('entry_date', ld())->value('eggs_missing'))->toBe(40)
        ->and($book->expected('eggs', [])['qty'])->toBe(1230.0);

    // Birds: 993 counted in Pen A → 7 stolen/missing on today's record, bird count follows
    $this->actingAs($u)->post(route('losses.counts.store'), ['counted_on' => ld(), 'item_type' => 'birds', 'flock_id' => $a->id, 'counted' => 993, 'counted_by' => 'Bola'])->assertSessionHasNoErrors();
    expect($a->fresh()->current_bird_count)->toBe(993)->and(DailyEntry::where('flock_id', $a->id)->whereDate('entry_date', ld())->value('birds_stolen'))->toBe(7);

    // A count on a day without a daily record is refused
    $this->actingAs($u)->post(route('losses.counts.store'), ['counted_on' => ld(-3), 'item_type' => 'birds', 'flock_id' => $a->id, 'counted' => 990, 'counted_by' => 'Bola'])->assertSessionHasErrors('counted_on');

    // A record error is not a loss
    $this->actingAs($u)->post(route('losses.counts.store'), ['counted_on' => ld(), 'item_type' => 'eggs', 'counted' => 1200, 'counted_by' => 'Bola', 'not_a_loss' => 1, 'explanation' => 'Sale of 1 crate not entered']);
    expect(LossEvent::count())->toBe(2);

    $this->actingAs($u)->get(route('losses.index'))->assertOk()->assertSee('Eggs in the egg store')->assertSee('Sale of 1 crate not entered');
    $this->actingAs($u)->get(route('losses.expected', ['item_type' => 'birds', 'flock_id' => $a->id]))->assertJson(['qty' => 993, 'unit' => 'birds']);
});

it('records theft and other losses, taking them off the right records', function () {
    $u = lossuser();
    // Store item theft → store shortage expense at cost
    $item = StoreItem::create(['name' => 'Knapsack sprayer nozzle', 'category' => 'equipment', 'unit' => 'pieces', 'enterprise' => 'general']);
    app(Purchasing::class)->receive(null, ['supplier_id' => Supplier::create(['name' => 'Agro shop'])->id, 'received_on' => ld(-5), 'lines' => [['store_item_id' => $item->id, 'quantity' => 10, 'unit_cost' => 1500]]], $u);
    $this->actingAs($u)->post(route('losses.store'), ['found_on' => ld(), 'kind' => 'theft', 'item_type' => 'store', 'store_item_id' => $item->id, 'quantity' => 3, 'adjust_stock' => 1,
        'reported_to_police' => 1, 'police_reference' => 'AK/221/26', 'suspected' => 'Store door found unlocked'])->assertRedirect();
    $l = LossEvent::first();
    expect($item->onHand())->toBe(7.0)->and($l->value)->toEqual(4500)->and($l->expense->amount)->toEqual(4500)->and($l->stock_adjusted)->toBeTrue();
    $this->actingAs($u)->post(route('losses.store'), ['found_on' => ld(), 'kind' => 'theft', 'item_type' => 'store', 'store_item_id' => $item->id, 'quantity' => 50, 'adjust_stock' => 1])->assertSessionHasErrors('quantity');

    // Feed: a no-cost stock adjustment (already charged when bought)
    FeedPurchase::create(['purchase_date' => ld(-10), 'bags' => 40, 'cost_per_bag' => 15000]);
    $before = app(FeedStockService::class)->snapshot()['on_hand'];
    $this->actingAs($u)->post(route('losses.store'), ['found_on' => ld(), 'kind' => 'theft', 'item_type' => 'feed', 'quantity' => 2, 'adjust_stock' => 1]);
    expect(app(FeedStockService::class)->snapshot()['on_hand'])->toBe($before - 2)->and(FeedPurchase::where('vendor', 'Stock adjustment')->value('cost_per_bag'))->toEqual(0)->and(Expense::where('category', 'feed')->count())->toBe(0);

    // Produce lot spoilage → spoiled movement
    $p = ProduceProduct::create(['name' => 'Tomatoes', 'code' => 'TOM', 'category' => 'crop', 'unit' => 'kg', 'default_price' => 800]);
    $lot = app(ProduceLedger::class)->createLot($p, ['grade' => 'A', 'produced_on' => ld(-2)], 100, $u->id);
    $this->actingAs($u)->post(route('losses.store'), ['found_on' => ld(), 'kind' => 'spoilage', 'item_type' => 'produce', 'produce_lot_id' => $lot->id, 'quantity' => 12, 'adjust_stock' => 1]);
    expect($lot->fresh()->on_hand)->toBe(88.0)->and(LossEvent::latest('id')->first()->value)->toEqual(9600)->and($lot->movements()->reorder()->latest('id')->first()->type)->toBe('spoiled');

    // Cash shortage → expense; equipment → value only
    $this->actingAs($u)->post(route('losses.store'), ['found_on' => ld(), 'kind' => 'fraud', 'item_type' => 'cash', 'quantity' => 15000, 'description' => 'Egg sales cash short']);
    expect(Expense::where('description', 'like', 'Cash loss%')->value('amount'))->toEqual(15000);
    $this->actingAs($u)->post(route('losses.store'), ['found_on' => ld(), 'kind' => 'theft', 'item_type' => 'equipment', 'item_name' => 'Generator battery', 'quantity' => 1, 'unit' => 'pieces', 'unit_value' => 45000]);
    $bat = LossEvent::latest('id')->first();
    expect($bat->value)->toEqual(45000)->and($bat->stock_adjusted)->toBeFalse();

    // Close with recovery: net value falls
    $this->actingAs($u)->post(route('losses.close', $l), ['action_taken' => 'Padlock replaced; 2 nozzles found in the bush', 'recovered_quantity' => 2])->assertSessionHasNoErrors();
    expect($l->fresh()->status)->toBe('closed')->and($l->fresh()->netValue())->toEqual(1500);

    $this->actingAs($u)->get(route('losses.show', $l))->assertOk()->assertSee('AK/221/26')->assertSee('Padlock replaced');
    $this->actingAs($u)->get(route('losses.index', ['status' => 'all']))->assertOk()->assertSee('Generator battery');
});
