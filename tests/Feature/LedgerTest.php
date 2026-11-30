<?php

use App\Models\Customer;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\ProduceProduct;
use App\Models\Sale;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountsReport;
use App\Services\DiaryRecorder;
use App\Services\InputStore;
use App\Services\Ledger;
use App\Services\OrderBook;
use App\Services\ProduceLedger;
use App\Services\Purchasing;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const ACC_PERMS = ['View accounts', 'Post journals', 'Manage chart of accounts', 'Close accounting periods', 'View expense', 'Update expense', 'Create expense', 'Delete expense'];

function accountant(): User
{
    $u = User::factory()->create();
    foreach (ACC_PERMS as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo(ACC_PERMS);

    return $u;
}

function bal(string $key, ?string $asAt = null): float
{
    $a = LedgerAccount::key($key);

    return (float) (app(AccountsReport::class)->balances(null, $asAt ?? '2100-01-01')->first(fn ($r) => $r['account']->id === $a->id)['balance'] ?? 0);
}

function dd0(int $o = 0): string
{
    return Carbon::parse(DiaryRecorder::today())->addDays($o)->toDateString();
}

it('posts egg sales, payments by method and a direct expense, and the books balance', function () {
    $u = accountant();
    $c = Customer::create(['name' => 'Iya Basira']);
    $s = Sale::create(['invoice_number' => 'INV-2026-0001', 'customer_id' => $c->id, 'sale_date' => dd0(-2), 'eggs' => 300, 'price_per_egg' => 100, 'total' => 30000]);
    $s->payments()->create(['paid_on' => dd0(-1), 'amount' => 10000, 'method' => 'cash']);
    $s->payments()->create(['paid_on' => dd0(), 'amount' => 15000, 'method' => 'transfer']);
    $this->actingAs($u)->post(route('expenses.store'), ['expense_date' => dd0(), 'category' => 'utilities', 'amount' => 4000, 'description' => 'PHCN token',
        'paid_from_account_id' => LedgerAccount::key('bank')->id])->assertSessionHasNoErrors();

    expect(bal('receivables'))->toBe(5000.0)->and(bal('sales_eggs'))->toBe(30000.0)
        ->and(bal('cash'))->toBe(10000.0)->and(bal('bank'))->toBe(11000.0)->and(bal('expense_utilities'))->toBe(4000.0);
    $tb = app(AccountsReport::class)->trialBalance(dd0());
    expect($tb['dr'])->toBe($tb['cr']);

    // Editing a sale rewrites its entry (same number); deleting removes it and its payments' entries
    $num = JournalEntry::where('source_key', 'sale:' . $s->id)->value('number');
    $s->update(['total' => 32000]);
    expect(JournalEntry::where('source_key', 'sale:' . $s->id)->count())->toBe(1)
        ->and(JournalEntry::where('source_key', 'sale:' . $s->id)->value('number'))->toBe($num)->and(bal('receivables'))->toBe(7000.0);
    $s->delete();
    expect(bal('receivables'))->toBe(0.0)->and(bal('cash'))->toBe(0.0)->and(JournalEntry::where('source_key', 'like', 'sale%')->count())->toBe(0);
});

it('posts an order invoice by product with delivery and discount, a delivery reject and payment', function () {
    $u = User::factory()->create();
    Permission::findOrCreate('Override credit limit', 'web');
    $p = ProduceProduct::create(['name' => 'Tomatoes', 'code' => 'TOM', 'category' => 'crop', 'unit' => 'kg', 'grades' => ['A'], 'active' => true]);
    $egg = ProduceProduct::where('code', 'EGG')->first() ?? ProduceProduct::create(['name' => 'Eggs', 'code' => 'EGG', 'category' => 'eggs', 'unit' => 'crates', 'active' => true]);
    $led = app(ProduceLedger::class);
    $lt = $led->createLot($p, ['grade' => 'A', 'produced_on' => dd0(-1)], 50, null, 'X');
    $le = $led->createLot($egg, ['grade' => null, 'produced_on' => dd0(-1)], 20, null, 'X');
    $c = Customer::create(['name' => 'Hotel', 'kind' => 'institution']);
    $book = app(OrderBook::class);
    $o = $book->save(['customer_id' => $c->id, 'ordered_on' => dd0(-1), 'delivery_method' => 'delivery', 'delivery_fee' => 2000, 'discount' => 1000, 'lines' => [
        ['produce_product_id' => $p->id, 'grade' => 'A', 'quantity' => 40, 'unit_price' => 500], ['produce_product_id' => $egg->id, 'quantity' => 10, 'unit_price' => 7000]]], null, $u);
    expect(JournalEntry::where('source_key', 'order:' . $o->id)->exists())->toBeFalse();   // nothing until invoiced
    $book->confirm($o, $u);
    $o->refresh()->load('lines');
    $book->pack($o, [$o->lines[0]->id => [$lt->id => 40], $o->lines[1]->id => [$le->id => 10]]);
    $book->dispatch($o->fresh(), ['dispatched_on' => dd0()], $u);
    expect(bal('receivables'))->toBe(20000 + 70000 + 2000 - 1000.0)->and(bal('sales_crops'))->toBe(20000.0)->and(bal('sales_eggs'))->toBe(70000.0)
        ->and(bal('delivery_income'))->toBe(2000.0)->and(bal('discounts'))->toBe(-1000.0);

    $book->deliver($o->fresh(), ['delivered_on' => dd0(), 'accepted' => [$o->lines[0]->id => 30], 'rejects_to' => 'stock', 'reject_reason' => 'Soft'], $u);
    expect(bal('sales_crops'))->toBe(15000.0)->and(bal('receivables'))->toBe(86000.0);
    $book->pay($o->fresh(), ['paid_on' => dd0(), 'amount' => 86000, 'method' => 'pos'], $u);
    expect(bal('receivables'))->toBe(0.0)->and(bal('bank'))->toBe(86000.0);

    // Enterprise split in the P&L
    $pl = app(AccountsReport::class)->profitAndLoss(dd0(-5), dd0());
    expect($pl['totals']['crops']['income'])->toBe(15000.0)->and($pl['totals']['poultry']['income'])->toBe(70000.0)->and($pl['totals']['all']['income'])->toBe(86000.0);
});

it('posts purchasing through goods-received-not-billed, store issues to the season, and stays in step with the store', function () {
    $u = User::factory()->create();
    $s = Supplier::create(['name' => 'Agro', 'kind' => 'agro_dealer']);
    $m = StoreItem::create(['name' => 'Mancozeb', 'category' => 'fungicide', 'unit' => 'kg', 'enterprise' => 'crops']);
    $feed = StoreItem::create(['name' => 'Layer mash', 'category' => 'feed', 'unit' => 'bags', 'enterprise' => 'poultry', 'is_feed' => true]);
    $b = app(Purchasing::class);
    $po = $b->saveOrder(['supplier_id' => $s->id, 'ordered_on' => dd0(-5), 'lines' => [['store_item_id' => $m->id, 'quantity' => 10, 'unit_price' => 6000],
        ['store_item_id' => $feed->id, 'quantity' => 20, 'unit_price' => 4500], ['description' => 'Spraying labour', 'quantity' => 1, 'unit_price' => 8000, 'category' => 'labor', 'enterprise' => 'crops']]], null, $u);
    $b->place($po, $u);
    $b->receive($po->fresh(), ['received_on' => dd0(-4), 'lines' => [['purchase_order_line_id' => $po->lines[0]->id, 'quantity' => 10, 'expires_on' => dd0(300)],
        ['purchase_order_line_id' => $po->lines[1]->id, 'quantity' => 20]]], $u);
    expect(bal('inventory'))->toBe(60000.0)->and(bal('expense_feed'))->toBe(90000.0)->and(bal('grni'))->toBe(150000.0);

    app(InputStore::class)->issue($m, 4, dd0(-3), ['enterprise' => 'crops'], $u);
    expect(bal('inventory'))->toBe(36000.0)->and(bal('expense_fungicide'))->toBe(24000.0);

    // Bill at a higher Mancozeb price: GRNI clears, the difference on stock already issued is charged, store stays in step
    $lines = $b->billableLines($po->fresh('lines'));
    $lines[0]['unit_price'] = 6500;
    $bill = $b->saveBill(['supplier_id' => $s->id, 'purchase_order_id' => $po->id, 'bill_date' => dd0(-2), 'delivery_cost' => 3000, 'lines' => $lines], null, $u);
    $b->post($bill, $u, true);
    expect(bal('grni'))->toBe(0.0)
        ->and(bal('payables'))->toBe(65000 + 90000 + 8000 + 3000.0)
        ->and(bal('inventory'))->toBe(39000.0)                 // 6 kg × 6,500
        ->and(bal('expense_fungicide'))->toBe(26000.0)         // 4 kg × 6,500
        ->and(bal('expense_labor'))->toBe(8000.0)->and(bal('expense_transport'))->toBe(3000.0);
    $checks = collect(app(AccountsReport::class)->checks(dd0()))->keyBy('label');
    expect($checks['Input store']['ok'])->toBeTrue()->and($checks['Suppliers we owe']['ok'])->toBeTrue();

    // Advance then applied; payments by transfer
    $adv = $b->pay($s, ['paid_on' => dd0(-1), 'amount' => 100000, 'method' => 'transfer'], null, $u);
    expect(bal('supplier_advances'))->toBe(100000.0)->and(bal('bank'))->toBe(-100000.0);
    $b->applyAdvance($adv, $bill->fresh());
    expect(bal('supplier_advances'))->toBe(0.0)->and(bal('payables'))->toBe(66000.0);

    // Write-off and count surplus
    app(InputStore::class)->count($m, 7, dd0(), 'Found one', $u);
    expect(bal('inventory'))->toBe(45500.0)->and(bal('stock_gains'))->toBe(6500.0);
    $tb = app(AccountsReport::class)->trialBalance(dd0());
    expect(round($tb['dr'] - $tb['cr'], 2))->toBe(0.0);
    expect(app(Ledger::class)->syncAll())->toBe(0);   // nothing left out of step
});

it('turns a change in a closed month into an adjustment and keeps closed months unchanged', function () {
    $u = accountant();
    Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', 'Africa/Lagos'));
    $s = Sale::create(['invoice_number' => 'INV-2026-0100', 'sale_date' => '2026-11-20', 'eggs' => 100, 'price_per_egg' => 100, 'total' => 10000]);
    $this->actingAs($u)->post(route('accounts.lock'), ['action' => 'close', 'locked_until' => '2026-11'])->assertSessionHasNoErrors();
    expect(Ledger::lockedUntil())->toBe('2026-11-30');
    $this->actingAs($u)->post(route('accounts.lock'), ['action' => 'close', 'locked_until' => '2026-12'])->assertSessionHasErrors('locked_until');

    $s->update(['total' => 12000]);
    $entries = JournalEntry::where('source_key', 'sale:' . $s->id)->orderBy('id')->get();
    expect($entries)->toHaveCount(2)->and($entries[0]->entry_date->toDateString())->toBe('2026-11-20')->and($entries[0]->total())->toBe(10000.0)
        ->and($entries[1]->is_adjustment)->toBeTrue()->and($entries[1]->entry_date->toDateString())->toBe('2026-12-01')->and($entries[1]->total())->toBe(2000.0);
    expect(bal('sales_eggs', '2026-11-30'))->toBe(10000.0)->and(bal('sales_eggs'))->toBe(12000.0);

    // Manual journals cannot go into a closed month; reversal is dated today
    $cap = LedgerAccount::key('capital');
    $bank = LedgerAccount::key('bank');
    $this->actingAs($u)->post(route('accounts.journals.store'), ['entry_date' => '2026-11-25', 'description' => 'Capital', 'lines' => [
        ['ledger_account_id' => $bank->id, 'debit' => 500000], ['ledger_account_id' => $cap->id, 'credit' => 500000]]])->assertSessionHasErrors('entry_date');
    $this->actingAs($u)->post(route('accounts.journals.store'), ['entry_date' => '2026-12-01', 'description' => 'Capital', 'lines' => [
        ['ledger_account_id' => $bank->id, 'debit' => 500000], ['ledger_account_id' => $cap->id, 'credit' => 400000]]])->assertSessionHasErrors('lines');
    $this->actingAs($u)->post(route('accounts.journals.store'), ['entry_date' => '2026-12-01', 'description' => 'Owner puts money in', 'lines' => [
        ['ledger_account_id' => $bank->id, 'debit' => 500000], ['ledger_account_id' => $cap->id, 'credit' => 500000], ['ledger_account_id' => '', 'debit' => '']]])->assertSessionHasNoErrors();
    expect(bal('bank'))->toBe(500000.0)->and(bal('capital'))->toBe(500000.0);
    $j = JournalEntry::where('source_key', 'manual')->first();
    $this->actingAs($u)->post(route('accounts.journals.reverse', $j))->assertRedirect();
    expect(bal('bank'))->toBe(0.0);

    $bs = app(AccountsReport::class)->balanceSheet('2026-12-15');
    expect($bs['balanced'])->toBeTrue();
    Carbon::setTestNow();
});

it('protects linked expenses, routes payment methods by account, and shows the pages', function () {
    $u = accountant();
    $s = Supplier::create(['name' => 'Agro', 'kind' => 'agro_dealer']);
    $m = StoreItem::create(['name' => 'Mancozeb', 'category' => 'fungicide', 'unit' => 'kg', 'enterprise' => 'crops']);
    app(Purchasing::class)->receive(null, ['supplier_id' => $s->id, 'received_on' => dd0(), 'lines' => [['store_item_id' => $m->id, 'quantity' => 5, 'unit_cost' => 1000, 'expires_on' => dd0(90)]]], $u);
    $e = app(InputStore::class)->issue($m, 1, dd0(), ['enterprise' => 'crops'], $u);
    $this->actingAs($u)->put(route('expenses.update', $e), ['expense_date' => dd0(), 'category' => 'fungicide', 'amount' => 99])->assertSessionHasErrors('expense');
    $this->actingAs($u)->delete(route('expenses.destroy', $e))->assertSessionHasErrors('expense');

    // A mobile-money account takes over "other" payments
    $this->actingAs($u)->post(route('accounts.chart.store'), ['code' => '1020', 'name' => 'Moniepoint', 'type' => 'asset', 'is_money' => 1, 'methods' => ['other']])->assertSessionHasNoErrors();
    $mp = LedgerAccount::where('code', '1020')->first();
    expect(LedgerAccount::forMethod('other')->id)->toBe($mp->id)->and(LedgerAccount::key('cash')->fresh()->methods)->toBe(['cash']);
    $sale = Sale::create(['invoice_number' => 'INV-2026-0200', 'sale_date' => dd0(), 'eggs' => 30, 'price_per_egg' => 100, 'total' => 3000]);
    $sale->payments()->create(['paid_on' => dd0(), 'amount' => 3000, 'method' => 'other']);
    expect((float) app(AccountsReport::class)->balances(null, dd0())->first(fn ($r) => $r['account']->id === $mp->id)['balance'])->toBe(3000.0);

    foreach (['accounts.index', 'accounts.chart', 'accounts.journals', 'accounts.journals.create', 'accounts.trial-balance', 'accounts.profit-loss', 'accounts.balance-sheet'] as $r) {
        $this->actingAs($u)->get(route($r))->assertOk();
    }
    $this->actingAs($u)->get(route('accounts.ledger', LedgerAccount::key('inventory')))->assertOk()->assertSee('Mancozeb');
    $this->actingAs($u)->get(route('accounts.journal', JournalEntry::first()))->assertOk();
    $this->actingAs($u)->get(route('accounts.trial-balance', ['format' => 'csv']))->assertOk();
    $this->actingAs($u)->get(route('accounts.profit-loss', ['format' => 'csv']))->assertOk();

    $viewer = User::factory()->create();
    $this->actingAs($viewer)->get(route('accounts.index'))->assertForbidden();
});
