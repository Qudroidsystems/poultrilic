<?php

use App\Models\Equipment;
use App\Models\EquipmentDepreciation;
use App\Models\EquipmentLog;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\LossEvent;
use App\Models\User;
use App\Services\DiaryRecorder;
use App\Services\EquipmentBook;
use App\Support\ChartOfAccounts;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function equser(): User
{
    $u = User::factory()->create();
    foreach (['View equipment', 'Record maintenance', 'Manage equipment', 'View losses', 'Record losses'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo(['View equipment', 'Record maintenance', 'Manage equipment', 'View losses', 'Record losses']);

    return $u;
}

function ed(int $o = 0): string
{
    return Carbon::parse(DiaryRecorder::today())->addDays($o)->toDateString();
}

it('adds equipment with a starter service plan, posts it to the accounts and depreciates it monthly', function () {
    ChartOfAccounts::seed();
    $u = equser();
    $bought = Carbon::parse(DiaryRecorder::today())->subMonthsNoOverflow(3)->startOfMonth()->addDays(9)->toDateString();
    $this->actingAs($u)->post(route('equipment.store'), ['code' => 'GEN-01', 'name' => '20 kVA generator', 'category' => 'generator', 'enterprise' => 'poultry', 'bought_on' => $bought,
        'cost' => 2400000, 'capitalised' => 1, 'funding' => 'opening', 'useful_life_years' => 5, 'salvage_value' => 0, 'meter' => 'hours', 'meter_reading' => 1000,
        'fuel_type' => 'diesel', 'status' => 'in_use', 'add_starter_schedules' => 1])->assertSessionHasNoErrors();
    $g = Equipment::first();
    expect($g->schedules()->count())->toBe(4)->and($g->monthlyDepreciation())->toEqual(40000.0);

    $je = JournalEntry::where('source_key', 'equipment:' . $g->id)->first();
    expect($je->lines()->where('ledger_account_id', LedgerAccount::key('fixed_assets')->id)->value('debit'))->toEqual(2400000)
        ->and($je->lines()->where('ledger_account_id', LedgerAccount::key('opening')->id)->value('credit'))->toEqual(2400000);

    // Three months have ended since it was bought (the month bought counts)
    expect(app(EquipmentBook::class)->depreciate())->toBe(3)->and(app(EquipmentBook::class)->depreciate())->toBe(0);
    expect($g->fresh()->bookValue())->toEqual(2280000.0)
        ->and(JournalEntry::where('source_key', 'like', 'depreciation:%')->count())->toBe(3)
        ->and(LedgerAccount::key('accum_depreciation')->id)->toBeInt();

    // Stops at the residual value
    $small = Equipment::create(['name' => 'Knapsack', 'category' => 'sprayer', 'cost' => 1000, 'salvage_value' => 400, 'useful_life_years' => 0.5, 'bought_on' => ed(-400), 'capitalised' => true, 'funding' => 'opening']);
    app(EquipmentBook::class)->depreciate();
    expect($small->accumulated())->toEqual(600.0)->and($small->bookValue())->toEqual(400.0);

    $this->actingAs($u)->get(route('equipment.index'))->assertOk()->assertSee('20 kVA generator');
});

it('logs services, fuel, breakdowns and repairs and works out what is due', function () {
    $u = equser();
    $g = app(EquipmentBook::class)->save(['name' => 'Generator', 'category' => 'generator', 'enterprise' => 'poultry', 'meter' => 'hours', 'meter_reading' => 1000,
        'status' => 'in_use', 'capitalised' => false, 'funding' => 'opening', 'bought_on' => ed(-40), 'add_starter_schedules' => 1]);
    $oil = $g->schedules()->where('task', 'like', 'Oil%')->first();

    // 260 hours run → the 250-hour oil change is overdue; the 30-day check is overdue too
    $this->actingAs($u)->post(route('equipment.logs.store', $g), ['kind' => 'meter', 'logged_on' => ed(), 'meter_reading' => 1260])->assertSessionHasNoErrors();
    $due = app(EquipmentBook::class)->due($g)->keyBy(fn ($r) => $r['schedule']->id);
    expect($due[$oil->id]['status'])->toBe('overdue')->and($due[$oil->id]['left'])->toEqual(-10.0);
    $this->actingAs($u)->post(route('equipment.logs.store', $g), ['kind' => 'meter', 'logged_on' => ed(), 'meter_reading' => 900])->assertSessionHasErrors('meter_reading');

    $this->actingAs($u)->post(route('equipment.logs.store', $g), ['kind' => 'service', 'logged_on' => ed(), 'equipment_schedule_id' => $oil->id, 'description' => 'Oil and filter changed',
        'parts' => 'Oil filter, 8 L oil', 'cost' => 38000, 'vendor' => 'Mechanic Sola', 'done_by' => 'Sola', 'fixed' => 1])->assertSessionHasNoErrors();
    expect($oil->fresh()->last_done_meter)->toEqual(1260.0)->and(app(EquipmentBook::class)->due($g)->firstWhere('schedule.id', $oil->id)['status'])->toBe('ok')
        ->and(Expense::where('category', 'maintenance')->value('amount'))->toEqual(38000)->and(Expense::where('category', 'maintenance')->value('enterprise'))->toBe('poultry');

    // Fuel: expense with litres; running hours add to the meter
    $this->actingAs($u)->post(route('equipment.logs.store', $g), ['kind' => 'fuel', 'logged_on' => ed(), 'fuel_litres' => 40, 'cost' => 46000, 'run_hours' => 8])->assertSessionHasNoErrors();
    expect(Expense::where('category', 'fuel')->first()->unit_cost)->toEqual(1150)->and($g->fresh()->meter_reading)->toEqual(1268.0);

    // Breakdown → broken until a repair marked working again
    $this->actingAs($u)->post(route('equipment.logs.store', $g), ['kind' => 'breakdown', 'logged_on' => ed()])->assertSessionHasErrors('description');
    $this->actingAs($u)->post(route('equipment.logs.store', $g), ['kind' => 'breakdown', 'logged_on' => ed(), 'description' => 'Will not start; starter motor'])->assertSessionHasNoErrors();
    expect($g->fresh()->status)->toBe('broken');
    $this->actingAs($u)->post(route('equipment.logs.store', $g), ['kind' => 'repair', 'logged_on' => ed(), 'description' => 'Starter motor rewound', 'cost' => 25000, 'fixed' => 1, 'downtime_hours' => 6]);
    expect($g->fresh()->status)->toBe('in_use')->and(EquipmentLog::where('kind', 'breakdown')->value('fixed'))->toBeTrue();

    $this->actingAs($u)->get(route('equipment.show', $g))->assertOk()->assertSee('Starter motor rewound')->assertSee('Oil and oil filter change');
});

it('marks equipment stolen from a loss case at its book value', function () {
    $u = equser();
    $p = app(EquipmentBook::class)->save(['name' => 'Water pump', 'category' => 'pump', 'enterprise' => 'general', 'meter' => 'none', 'status' => 'in_use', 'cost' => 120000,
        'capitalised' => true, 'funding' => 'opening', 'useful_life_years' => 2, 'bought_on' => Carbon::parse(DiaryRecorder::today())->subMonthsNoOverflow(6)->toDateString()]);
    app(EquipmentBook::class)->depreciate();
    $book = $p->fresh()->bookValue();
    $this->actingAs($u)->post(route('losses.store'), ['found_on' => ed(), 'kind' => 'theft', 'item_type' => 'equipment', 'equipment_id' => $p->id, 'quantity' => 1, 'adjust_stock' => 1])->assertRedirect();
    $l = LossEvent::first();
    expect($l->value)->toEqual($book)->and($l->item_name)->toBe('Water pump')->and($p->fresh()->status)->toBe('stolen')->and($p->fresh()->disposed_on->toDateString())->toBe(ed());
    // No more depreciation after it left
    expect(app(EquipmentBook::class)->depreciate(Carbon::parse(ed())->addMonths(3)->toDateString()))->toBeLessThanOrEqual(1);
});
