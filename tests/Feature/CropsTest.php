<?php

use App\Models\Crop;
use App\Models\CropSeason;
use App\Models\LandUnit;
use App\Models\User;
use App\Services\CropCalendar;
use App\Services\CropProfileSuggester;
use App\Services\CropSeasonBuilder;
use App\Support\Area;
use App\Support\CropTemplates;
use App\Support\FarmSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const CROP_PERMS = ['View land', 'Manage land', 'View crops', 'Manage crop seasons', 'Record crop observations', 'Manage crop setup', 'View flock'];

function cropUser(array $perms = CROP_PERMS): User
{
    $user = User::factory()->create();
    foreach ($perms as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $user->givePermissionTo($perms);

    return $user;
}

/** The trial from the plan: 400 / 350 / 250 plants, 4 blocks, 1.0 m x 0.5 m. */
function trialSeason(array $dates = ['transplant_date' => '2026-12-01']): CropSeason
{
    $crop = CropTemplates::install('tomato');
    $field = LandUnit::create(['name' => 'Trial field', 'kind' => 'field', 'area_value' => 750, 'area_unit' => 'm2']);
    $season = CropSeason::create($dates + ['crop_id' => $crop->id, 'land_unit_id' => $field->id, 'name' => 'Tomato variety trial', 'type' => 'trial',
        'row_spacing_m' => 1.0, 'plant_spacing_m' => 0.5, 'cost_allocation' => 'plants']);
    $v = $crop->varieties->keyBy('code');
    app(CropSeasonBuilder::class)->build($season, [
        ['variety_id' => $v['C26']->id, 'plants' => 400],
        ['variety_id' => $v['D']->id, 'plants' => 350],
        ['variety_id' => $v['P']->id, 'plants' => 250],
    ], 4, true, 42);

    return $season->fresh(['plots.variety', 'crop']);
}

it('converts acres, hectares, square feet and local plots to square metres', function () {
    expect(Area::toM2(1, 'acre'))->toBe(4046.8564)
        ->and(Area::toM2(1, 'hectare'))->toBe(10000.0)
        ->and(Area::toM2(1, 'plot'))->toBe(464.5152);

    FarmSettings::set(['plot_size_m2' => 600]);
    expect(Area::toM2(2, 'plot'))->toBe(1200.0)
        ->and(Area::label(1, 'acre'))->toBe('1 acre')
        ->and(Area::label(2.5, 'plot'))->toBe('2.5 plots')
        ->and(Area::label(300, 'm2'))->toBe('300 m²')
        ->and(Area::label(1200, 'm2'))->toBe('1,200 m²');
});

it('keeps a land register with sizes in the farm\'s own units', function () {
    $user = cropUser();
    $this->actingAs($user)->post(route('land.store'), ['name' => 'Field A', 'kind' => 'field', 'area_value' => 2, 'area_unit' => 'acre', 'tenure' => 'owned'])
        ->assertRedirect();
    $field = LandUnit::firstWhere('name', 'Field A');
    expect($field->area_m2)->toBe(8093.7128)->and($field->farm_id)->toBe(1);

    $this->actingAs($user)->post(route('land.store'), ['name' => 'Layer house 2', 'kind' => 'poultry_house', 'area_value' => 3, 'area_unit' => 'plot', 'tenure' => 'leased', 'lease_ends' => '2028-12-31'])
        ->assertRedirect();

    $this->actingAs($user)->get(route('land.index'))->assertOk()->assertSee('Field A')->assertSee('2 acres')->assertSee('Layer house 2')->assertSee('3 plots');
    $this->actingAs($user)->get(route('land.show', $field))->assertOk()->assertSee('No crop seasons on this land yet');
});

it('will not delete land that has crop history', function () {
    $season = trialSeason();
    $this->actingAs(cropUser())->delete(route('land.destroy', $season->land))->assertSessionHas('warning');
    expect(LandUnit::find($season->land_unit_id))->not->toBeNull();
});

it('installs the tomato starter profile from the trial plan', function () {
    $crop = CropTemplates::install('tomato');

    expect($crop->stages)->toHaveCount(7)
        ->and($crop->activities)->toHaveCount(9)
        ->and($crop->varieties->pluck('name')->all())->toBe(['Cobra 26 F1', 'Diva F1', 'Platinum F1'])
        ->and($crop->first_harvest_week)->toBe(10)
        ->and($crop->changes()->first()->source)->toBe('template');
});

it('creates the trial plots: varieties split across blocks, labelled, with area from spacing', function () {
    $season = trialSeason();

    expect($season->plots)->toHaveCount(12)
        ->and($season->plots->sum('planted_stands'))->toBe(1000)
        ->and($season->plots->where('variety.code', 'D')->sortBy('block_no')->pluck('planted_stands')->values()->all())->toBe([88, 87, 88, 87])
        ->and($season->plots->where('variety.code', 'P')->sum('planted_stands'))->toBe(250)
        ->and($season->plots->pluck('label')->all())->toContain('C26-B1', 'D-B4', 'P-B2')
        ->and($season->areaM2())->toBe(500.0);

    // each block holds each variety once, in strip positions 1-3
    foreach (range(1, 4) as $b) {
        expect($season->plots->where('block_no', $b)->pluck('strip_order')->sort()->values()->all())->toBe([1, 2, 3]);
    }
    expect(CropSeasonBuilder::split(250, 4))->toBe([63, 62, 63, 62]);
});

it('shows the week, stage, activities due and expected harvest', function () {
    $season = trialSeason();
    $cal = app(CropCalendar::class);

    $st = $cal->status($season, Carbon::parse('2027-01-01'));        // 31 days after transplanting
    expect($st['week'])->toBe(5)
        ->and($st['stage']->name)->toBe('Flowering and fruit set')
        ->and($st['phase'])->toBe('growing')
        ->and($st['expected_harvest']->toDateString())->toBe('2027-02-02')
        ->and($st['days_to_harvest'])->toBe(32)
        ->and($st['due']->pluck('name')->all())->toContain('Scouting for pests and diseases', 'Fertigation to the weekly N-P-K target')
        ->and($st['due']->pluck('name')->all())->not->toContain('Harvest, grade and weigh by plot')
        ->and($cal->headline($st))->toBe('Week 5 of 12 · Flowering and fruit set');

    $st = $cal->status($season, Carbon::parse('2027-02-05'));
    expect($st['week'])->toBe(10)->and($st['phase'])->toBe('harvesting')->and($st['due']->pluck('name')->all())->toContain('Harvest, grade and weigh by plot');

    expect($cal->status($season, Carbon::parse('2026-11-20'))['week'])->toBeNull();
});

it('estimates the transplant date from the nursery period when only the sowing date is known', function () {
    $season = trialSeason(['sowing_date' => '2026-11-01']);
    $st = app(CropCalendar::class)->status($season, Carbon::parse('2026-11-10'));

    expect($st['week'])->toBe(0)
        ->and($st['stage']->name)->toBe('Nursery and hardening')
        ->and($st['reference_estimated'])->toBeTrue()
        ->and($st['reference']->toDateString())->toBe('2026-12-01');   // 30 days = middle of 25-35
});

it('uses a variety\'s own first-harvest week for its plots', function () {
    $season = trialSeason();
    $season->crop->varieties->firstWhere('code', 'P')->update(['first_harvest_week' => 9]);
    $season->load('plots.variety');
    $cal = app(CropCalendar::class);

    expect($cal->firstHarvestWeek($season, $season->plots->firstWhere('variety.code', 'P')))->toBe(9)
        ->and($cal->firstHarvestWeek($season, $season->plots->firstWhere('variety.code', 'D')))->toBe(10);
});

it('suggests timings from seed packets and from the farm\'s own seasons, and logs accepted changes', function () {
    $season = trialSeason();
    $crop = $season->crop;
    $crop->varieties->firstWhere('code', 'D')->update(['days_to_maturity' => 70]);
    $season->update(['actual_first_harvest' => '2027-02-10']);   // day 71 -> week 11
    $flowering = $crop->stages->firstWhere('name', 'Flowering and fruit set');
    $season->observations()->create(['crop_stage_id' => $flowering->id, 'observed_on' => '2027-01-08']); // day 38 -> week 6

    $s = collect(app(CropProfileSuggester::class)->suggestions($crop->fresh()))->keyBy('key');
    expect($s)->toHaveKeys(['crop.first_harvest_week', "stage.{$flowering->id}.start_week"])
        ->and($s['crop.first_harvest_week']['suggested'])->toBe(11)
        ->and($s['crop.first_harvest_week']['reason'])->toContain('1 season only')
        ->and($s->first(fn ($x) => str_starts_with($x['key'], 'variety.'))['suggested'])->toBe(11);

    $user = cropUser();
    $this->actingAs($user)->post(route('crops.setup.accept', $crop), ['key' => 'crop.first_harvest_week'])->assertSessionHas('success');
    expect($crop->fresh()->first_harvest_week)->toBe(11)
        ->and($crop->changes()->first()->source)->toBe('suggestion')
        ->and($crop->changes()->first()->user_id)->toBe($user->id);
});

it('lets the admin edit stages, activities and varieties, and logs what changed', function () {
    $crop = CropTemplates::install('tomato');
    $user = cropUser();
    $stages = $crop->stages->values()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'start_week' => $s->start_week, 'end_week' => $s->end_week, 'signs' => $s->signs, 'watch_for' => $s->watch_for])->all();
    $stages[6]['end_week'] = 16;                                              // harvest runs longer
    $activities = $crop->activities->values()->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'activity_type' => $a->activity_type,
        'start_week' => $a->start_week, 'end_week' => $a->end_week, 'frequency' => $a->frequency, 'times_per_week' => $a->times_per_week, 'notes' => $a->notes])->all();
    $activities[0]['remove'] = 1;
    $activities[] = ['name' => 'Staking and tying', 'activity_type' => 'staking', 'start_week' => 3, 'end_week' => 6, 'frequency' => 'weekly'];

    $this->actingAs($user)->put(route('crops.setup.update', $crop), [
        'name' => 'Tomato', 'reference' => 'transplant', 'cycle_weeks' => 16, 'first_harvest_week' => 10, 'crate_kg' => 22, 'grades' => 'A, B, C, Reject', 'active' => 1,
        'stages' => $stages, 'activities' => $activities,
        'varieties' => [['name' => 'Roma VF', 'code' => 'R', 'days_to_maturity' => 75]],
    ])->assertRedirect();

    $crop->refresh()->load('stages', 'activities', 'varieties');
    expect($crop->cycle_weeks)->toBe(16)->and($crop->crate_kg)->toBe(22.0)
        ->and($crop->stages->firstWhere('name', 'Harvest')->end_week)->toBe(16)
        ->and($crop->activities->pluck('name'))->toContain('Staking and tying')->not->toContain('Sow nursery trays (25–35 days before transplanting)')
        ->and($crop->varieties)->toHaveCount(4);
    $log = $crop->changes()->first()->summary;
    expect($log)->toContain('changed stage Harvest')->not->toContain('changed stage Establishment')
        ->toContain('cycle weeks: 12 → 16')->toContain('added activity Staking and tying')->toContain('added variety Roma VF');
});

it('creates a season from the form and shows it on every crop screen', function () {
    $crop = CropTemplates::install('tomato');
    $field = LandUnit::create(['name' => 'Trial field', 'kind' => 'field', 'area_value' => 0.18, 'area_unit' => 'acre']);
    $user = cropUser();
    $plants = $crop->varieties->mapWithKeys(fn ($v) => [$v->id => ['C26' => 400, 'D' => 350, 'P' => 250][$v->code]])->all();
    $transplant = now()->subDays(31)->toDateString();

    $this->actingAs($user)->post(route('crops.seasons.store'), [
        'crop_id' => $crop->id, 'name' => 'Tomato trial', 'type' => 'trial', 'land_unit_id' => $field->id, 'transplant_date' => $transplant,
        'row_spacing_m' => 1, 'plant_spacing_m' => 0.5, 'cost_allocation' => 'plants', 'blocks' => 4, 'randomise' => 1, 'plants' => $plants,
    ])->assertRedirect();
    $season = CropSeason::firstWhere('name', 'Tomato trial');
    expect($season->plots)->toHaveCount(12);

    $this->actingAs($user)->get(route('crops.index'))->assertOk()->assertSee('Week 5 of 12 · Flowering and fruit set')->assertSee('Due this week')->assertSee('Crop calendar');
    $this->actingAs($user)->get(route('crops.seasons.show', $season))->assertOk()
        ->assertSee('Week 5 of 12 · Flowering and fruit set')->assertSee('Scouting for pests and diseases')->assertSee('C26-B1')->assertSee('500 m²')
        ->assertSee('Tuta absoluta');
    $this->actingAs($user)->get(route('land.show', $field))->assertOk()->assertSee('Tomato trial');
    $this->actingAs($user)->get(route('crops.seasons.create'))->assertOk()->assertSee('Cobra 26 F1');
    $this->actingAs($user)->get(route('crops.setup.index'))->assertOk()->assertSee('Tomato');
    $this->actingAs($user)->get(route('crops.setup.edit', $crop))->assertOk()->assertSee('Growth stages')->assertSee('Change log');
});

it('asks for plants and a date before creating a season', function () {
    $crop = CropTemplates::install('tomato');
    $this->actingAs(cropUser())->post(route('crops.seasons.store'), ['crop_id' => $crop->id, 'name' => 'X', 'type' => 'production', 'cost_allocation' => 'plants', 'blocks' => 1])
        ->assertSessionHasErrors('plants');
    expect(CropSeason::count())->toBe(0);
});

it('records stages seen in the field with a photo, and established stands per plot', function () {
    Storage::fake('public');
    $season = trialSeason(['transplant_date' => now()->subDays(31)->toDateString()]);
    $user = cropUser();
    $stage = $season->crop->stages->firstWhere('name', 'Flowering and fruit set');
    $plot = $season->plots->first();

    $this->actingAs($user)->post(route('crops.observations.store', $season), [
        'crop_stage_id' => $stage->id, 'crop_plot_id' => $plot->id, 'observed_on' => now()->toDateString(), 'notes' => 'First open flowers',
        'photo' => UploadedFile::fake()->image('flowers.jpg'),
    ])->assertSessionHas('success');
    $obs = $season->observations()->first();
    Storage::disk('public')->assertExists($obs->photo_path);

    $this->actingAs($user)->put(route('crops.seasons.plots', $season), ['plots' => [$plot->id => ['established_stands' => 97, 'planted_stands' => 100]]])->assertRedirect();
    expect($plot->fresh()->established_stands)->toBe(97);

    $this->actingAs($user)->get(route('crops.seasons.show', $season))->assertOk()->assertSee('First open flowers');
});

it('keeps crops and land behind their permissions', function () {
    $season = trialSeason();
    $viewer = cropUser(['View crops', 'View land']);
    $this->actingAs($viewer)->get(route('crops.seasons.show', $season))->assertOk();
    $this->actingAs($viewer)->get(route('crops.setup.index'))->assertForbidden();
    $this->actingAs($viewer)->post(route('land.store'), ['name' => 'X'])->assertForbidden();
    $this->actingAs($viewer)->post(route('crops.observations.store', $season), [])->assertForbidden();
    $this->actingAs(cropUser(['View flock']))->get(route('crops.index'))->assertForbidden();
});
