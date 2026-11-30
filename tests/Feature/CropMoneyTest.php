<?php

use App\Models\CropPlotCount;
use App\Models\CropSeason;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ImportBatch;
use App\Models\LandUnit;
use App\Models\ProduceLot;
use App\Models\ProduceMovement;
use App\Models\User;
use App\Services\CropCosts;
use App\Services\CropScorecard;
use App\Services\CropSeasonBuilder;
use App\Services\DiaryRecorder;
use App\Services\HarvestRecorder;
use App\Services\PoultryMetrics;
use App\Services\ProduceLedger;
use App\Support\CropTemplates;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const MONEY_PERMS = ['View crops', 'Manage crop seasons', 'Record crop observations', 'View expense', 'Create expense', 'Delete expense', 'Record harvest'];

function moneyUser(array $perms = MONEY_PERMS): User
{
    $user = User::factory()->create();
    foreach ($perms as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $user->givePermissionTo($perms);

    return $user;
}

function moneySeason(): CropSeason
{
    $crop = CropTemplates::install('tomato');
    $field = LandUnit::create(['name' => 'Trial field', 'kind' => 'field', 'area_value' => 750, 'area_unit' => 'm2']);
    $season = CropSeason::create(['crop_id' => $crop->id, 'land_unit_id' => $field->id, 'name' => 'Tomato trial', 'type' => 'trial',
        'transplant_date' => Carbon::parse(DiaryRecorder::today())->subDays(80), 'row_spacing_m' => 1, 'plant_spacing_m' => 0.5, 'cost_allocation' => 'plants']);
    $v = $crop->varieties->keyBy('code');
    app(CropSeasonBuilder::class)->build($season, [['variety_id' => $v['C26']->id, 'plants' => 400], ['variety_id' => $v['D']->id, 'plants' => 350], ['variety_id' => $v['P']->id, 'plants' => 250]], 4, false);

    return $season->fresh(['plots.variety', 'crop.varieties']);
}

function vid(CropSeason $s, string $code): int
{
    return $s->crop->varieties->firstWhere('code', $code)->id;
}

it('keeps crop costs out of the poultry money figures', function () {
    $season = moneySeason();
    Expense::create(['expense_date' => DiaryRecorder::today(), 'category' => 'feed', 'amount' => 5000]);
    Expense::create(['enterprise' => 'crops', 'crop_season_id' => $season->id, 'expense_date' => DiaryRecorder::today(), 'category' => 'fertiliser', 'amount' => 90000]);

    $m = app(PoultryMetrics::class)->money(now()->subDays(2)->toDateString(), now()->addDay()->toDateString());
    expect($m['expenses'])->toBe(5000.0);
});

it('splits a shared cost by plant count, area or manual percentages, always adding back to the total', function () {
    $season = moneySeason();
    Expense::create(['enterprise' => 'crops', 'crop_season_id' => $season->id, 'expense_date' => DiaryRecorder::today(), 'category' => 'irrigation', 'amount' => 100000]);
    Expense::create(['enterprise' => 'crops', 'crop_season_id' => $season->id, 'crop_variety_id' => vid($season, 'P'), 'expense_date' => DiaryRecorder::today(), 'category' => 'seeds', 'amount' => 12000]);

    $c = app(CropCosts::class)->forSeason($season);
    expect($c['varieties'][vid($season, 'C26')]['total'])->toBe(40000.0)
        ->and($c['varieties'][vid($season, 'D')]['total'])->toBe(35000.0)
        ->and($c['varieties'][vid($season, 'P')]['total'])->toBe(37000.0)
        ->and($c['total'])->toBe(112000.0);

    $user = moneyUser();
    $this->actingAs($user)->put(route('crops.split', $season), ['cost_allocation' => 'manual', 'split' => [vid($season, 'C26') => 50, vid($season, 'D') => 30, vid($season, 'P') => 10]])
        ->assertSessionHasErrors('split');
    $this->actingAs($user)->put(route('crops.split', $season), ['cost_allocation' => 'manual', 'split' => [vid($season, 'C26') => 50, vid($season, 'D') => 30, vid($season, 'P') => 20]])
        ->assertSessionHas('success');
    $c = app(CropCosts::class)->forSeason($season->fresh());
    expect($c['varieties'][vid($season, 'C26')]['shared'])->toBe(50000.0)->and($c['varieties'][vid($season, 'P')]['total'])->toBe(32000.0);

    $season->fresh()->update(['cost_allocation' => 'manual', 'manual_split' => null]);
    expect(app(CropCosts::class)->forSeason($season->fresh())['manual_missing'])->toBeTrue();

    Expense::create(['enterprise' => 'crops', 'crop_season_id' => $season->id, 'expense_date' => DiaryRecorder::today(), 'category' => 'other', 'amount' => 100]);
    $season->update(['cost_allocation' => 'plants']);
    $c = app(CropCosts::class)->forSeason($season->fresh());
    expect(round(array_sum(array_column($c['varieties'], 'total')), 2))->toBe(112100.0);
});

it('records season costs from the scorecard page, working out qty × unit cost', function () {
    $season = moneySeason();
    $this->actingAs(moneyUser())->post(route('crops.costs.store', $season), ['expense_date' => DiaryRecorder::today(), 'category' => 'fertiliser',
        'description' => 'NPK 15-15-15', 'quantity' => 4, 'unit' => 'bags', 'unit_cost' => 38000])->assertSessionHas('success');
    $e = Expense::first();
    expect((float) $e->amount)->toBe(152000.0)->and($e->enterprise)->toBe('crops')->and($e->crop_variety_id)->toBeNull();
});

it('scores the varieties: profit per established plant and per m², break-even price, and the winner checks', function () {
    $season = moneySeason();
    $season->plots->each(fn ($p) => $p->update(['established_stands' => $p->planted_stands - 2]));   // 392, 342, 242
    $today = DiaryRecorder::today();
    $plot = fn ($label) => $season->plots->firstWhere('label', $label)->id;
    app(HarvestRecorder::class)->record($season, $today, [
        ['plot_id' => $plot('C26-B1'), 'grades' => ['A' => 100, 'Reject' => 10]],
        ['plot_id' => $plot('C26-B2'), 'grades' => ['A' => 20]],
        ['plot_id' => $plot('D-B1'), 'grades' => ['A' => 30, 'B' => 30]],
        ['plot_id' => $plot('D-B2'), 'grades' => ['A' => 30, 'B' => 30]],
    ], [], null, null);
    $ledger = app(ProduceLedger::class);
    $lot = fn ($label, $g) => ProduceLot::where('crop_plot_id', $plot($label))->where('grade', $g)->first();
    $ledger->move($lot('C26-B1', 'A'), 'sold', 90, $today, ['unit_price' => 600]);
    $ledger->move($lot('C26-B2', 'A'), 'sold', 10, $today, ['unit_price' => 600]);
    $ledger->move($lot('D-B1', 'A'), 'sold', 30, $today, ['unit_price' => 700]);
    $ledger->move($lot('D-B2', 'A'), 'sold', 30, $today, ['unit_price' => 700]);
    Expense::create(['enterprise' => 'crops', 'crop_season_id' => $season->id, 'expense_date' => $today, 'category' => 'fertiliser', 'amount' => 100000]);

    $card = app(CropScorecard::class)->forSeason($season->fresh());
    $c26 = $card['rows']->firstWhere('name', 'Cobra 26 F1');
    $diva = $card['rows']->firstWhere('name', 'Diva F1');

    expect($c26['revenue'])->toBe(60000.0)->and($c26['cost'])->toBe(40000.0)->and($c26['profit'])->toBe(20000.0)
        ->and($c26['plants'])->toBe(392)->and($c26['profit_per_plant'])->toBe(51.02)
        ->and($c26['profit_per_m2'])->toBe(100.0)
        ->and($c26['break_even'])->toBe(333.33)
        ->and($c26['flags'][0])->toContain('C26-B1 gives 83%')
        ->and($c26['flags'][1])->toContain('one sale of ₦54,000 is 90%')
        ->and($diva['profit'])->toBe(7000.0)->and($diva['flags'])->toBe(['one sale of ₦21,000 is 50% of its revenue'])
        ->and($card['leader_per_plant'])->toBe('Cobra 26 F1')
        ->and($card['missing'])->toBe([]);

    $this->actingAs(moneyUser())->get(route('crops.scorecard', $season))->assertOk()->assertSee('Net profit per plant')->assertSee('₦51.02')->assertSee('C26-B1 gives 83%');
    $this->actingAs(moneyUser(['View crops']))->get(route('crops.scorecard', $season))->assertOk()->assertDontSee('Net profit per plant')->assertSee('Marketable kg');
});

it('saves weekly plot counts and shows disease and pest pressure', function () {
    $season = moneySeason();
    $rows = $season->plots->where('crop_variety_id', vid($season, 'D'))->values()->map(fn ($p) => ['plot_id' => $p->id, 'living' => 85, 'assessed' => 20, 'diseased' => 2, 'pest_affected' => 1])->all();
    $this->actingAs(moneyUser())->post(route('crops.counts.store', $season), ['counted_on' => DiaryRecorder::today(), 'rows' => $rows])->assertSessionHas('success');

    expect(CropPlotCount::count())->toBe(4)->and(CropPlotCount::first()->week_no)->toBe(12);
    $diva = app(CropScorecard::class)->forSeason($season->fresh())['rows']->firstWhere('name', 'Diva F1');
    expect($diva['disease_pct'])->toBe(10.0)->and($diva['pest_pct'])->toBe(5.0);
});

it('imports the farm\'s Excel tracker after a preview, and warns before importing the same file twice', function () {
    $season = moneySeason();
    // The farm's own tracker template, filled in with Excel-style rows (made with openpyxl, as Excel would save it)
    $path = sys_get_temp_dir() . '/tracker-test.xlsx';
    copy(base_path('tests/fixtures/tomato-tracker-filled.xlsx'), $path);
    $upload = fn () => new UploadedFile($path, 'Tomato tracker.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $user = moneyUser();
    $this->actingAs($user)->post(route('crops.import.preview', $season), ['workbook' => $upload()])->assertOk()
        ->assertSee('Check the import')->assertSee('1 rows will be skipped')->assertSee('no plot for Platinum F1 B9')->assertSee('₦108,000');
    expect(Expense::count())->toBe(0);

    $batch = ImportBatch::latest('id')->first();
    $this->actingAs($user)->post(route('crops.import.confirm', [$season, $batch]))->assertRedirect(route('crops.scorecard', $season));

    $season->refresh()->load('plots');
    $c26b1 = $season->plots->firstWhere('label', 'C26-B1');
    expect($season->crate_kg)->toBe(24.0)
        ->and($season->plots->where('crop_variety_id', vid($season, 'D'))->sum('established_stands'))->toBe(340)
        ->and(CropPlotCount::first()->diseased)->toBe(1)
        ->and(ProduceLot::where('crop_plot_id', $c26b1->id)->where('grade', 'Reject')->first()->quantity)->toBe(5.0)   // 3 kg graded Reject + 2 kg from the A row's Reject column, one lot per grade
        ->and(ProduceLot::where('crop_plot_id', $c26b1->id)->where('grade', 'A')->first()->on_hand)->toBe(5.0);
    expect((float) ProduceLot::where('crop_plot_id', $c26b1->id)->sum('quantity'))->toBe(35.0);   // 30 A + 2 reject column + 3 Reject row
    $sale = ProduceMovement::where('type', 'sold')->first();
    expect($sale->amount)->toBe(16250.0)->and($sale->customer->name)->toBe('Mama Nkechi')->and($sale->reference)->toBe('R-001')
        ->and(Expense::where('enterprise', 'crops')->sum('amount'))->toEqual(108000)
        ->and(Expense::whereNull('crop_variety_id')->first()->category)->toBe('irrigation');

    $this->actingAs($user)->post(route('crops.import.preview', $season), ['workbook' => $upload()])->assertSee('already been imported');
});
