<?php

use App\Models\CropSeason;
use App\Models\Expense;
use App\Models\FeedPurchase;
use App\Models\PurchaseOrder;
use App\Models\StoreBatch;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\DiaryRecorder;
use App\Services\InputStore;
use App\Services\Purchasing;
use App\Support\FarmSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const BUY_PERMS = ['View purchases', 'Create purchases', 'Approve purchases', 'Receive goods', 'Record supplier payment', 'View store', 'Issue from store', 'Manage store', 'View feed'];

function buyer(array $perms = BUY_PERMS): User
{
    $u = User::factory()->create();
    foreach (BUY_PERMS as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo($perms);

    return $u;
}

function agro(): Supplier
{
    return Supplier::create(['name' => 'Akure Agro Ventures', 'kind' => 'agro_dealer', 'payment_terms_days' => 14]);
}

function item(string $name, string $cat = 'fungicide', string $unit = 'kg', array $x = []): StoreItem
{
    return StoreItem::create($x + ['name' => $name, 'category' => $cat, 'unit' => $unit, 'enterprise' => 'crops']);
}

function d(int $offset = 0): string
{
    return Carbon::parse(DiaryRecorder::today())->addDays($offset)->toDateString();
}

it('takes a purchase order through approval, a part delivery with rejects, the rest, a bill with a price change, and payment', function () {
    $clerk = buyer(['View purchases', 'Create purchases', 'Receive goods', 'View store']);
    $boss = buyer();
    $s = agro();
    $manco = item('Mancozeb 80WP');
    $npk = item('NPK 15-15-15', 'fertiliser', 'bags', ['reorder_level' => 5]);
    $b = app(Purchasing::class);

    $po = $b->saveOrder(['supplier_id' => $s->id, 'ordered_on' => d(-3), 'delivery_cost' => 5000, 'lines' => [
        ['store_item_id' => $manco->id, 'quantity' => 10, 'unit_price' => 6500],
        ['store_item_id' => $npk->id, 'quantity' => 20, 'unit_price' => 28000],
        ['description' => 'Delivery of goods to farm', 'quantity' => 0],   // ignored
    ]], null, $clerk);
    expect($po->total)->toBe(65000 + 560000 + 5000.0)->and($po->lines)->toHaveCount(2)->and($po->po_number)->toStartWith('PO-');

    // Above the ₦200,000 approval limit: the clerk cannot place it, the manager can
    $this->actingAs($clerk)->post(route('purchases.orders.place', $po))->assertSessionHasErrors('order');
    $this->actingAs($boss)->post(route('purchases.orders.place', $po))->assertSessionHasNoErrors();
    expect($po->fresh()->status)->toBe('ordered');

    // Delivery 1: Mancozeb 8 good + 2 turned back; NPK 12 bags
    [$lm, $ln] = [$po->lines[0], $po->lines[1]];
    $this->actingAs($clerk)->post(route('purchases.receipts.store'), ['purchase_order_id' => $po->id, 'received_on' => d(-2), 'lines' => [
        ['purchase_order_line_id' => $lm->id, 'quantity' => 8, 'rejected_quantity' => 2, 'reject_reason' => 'Torn packs', 'unit_cost' => 6500, 'batch_no' => 'MZ-77'],
        ['purchase_order_line_id' => $ln->id, 'quantity' => 12, 'unit_cost' => 28000],
    ]])->assertSessionHasErrors('lines.0.expires_on');   // fungicide needs an expiry date
    $this->actingAs($clerk)->post(route('purchases.receipts.store'), ['purchase_order_id' => $po->id, 'received_on' => d(-2), 'lines' => [
        ['purchase_order_line_id' => $lm->id, 'quantity' => 8, 'rejected_quantity' => 2, 'reject_reason' => 'Torn packs', 'unit_cost' => 6500, 'batch_no' => 'MZ-77', 'expires_on' => d(300)],
        ['purchase_order_line_id' => $ln->id, 'quantity' => 12, 'unit_cost' => 28000],
    ]])->assertSessionHasNoErrors();
    expect($po->fresh()->status)->toBe('part_received')->and($manco->onHand())->toBe(8.0)->and($npk->onHand())->toBe(12.0)
        ->and($manco->value())->toBe(52000.0);

    // Cannot receive more than is still due
    expect(fn () => $b->receive($po->fresh(), ['received_on' => d(-1), 'lines' => [['purchase_order_line_id' => $ln->id, 'quantity' => 9]]], $clerk))->toThrow(ValidationException::class);
    $b->receive($po->fresh(), ['received_on' => d(-1), 'lines' => [['purchase_order_line_id' => $ln->id, 'quantity' => 8]]], $clerk);
    expect($po->fresh()->status)->toBe('part_received');   // 2 Mancozeb still due
    $b->close($po->fresh(), 'Supplier has no more Mancozeb');
    expect($po->fresh()->status)->toBe('closed');

    // Bill from what was received; supplier charged ₦29,000 a bag for NPK
    $lines = $b->billableLines($po->fresh('lines'));
    expect(collect($lines)->pluck('quantity')->all())->toBe([8.0, 20.0]);
    $lines[1]['unit_price'] = 29000;
    $bill = $b->saveBill(['supplier_id' => $s->id, 'purchase_order_id' => $po->id, 'supplier_invoice_no' => 'AAV-1182', 'bill_date' => d(-1), 'delivery_cost' => 5000, 'lines' => $lines], null, $clerk);
    expect($bill->total)->toBe(52000 + 580000 + 5000.0)->and($bill->due_on->toDateString())->toBe(Carbon::parse(d(-1))->addDays(14)->toDateString());
    $checks = $b->checks($bill);
    expect(array_values($checks))->toHaveCount(1)->and(array_values($checks)[0])->toContain('differs from the order price');

    $this->actingAs($clerk)->post(route('purchases.bills.post', $bill))->assertForbidden();
    $this->actingAs($boss)->post(route('purchases.bills.post', $bill))->assertSessionHasErrors('bill');
    $this->actingAs($boss)->post(route('purchases.bills.post', $bill), ['accept' => 1])->assertSessionHasNoErrors();
    expect($bill->fresh()->status)->toBe('posted')
        ->and(StoreBatch::where('store_item_id', $npk->id)->pluck('unit_cost')->unique()->all())->toBe([29000.0])   // repriced
        ->and(Expense::where('category', 'transport')->sum('amount'))->toEqual(5000)                           // only the delivery charge is an expense now
        ->and($po->fresh()->lines[1]->billed_quantity)->toBe(20.0);

    // A second copy of the same invoice is flagged
    $dupe = $b->saveBill(['supplier_id' => $s->id, 'supplier_invoice_no' => 'AAV-1182', 'bill_date' => d(-1), 'lines' => [['description' => 'x', 'quantity' => 1, 'unit_price' => 1]]], null, $clerk);
    expect($b->checks($dupe))->toHaveKey(0);

    // Pay part, then too much is refused, then an advance is used for the rest
    $this->actingAs($boss)->post(route('suppliers.payments.store', $s), ['supplier_bill_id' => $bill->id, 'paid_on' => d(), 'amount' => 400000, 'method' => 'transfer'])->assertSessionHasNoErrors();
    $this->actingAs($boss)->post(route('suppliers.payments.store', $s), ['supplier_bill_id' => $bill->id, 'paid_on' => d(), 'amount' => 300000, 'method' => 'transfer'])->assertSessionHasErrors('amount');
    $adv = $b->pay($s, ['paid_on' => d(), 'amount' => 250000, 'method' => 'transfer'], null, $boss);
    $b->applyAdvance($adv, $bill->fresh());
    expect($bill->fresh()->paymentStatus())->toBe('paid')
        ->and($s->payments()->whereNull('supplier_bill_id')->sum('amount'))->toEqual(13000)   // 250,000 − 237,000 left as advance
        ->and($s->balance())->toBe(-13000.0);

    $st = $b->statement($s, d(-30), d());
    expect($st['closing'])->toBe(-13000.0)->and($st['advances'])->toBe(13000.0);
    foreach ([route('purchases.index'), route('purchases.orders.show', $po), route('purchases.bills.show', $bill), route('suppliers.show', $s),
        route('purchases.receipts.index'), route('purchases.bills.index'), route('suppliers.index'), route('purchases.orders.pdf', $po)] as $url) {
        $this->actingAs($boss)->get($url)->assertOk();
    }
    $this->actingAs($boss)->get(route('suppliers.index'))->assertSee('<input name="name" class="form-control form-control-sm" value=""', false);
});

it('issues stock first-to-expire, charges the crop season, refuses expired stock, and records the land area', function () {
    $u = buyer();
    $s = agro();
    $m = item('Cobra 26 F1 seed', 'seeds', 'packs');
    $season = CropSeason::create(['crop_id' => \App\Models\Crop::create(['name' => 'Tomato', 'slug' => 'tomato'])->id, 'name' => 'Tomato trial 2026', 'type' => 'trial']);
    $land = \App\Models\LandUnit::create(['name' => 'Block 1', 'kind' => 'block', 'area_value' => 0.25, 'area_unit' => 'acre']);
    $b = app(Purchasing::class);
    $b->receive(null, ['supplier_id' => $s->id, 'received_on' => d(-40), 'lines' => [
        ['store_item_id' => $m->id, 'quantity' => 3, 'unit_cost' => 6000, 'batch_no' => 'OLD', 'expires_on' => d(-1)],     // already expired
        ['store_item_id' => $m->id, 'quantity' => 5, 'unit_cost' => 6400, 'batch_no' => 'B', 'expires_on' => d(200)],
        ['store_item_id' => $m->id, 'quantity' => 5, 'unit_cost' => 7000, 'batch_no' => 'A', 'expires_on' => d(60)],
    ]], $u);

    $this->actingAs($u)->post(route('store.issue'), ['store_item_id' => $m->id, 'moved_on' => d(), 'quantity' => 7, 'enterprise' => 'crops'])->assertSessionHasErrors('crop_season_id');
    $this->actingAs($u)->post(route('store.issue'), ['store_item_id' => $m->id, 'moved_on' => d(), 'quantity' => 7, 'enterprise' => 'crops',
        'crop_season_id' => $season->id, 'land_unit_id' => $land->id, 'reason' => 'Gap filling'])->assertSessionHasNoErrors();
    $e = Expense::latest('id')->first();
    expect($e->amount)->toEqual(5 * 7000 + 2 * 6400)          // batch A expires first, then B; the expired batch is skipped
        ->and($e->crop_season_id)->toBe($season->id)->and($e->enterprise)->toBe('crops')->and($e->category)->toBe('seeds');
    $mv = \App\Models\StoreMovement::where('type', 'issued')->get();
    expect($mv->pluck('area_m2')->unique()->all())->toBe([round(0.25 * 4046.8564224, 2)]);

    // Only 3 left that can be issued (plus 3 expired)
    expect(fn () => app(InputStore::class)->issue($m, 4, d(), ['enterprise' => 'general'], $u))->toThrow(ValidationException::class, 'past its expiry');

    // Write off the expired batch; it becomes a loss
    $old = StoreBatch::where('batch_no', 'OLD')->first();
    $this->actingAs($u)->post(route('store.write-off', $old), ['quantity' => 3, 'moved_on' => d(), 'reason' => 'Expired'])->assertSessionHasNoErrors();
    expect($old->fresh()->remaining)->toBe(0.0)->and(Expense::where('description', 'like', 'Written off%')->sum('amount'))->toEqual(18000);

    // Count finds 2 instead of 3: shortfall charged; then a surplus count adds stock back
    $this->actingAs($u)->post(route('store.count', $m), ['counted' => 2, 'moved_on' => d(), 'reason' => 'Month-end'])->assertSessionHasNoErrors();
    expect($m->onHand())->toBe(2.0)->and(Expense::where('description', 'like', 'Store count shortfall%')->sum('amount'))->toEqual(6400);
    app(InputStore::class)->count($m, 4, d(), 'Found two packs', $u);
    expect($m->onHand())->toBe(4.0);

    $this->actingAs($u)->get(route('store.index'))->assertOk()->assertSee('Cobra 26')
        ->assertSee('<input name="name" class="form-control form-control-sm" value=""', false);   // the add form starts empty
    $this->actingAs($u)->get(route('store.show', $m))->assertOk()->assertSee('Gap filling');
});

it('receives feed into the feed register with its expense, and the bill price flows into it', function () {
    $u = buyer();
    $mill = Supplier::create(['name' => 'Ondo Feed Mill', 'kind' => 'feed_mill']);
    $feed = item('Layer mash (25 kg)', 'feed', 'bags', ['is_feed' => true, 'enterprise' => 'poultry']);
    $b = app(Purchasing::class);
    $po = $b->saveOrder(['supplier_id' => $mill->id, 'ordered_on' => d(), 'lines' => [['store_item_id' => $feed->id, 'quantity' => 40, 'unit_price' => 4500]]], null, $u);
    $b->place($po, $u);
    $b->receive($po->fresh(), ['received_on' => d(), 'lines' => [['purchase_order_line_id' => $po->lines[0]->id, 'quantity' => 40]]], $u);
    $fp = FeedPurchase::first();
    expect($fp->bags)->toEqual(40)->and((float) $fp->cost_per_bag)->toBe(4500.0)->and($fp->expense->amount)->toEqual(180000)
        ->and($fp->expense->enterprise)->toBe('poultry')->and(StoreBatch::count())->toBe(0);

    $lines = $b->billableLines($po->fresh('lines'));
    $lines[0]['unit_price'] = 4600;
    $bill = $b->saveBill(['supplier_id' => $mill->id, 'purchase_order_id' => $po->id, 'bill_date' => d(), 'lines' => $lines], null, $u);
    $b->post($bill, $u, true);
    expect($fp->fresh()->expense->amount)->toEqual(184000)->and(Expense::count())->toBe(1);   // repriced, not doubled

    // Feed cannot be issued from the store
    expect(fn () => app(InputStore::class)->issue($feed, 1, d(), [], $u))->toThrow(ValidationException::class);
});

it('expenses services on a bill to the chosen flock or season, and voiding removes them', function () {
    $u = buyer();
    $s = Supplier::create(['name' => 'Tractor Hire Ondo', 'kind' => 'services']);
    $season = CropSeason::create(['crop_id' => \App\Models\Crop::create(['name' => 'Tomato', 'slug' => 'tomato'])->id, 'name' => 'Tomato trial', 'type' => 'trial']);
    $b = app(Purchasing::class);
    $this->actingAs($u)->post(route('purchases.bills.store'), ['supplier_id' => $s->id, 'bill_date' => d(), 'lines' => [
        ['description' => 'Ploughing and harrowing, 2 acres', 'quantity' => 2, 'unit' => 'acres', 'unit_price' => 35000, 'category' => 'land', 'enterprise' => 'crops', 'crop_season_id' => $season->id],
    ]])->assertSessionHasNoErrors();
    $bill = SupplierBill::first();
    expect($b->checks($bill))->toBe([]);
    $this->actingAs($u)->post(route('purchases.bills.post', $bill))->assertSessionHasNoErrors();
    $e = Expense::first();
    expect($e->amount)->toEqual(70000)->and($e->crop_season_id)->toBe($season->id)->and($e->vendor)->toBe('Tractor Hire Ondo')->and($e->category)->toBe('land');

    $this->actingAs($u)->post(route('purchases.bills.void', $bill))->assertSessionHasNoErrors();
    expect($bill->fresh()->status)->toBe('void')->and(Expense::count())->toBe(0);
});

it('suggests a reorder for low items and blocks reserved behaviour for non-approvers', function () {
    $u = buyer();
    $s = agro();
    $trays = item('Egg trays (30)', 'packaging', 'pieces', ['reorder_level' => 200, 'reorder_quantity' => 1000, 'preferred_supplier_id' => $s->id, 'enterprise' => 'poultry']);
    app(Purchasing::class)->receive(null, ['supplier_id' => $s->id, 'received_on' => d(), 'lines' => [['store_item_id' => $trays->id, 'quantity' => 150, 'unit_cost' => 120]]], $u);
    expect($trays->isLow())->toBeTrue();
    $this->actingAs($u)->get(route('purchases.orders.create', ['low' => 1, 'supplier' => $s->id]))->assertOk()->assertSee('value="1000"', false);

    FarmSettings::set(['po_approval_limit' => 1000000]);
    $clerk = buyer(['View purchases', 'Create purchases']);
    $po = app(Purchasing::class)->saveOrder(['supplier_id' => $s->id, 'ordered_on' => d(), 'lines' => [['store_item_id' => $trays->id, 'quantity' => 1000, 'unit_price' => 120]]], null, $clerk);
    $this->actingAs($clerk)->post(route('purchases.orders.place', $po))->assertSessionHasNoErrors();   // under the raised limit
    $this->actingAs($clerk)->post(route('store.issue'), ['store_item_id' => $trays->id, 'moved_on' => d(), 'quantity' => 1, 'enterprise' => 'poultry'])->assertForbidden();
});
