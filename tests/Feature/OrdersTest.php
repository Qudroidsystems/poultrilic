<?php

use App\Models\Customer;
use App\Models\DiaryEntry;
use App\Models\Order;
use App\Models\ProduceLot;
use App\Models\ProducePrice;
use App\Models\ProduceProduct;
use App\Models\Sale;
use App\Models\StandingOrder;
use App\Models\User;
use App\Services\DiaryRecorder;
use App\Services\OrderBook;
use App\Services\ProduceLedger;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const ORDER_PERMS = ['View orders', 'Create orders', 'Confirm orders', 'Pack and dispatch orders', 'Record order payment', 'Manage prices',
    'View produce', 'Move produce', 'View customer', 'Create customer', 'Update customer', 'View sale', 'View diary'];

function orderUser(array $perms = ORDER_PERMS): User
{
    $user = User::factory()->create();
    foreach (array_merge(ORDER_PERMS, ['Override credit limit']) as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $user->givePermissionTo($perms);

    return $user;
}

function tomatoes(): ProduceProduct
{
    return ProduceProduct::create(['name' => 'Tomatoes', 'code' => 'TOM', 'category' => 'crop', 'unit' => 'kg', 'grades' => ['A', 'B'], 'shelf_life_days' => 10, 'default_price' => 600, 'active' => true]);
}

function lot(ProduceProduct $p, string $grade, float $kg, int $daysAgo): ProduceLot
{
    return app(ProduceLedger::class)->createLot($p, ['grade' => $grade, 'produced_on' => Carbon::parse(DiaryRecorder::today())->subDays($daysAgo)->toDateString()], $kg, null, 'X');
}

function draft(User $user, Customer $c, ProduceProduct $p, array $lines, array $extra = []): Order
{
    return app(OrderBook::class)->save($extra + ['customer_id' => $c->id, 'ordered_on' => DiaryRecorder::today(), 'delivery_method' => 'delivery',
        'lines' => collect($lines)->map(fn ($l) => ['produce_product_id' => $p->id] + $l)->all()], null, $user);
}

it('prices a new order from the most specific price list row and totals it', function () {
    $user = orderUser();
    $p = tomatoes();
    $w = Customer::create(['name' => 'Mama Tolu', 'kind' => 'wholesaler', 'address' => 'Oja Oba, Akure']);
    $r = Customer::create(['name' => 'Shop', 'kind' => 'retailer']);
    ProducePrice::create(['produce_product_id' => $p->id, 'unit_price' => 700]);
    ProducePrice::create(['produce_product_id' => $p->id, 'customer_kind' => 'wholesaler', 'unit_price' => 550]);
    ProducePrice::create(['produce_product_id' => $p->id, 'customer_kind' => 'wholesaler', 'grade' => 'B', 'unit_price' => 400]);
    ProducePrice::create(['produce_product_id' => $p->id, 'customer_kind' => 'wholesaler', 'unit_price' => 999, 'effective_from' => Carbon::parse(DiaryRecorder::today())->addDays(5)]);

    $o = draft($user, $w, $p, [['grade' => 'A', 'quantity' => 100], ['grade' => 'B', 'quantity' => 50]], ['delivery_fee' => 2000, 'discount' => 500]);
    expect($o->lines->pluck('unit_price')->all())->toBe([550.0, 400.0])
        ->and($o->total)->toBe(55000.0 + 20000 + 2000 - 500)
        ->and($o->status)->toBe('draft')
        ->and($o->order_number)->toStartWith('ORD-')
        ->and($o->delivery_address)->toBe('Oja Oba, Akure');

    $o2 = draft($user, $r, $p, [['grade' => 'A', 'quantity' => 10], ['grade' => 'A', 'quantity' => 1, 'unit_price' => 800]]);
    expect($o2->lines->pluck('unit_price')->all())->toBe([700.0, 800.0]);
    ProducePrice::query()->delete();
    expect(draft($user, $r, $p, [['quantity' => 1]])->lines->first()->unit_price)->toBe(600.0);   // product default
});

it('reserves the first-to-expire lots on confirm, protects them from other sales, and reports what is short', function () {
    $user = orderUser();
    $p = tomatoes();
    $c = Customer::create(['name' => 'Hotel', 'kind' => 'institution']);
    $old = lot($p, 'A', 30, 4);
    $new = lot($p, 'A', 50, 1);
    lot($p, 'B', 40, 3);

    $o = draft($user, $c, $p, [['grade' => 'A', 'quantity' => 100]]);
    $short = app(OrderBook::class)->confirm($o, $user);
    $o->refresh()->load('lines.allocations');

    expect($o->status)->toBe('confirmed')
        ->and($o->lines[0]->allocations->pluck('quantity', 'produce_lot_id')->all())->toBe([$old->id => 30.0, $new->id => 50.0])
        ->and(array_values($short))->toBe([20.0])
        ->and($new->fresh()->available())->toBe(0.0);

    // A walk-in sale cannot take stock that is reserved
    expect(fn () => app(ProduceLedger::class)->move($new->fresh(), 'sold', 5, DiaryRecorder::today()))->toThrow(ValidationException::class);

    // More comes in: reserve again tops up the short line
    $later = lot($p, 'A', 25, 0);
    expect(app(OrderBook::class)->reserve($o->fresh()))->toBe([])
        ->and($later->fresh()->available())->toBe(5.0);

    // Reopening releases everything
    app(OrderBook::class)->reopen($o->fresh());
    expect($old->fresh()->available())->toBe(30.0)->and($o->fresh()->status)->toBe('draft');
});

it('blocks confirming over the credit limit unless a manager approves', function () {
    $clerk = orderUser();
    $manager = orderUser(array_merge(ORDER_PERMS, ['Override credit limit']));
    $p = tomatoes();
    lot($p, 'A', 500, 1);
    $c = Customer::create(['name' => 'Iya Basira', 'kind' => 'wholesaler', 'credit_limit' => 50000, 'payment_terms_days' => 14]);
    Sale::create(['invoice_number' => 'INV-2026-0001', 'customer_id' => $c->id, 'sale_date' => DiaryRecorder::today(), 'eggs' => 120, 'price_per_egg' => 250, 'total' => 30000]);

    $o = draft($clerk, $c, $p, [['grade' => 'A', 'quantity' => 40, 'unit_price' => 600]]);   // 24,000 → 54,000 > 50,000
    $this->actingAs($clerk)->post(route('orders.confirm', $o))->assertSessionHasErrors('credit');
    expect($o->fresh()->status)->toBe('draft');

    $this->actingAs($clerk)->post(route('orders.confirm', $o), ['override' => 1])->assertSessionHasErrors('credit');
    $this->actingAs($manager)->post(route('orders.confirm', $o), ['override' => 1])->assertSessionHasNoErrors();
    expect($o->fresh()->status)->toBe('confirmed')->and($o->fresh()->credit_override_by)->toBe($manager->id);

    // Confirmed but not invoiced orders count against the limit
    $credit = app(OrderBook::class)->credit($c->fresh());
    expect($credit['owed'])->toBe(30000.0)->and($credit['committed'])->toBe(24000.0)->and($credit['available'])->toBe(-4000.0);
});

it('takes an order through pack, dispatch, delivery with a reject, and payment', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:00', 'Africa/Lagos'));
    $user = orderUser();
    $p = tomatoes();
    $a1 = lot($p, 'A', 30, 3);
    $a2 = lot($p, 'A', 60, 1);
    $c = Customer::create(['name' => 'Mama Tolu', 'kind' => 'wholesaler', 'payment_terms_days' => 7, 'address' => 'Akure']);
    Sale::create(['invoice_number' => 'INV-2026-0007', 'customer_id' => null, 'sale_date' => '2026-12-01', 'eggs' => 30, 'price_per_egg' => 250, 'total' => 7500]);

    $o = draft($user, $c, $p, [['grade' => 'A', 'quantity' => 80, 'unit_price' => 500]], ['delivery_fee' => 1000]);
    $this->actingAs($user)->post(route('orders.confirm', $o))->assertSessionHasNoErrors();

    // Store packs 28 from the old lot and 50 from the newer one (78 kg)
    $this->actingAs($user)->post(route('orders.pack', $o), ['picks' => [$o->lines[0]->id => [$a1->id => 28, $a2->id => 50]]])->assertSessionHasNoErrors();
    $o->refresh();
    expect($o->status)->toBe('packed')->and($o->total)->toBe(78 * 500 + 1000.0);

    // Packing more than is free fails
    $this->actingAs($user)->post(route('orders.pack', $o), ['picks' => [$o->lines[0]->id => [$a1->id => 31]]])->assertSessionHasErrors('picks');

    $this->actingAs($user)->post(route('orders.dispatch', $o), ['dispatched_on' => '2026-12-10', 'driver' => 'Sunday', 'vehicle' => 'AKR 123 XY'])->assertSessionHasNoErrors();
    $o->refresh();
    expect($o->status)->toBe('dispatched')
        ->and($o->invoice_number)->toBe('INV-2026-0008')      // continues the egg invoice sequence
        ->and($o->payment_due_on->toDateString())->toBe('2026-12-17')
        ->and($a1->fresh()->on_hand)->toBe(2.0)->and($a2->fresh()->on_hand)->toBe(10.0)
        ->and(DiaryEntry::where('activity_type', 'delivery')->first()->workers->first()->name)->toBe('Sunday');
    expect($a2->fresh()->movements->where('type', 'sold')->first()->order_id)->toBe($o->id);

    // Buyer rejects 8 kg, which comes back to the newer lot first
    $this->actingAs($user)->post(route('orders.deliver', $o), ['delivered_on' => '2026-12-10', 'received_by' => 'Tolu', 'accepted' => [$o->lines[0]->id => 70],
        'rejects_to' => 'stock'])->assertSessionHasErrors('reject_reason');
    $this->actingAs($user)->post(route('orders.deliver', $o), ['delivered_on' => '2026-12-10', 'received_by' => 'Tolu', 'accepted' => [$o->lines[0]->id => 70],
        'rejects_to' => 'stock', 'reject_reason' => 'Bruised'])->assertSessionHasNoErrors();
    $o->refresh();
    expect($o->status)->toBe('delivered')->and($o->total)->toBe(70 * 500 + 1000.0)->and($a2->fresh()->on_hand)->toBe(18.0);

    // Payments: part, then too much, then the rest
    $this->actingAs($user)->post(route('orders.payments.store', $o), ['paid_on' => '2026-12-10', 'amount' => 20000, 'method' => 'transfer'])->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('orders.payments.store', $o), ['paid_on' => '2026-12-10', 'amount' => 20000, 'method' => 'cash'])->assertSessionHasErrors('amount');
    $this->actingAs($user)->post(route('orders.payments.store', $o), ['paid_on' => '2026-12-10', 'amount' => 16000, 'method' => 'cash']);
    expect($o->fresh()->paymentStatus())->toBe('paid');

    foreach (['quote', 'delivery-note', 'invoice'] as $doc) {
        $this->actingAs($user)->get(route('orders.document', [$o, $doc]))->assertOk();
    }
    $this->actingAs($user)->get(route('orders.document', [$o, 'receipt', 'payment' => $o->payments->first()->id]))->assertOk();
    $this->actingAs($user)->get(route('orders.show', $o))->assertOk()->assertSee('INV-2026-0008');
    Carbon::setTestNow();
});

it('writes rejected produce off as spoiled when it is thrown away, and a pick-up is delivered on collection', function () {
    $user = orderUser();
    $p = tomatoes();
    $l = lot($p, 'B', 20, 1);
    $c = Customer::create(['name' => 'Walk-in Iya', 'kind' => 'individual']);
    $o = draft($user, $c, $p, [['grade' => 'B', 'quantity' => 10, 'unit_price' => 300]], ['delivery_method' => 'pickup']);
    $book = app(OrderBook::class);
    $book->confirm($o, $user);
    $book->pack($o->fresh(), [$o->lines[0]->id => [$l->id => 10]]);
    $book->dispatch($o->fresh(), ['dispatched_on' => DiaryRecorder::today(), 'received_by' => 'Iya'], $user);
    expect($o->fresh()->status)->toBe('delivered')->and($o->fresh()->received_by)->toBe('Iya')->and($l->fresh()->on_hand)->toBe(10.0);

    $o2 = draft($user, $c, $p, [['grade' => 'B', 'quantity' => 6, 'unit_price' => 300]]);
    $book->confirm($o2, $user);
    $book->pack($o2->fresh(), [$o2->lines[0]->id => [$l->id => 6]]);
    $book->dispatch($o2->fresh(), ['dispatched_on' => DiaryRecorder::today()], $user);
    $book->deliver($o2->fresh(), ['delivered_on' => DiaryRecorder::today(), 'accepted' => [$o2->lines[0]->id => 4], 'rejects_to' => 'waste', 'reject_reason' => 'Rotten'], $user);
    expect($l->fresh()->on_hand)->toBe(4.0)
        ->and($l->fresh()->movements->where('type', 'spoiled')->sum('quantity'))->toBe(-2.0)
        ->and($o2->fresh()->total)->toBe(1200.0);
});

it('does not dispatch from a lot recalled after packing, and cancelling frees the stock', function () {
    $user = orderUser();
    $p = tomatoes();
    $l = lot($p, 'A', 20, 1);
    $c = Customer::create(['name' => 'Shop', 'kind' => 'retailer']);
    $o = draft($user, $c, $p, [['grade' => 'A', 'quantity' => 10]]);
    $book = app(OrderBook::class);
    $book->confirm($o, $user);
    $book->pack($o->fresh(), [$o->lines[0]->id => [$l->id => 10]]);
    $l->update(['recalled' => true]);
    expect(fn () => $book->dispatch($o->fresh(), ['dispatched_on' => DiaryRecorder::today()], $user))->toThrow(ValidationException::class);
    expect($o->fresh()->status)->toBe('packed')->and($l->fresh()->on_hand)->toBe(20.0);

    $this->actingAs($user)->post(route('orders.cancel', $o), ['cancel_reason' => 'Lot recalled'])->assertSessionHasNoErrors();
    $l->update(['recalled' => false]);
    expect($o->fresh()->status)->toBe('cancelled')->and($l->fresh()->available())->toBe(20.0);
});

it('creates draft orders from standing orders when due, once per delivery date', function () {
    $user = orderUser();
    $p = tomatoes();
    $c = Customer::create(['name' => 'School', 'kind' => 'institution']);
    ProducePrice::create(['produce_product_id' => $p->id, 'customer_kind' => 'institution', 'unit_price' => 520]);
    $today = Carbon::parse(DiaryRecorder::today());
    $so = StandingOrder::create(['customer_id' => $c->id, 'every_days' => 7, 'next_on' => $today->copy()->addDays(2), 'lead_days' => 2,
        'delivery_method' => 'delivery', 'lines' => [['product_id' => $p->id, 'grade' => 'A', 'quantity' => 25, 'unit_price' => null]]]);

    $made = app(OrderBook::class)->runStandingOrders();
    expect($made)->toHaveCount(1)
        ->and($made[0]->wanted_on->toDateString())->toBe($today->copy()->addDays(2)->toDateString())
        ->and($made[0]->lines[0]->unit_price)->toBe(520.0)
        ->and($so->fresh()->next_on->toDateString())->toBe($today->copy()->addDays(9)->toDateString());
    expect(app(OrderBook::class)->runStandingOrders())->toHaveCount(0);

    $this->actingAs($user)->post(route('orders.standing.store'), ['customer_id' => $c->id, 'every_days' => 14, 'next_on' => $today->toDateString(), 'lead_days' => 1,
        'delivery_method' => 'pickup', 'lines' => [['product_id' => $p->id, 'quantity' => 5], ['product_id' => '', 'quantity' => '']]])->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('orders.standing.run'))->assertSessionHasNoErrors();
    expect(Order::count())->toBe(2);
    $this->actingAs($user)->get(route('orders.standing.index'))->assertOk()->assertSee('Every 2 weeks');
});

it('builds a customer statement across egg invoices and order invoices with ageing', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-20 10:00', 'Africa/Lagos'));
    $user = orderUser();
    $p = tomatoes();
    $l = lot($p, 'A', 100, 1);
    $c = Customer::create(['name' => 'Mama Tolu', 'kind' => 'wholesaler', 'payment_terms_days' => 7]);
    $s = Sale::create(['invoice_number' => 'INV-2026-0001', 'customer_id' => $c->id, 'sale_date' => '2026-10-01', 'eggs' => 300, 'price_per_egg' => 100, 'total' => 30000]);
    $s->payments()->create(['paid_on' => '2026-10-05', 'amount' => 10000, 'method' => 'cash']);

    $o = draft($user, $c, $p, [['grade' => 'A', 'quantity' => 40, 'unit_price' => 500]], ['ordered_on' => '2026-12-01']);
    $book = app(OrderBook::class);
    $book->confirm($o, $user);
    $book->pack($o->fresh(), [$o->lines[0]->id => [$l->id => 40]]);
    $book->dispatch($o->fresh(), ['dispatched_on' => '2026-12-05'], $user);

    $this->actingAs($user)->get(route('customers.show', [$c, 'from' => '2026-11-01', 'to' => '2026-12-20']))->assertOk()
        ->assertSee('Balance brought forward')->assertSee('20,000.00')->assertSee('40,000.00');
    $st = app(\App\Services\CustomerStatement::class)->build($c, '2026-11-01', '2026-12-20');
    expect($st['opening'])->toBe(20000.0)->and($st['closing'])->toBe(40000.0)
        ->and($st['ageing']['d90'])->toBe(20000.0)       // egg invoice due 8 Oct: 73 days late
        ->and($st['ageing']['d30'])->toBe(20000.0);      // order invoice due 12 Dec
    $this->actingAs($user)->get(route('customers.statement', $c))->assertOk();
    Carbon::setTestNow();
});

it('saves customer type, credit limit and terms, and shows the order pages', function () {
    $user = orderUser();
    $this->actingAs($user)->post(route('customers.store'), ['name' => 'Ade Stores', 'kind' => 'retailer', 'credit_limit' => '0', 'payment_terms_days' => 0])->assertSessionHasNoErrors();
    $c = Customer::first();
    expect($c->credit_limit)->toBe(0.0)->and($c->active)->toBeTrue();
    $this->actingAs($user)->put(route('customers.update', $c), ['name' => 'Ade Stores', 'kind' => 'wholesaler', 'credit_limit' => '', 'payment_terms_days' => 30, 'active' => '0']);
    expect($c->fresh()->credit_limit)->toBeNull()->and($c->fresh()->kind)->toBe('wholesaler')->and($c->fresh()->active)->toBeFalse();

    $p = tomatoes();
    $this->actingAs($user)->get(route('orders.create'))->assertOk();
    $this->actingAs($user)->post(route('orders.store'), ['customer_id' => $c->id, 'ordered_on' => DiaryRecorder::today(), 'delivery_method' => 'delivery',
        'lines' => [['produce_product_id' => $p->id, 'grade' => 'A', 'quantity' => 12, 'unit_price' => '']]])->assertSessionHasNoErrors();
    $o = Order::first();
    expect($o->total)->toBe(7200.0);
    $this->actingAs($user)->get(route('orders.index'))->assertOk()->assertSee($o->order_number);
    $this->actingAs($user)->get(route('orders.prices.index'))->assertOk();
    $this->actingAs($user)->post(route('orders.prices.store'), ['produce_product_id' => $p->id, 'customer_kind' => '', 'unit_price' => 650])->assertSessionHasNoErrors();
    expect(ProducePrice::first()->customer_kind)->toBeNull();

    $viewer = User::factory()->create();
    $viewer->givePermissionTo(['View orders']);
    $this->actingAs($viewer)->post(route('orders.confirm', $o))->assertForbidden();
});

it('counts a shortage grade by grade in the stock-against-orders panel', function () {
    $user = orderUser();
    $p = tomatoes();
    lot($p, 'A', 10, 1);
    lot($p, 'B', 50, 1);
    $c = Customer::create(['name' => 'Shop', 'kind' => 'retailer']);
    draft($user, $c, $p, [['grade' => 'A', 'quantity' => 25], ['quantity' => 30]]);
    $row = app(OrderBook::class)->demand()->first();
    // 25 A against 10 free A → 15 short; 30 any-grade against the 50 B left → none short
    expect($row['to_reserve'])->toBe(55.0)->and($row['free'])->toBe(60.0)->and($row['short'])->toBe(15.0);
});
