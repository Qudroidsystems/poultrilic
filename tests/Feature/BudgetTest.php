<?php

use App\Models\Budget;
use App\Models\CashForecastItem;
use App\Models\Expense;
use App\Models\LedgerAccount;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\BudgetBook;
use App\Services\DiaryRecorder;
use App\Support\ChartOfAccounts;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function budgetuser(): User
{
    foreach (['View budgets', 'Manage budgets'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u = User::factory()->create();
    $u->givePermissionTo(['View budgets', 'Manage budgets']);

    return $u;
}

it('compares a budget with actual postings by month', function () {
    ChartOfAccounts::seed();
    $u = budgetuser();
    $t = Carbon::parse(DiaryRecorder::today());
    $year = $t->year;
    Expense::create(['enterprise' => 'poultry', 'expense_date' => $t->copy()->startOfMonth()->toDateString(), 'category' => 'feed', 'description' => 'Feed', 'amount' => 130000]);
    Sale::create(['invoice_number' => 'INV-9', 'sale_date' => $t->toDateString(), 'eggs' => 1000, 'price_per_egg' => 150, 'total' => 150000]);

    $this->actingAs($u)->post(route('budgets.store'), ['name' => 'Budget', 'year' => $year])->assertRedirect();
    $b = Budget::first();
    $feed = LedgerAccount::key('expense_feed');
    $eggs = LedgerAccount::key('sales_eggs');
    $months = array_fill(0, 12, 0);
    $months[$t->month - 1] = 100000;
    $this->actingAs($u)->post(route('budgets.lines.store', $b), ['ledger_account_id' => $feed->id, 'months' => $months])->assertSessionHasNoErrors();
    $this->actingAs($u)->post(route('budgets.lines.store', $b), ['ledger_account_id' => $eggs->id, 'annual' => 1200000])->assertSessionHasNoErrors();

    $c = app(BudgetBook::class)->comparison($b);
    $f = $c['rows']->first(fn ($r) => $r['account']->id === $feed->id);
    expect($f['actual'][$t->month - 1])->toEqual(130000.0)->and($f['diff'])->toEqual(30000.0)->and($f['bad'])->toBeTrue();
    $e = $c['rows']->first(fn ($r) => $r['account']->id === $eggs->id);
    expect($e['budget_ytd'])->toEqual(100000.0 * $t->month)->and($e['actual_ytd'])->toEqual(150000.0);

    $this->actingAs($u)->get(route('budgets.show', $b))->assertOk()->assertSee('Profit to date');
});

it('forecasts cash 13 weeks ahead from the usual rhythm and one-off items, and warns of a shortfall', function () {
    ChartOfAccounts::seed();
    $u = budgetuser();
    $t = Carbon::parse(DiaryRecorder::today());
    // 8 weeks: ₦80,000 paid by customers in cash, ₦160,000 spent in cash
    $s = Sale::create(['invoice_number' => 'INV-1', 'sale_date' => $t->copy()->subDays(20)->toDateString(), 'eggs' => 800, 'price_per_egg' => 100, 'total' => 80000]);
    SalePayment::create(['sale_id' => $s->id, 'paid_on' => $t->copy()->subDays(20)->toDateString(), 'amount' => 80000, 'method' => 'cash']);
    Expense::create(['enterprise' => 'general', 'expense_date' => $t->copy()->subDays(10)->toDateString(), 'category' => 'other', 'description' => 'x', 'amount' => 160000]);

    $f = app(BudgetBook::class)->cashForecast();
    expect($f['opening'])->toEqual(-80000.0)->and($f['rhythm'])->toEqual(['in' => 10000.0, 'out' => 20000.0])->and($f['rows'][0]['closing'])->toEqual(-90000.0);

    $this->actingAs($u)->post(route('budgets.items.store'), ['expected_on' => $t->copy()->addDays(8)->toDateString(), 'direction' => 'in', 'amount' => 500000, 'description' => 'Spent layers sale'])->assertSessionHasNoErrors();
    $f = app(BudgetBook::class)->cashForecast();
    expect($f['rows'][1]['in'])->toEqual(510000.0)->and($f['short']['start']->toDateString())->toBe($t->toDateString());
    expect(app(\App\Services\AlertCenter::class)->all(true)->pluck('title')->all())->toContain('Cash could run short');
    $this->actingAs($u)->post(route('budgets.items.done', CashForecastItem::first()));
    $this->actingAs($u)->get(route('budgets.cash'))->assertOk()->assertSee('Lowest point');
});
