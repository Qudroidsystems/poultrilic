<?php

use App\Models\CropSeason;
use App\Models\DiaryChange;
use App\Models\DiaryEntry;
use App\Models\LandUnit;
use App\Models\User;
use App\Services\CropSeasonBuilder;
use App\Services\DiaryPlanner;
use App\Services\DiaryRecorder;
use App\Support\CropTemplates;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

const DIARY_ALL = ['View diary', 'Create diary entry', 'Update diary entry', 'Delete diary entry', 'Approve diary', 'View crops'];
const DIARY_KEEPER = ['View diary', 'Create diary entry', 'Update diary entry', 'View crops'];

function diaryUser(array $perms = DIARY_ALL): User
{
    $user = User::factory()->create();
    foreach ($perms as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $user->givePermissionTo($perms);

    return $user;
}

/** Tomato trial transplanted 31 days ago (week 5), 12 plots of 1.0 m x 0.5 m. */
function diarySeason(): CropSeason
{
    $crop = CropTemplates::install('tomato');
    $field = LandUnit::create(['name' => 'Trial field', 'kind' => 'field', 'area_value' => 750, 'area_unit' => 'm2']);
    $season = CropSeason::create(['crop_id' => $crop->id, 'land_unit_id' => $field->id, 'name' => 'Tomato trial', 'type' => 'trial',
        'transplant_date' => Carbon::parse(DiaryRecorder::today())->subDays(31), 'row_spacing_m' => 1, 'plant_spacing_m' => 0.5, 'cost_allocation' => 'plants']);
    $v = $crop->varieties->keyBy('code');
    app(CropSeasonBuilder::class)->build($season, [['variety_id' => $v['C26']->id, 'plants' => 400], ['variety_id' => $v['D']->id, 'plants' => 350], ['variety_id' => $v['P']->id, 'plants' => 250]], 4, false);

    return $season->fresh(['plots', 'crop.activities']);
}

function scoutingTemplate(CropSeason $s)
{
    return $s->crop->activities->firstWhere('activity_type', 'scouting');
}

it('records crop work from the planned list, taking the area from the plots chosen', function () {
    Storage::fake('public');
    $season = diarySeason();
    $user = diaryUser();
    $scout = scoutingTemplate($season);
    $plots = $season->plots->where('block_no', 1);   // 3 plots: 50 + 44 + 31.5 m²

    $this->actingAs($user)->get(route('diary.create', ['season' => $season->id, 'template' => $scout->id]))->assertOk()->assertSee('Scouting for pests and diseases');

    $this->actingAs($user)->post(route('diary.store'), [
        'entry_date' => DiaryRecorder::today(), 'start_time' => '07:00', 'end_time' => '08:30', 'activity_type' => 'scouting', 'title' => 'Scouted block 1',
        'crop_season_id' => $season->id, 'crop_activity_template_id' => $scout->id, 'plot_ids' => $plots->pluck('id')->all(),
        'workers' => [['name' => 'Tunde', 'hours' => 1.5], ['name' => '']], 'inputs' => [['item' => '']],
        'notes' => 'Two leaf mines on D-B1', 'photos' => [UploadedFile::fake()->image('mine.jpg')],
    ])->assertRedirect(route('diary.index', ['date' => DiaryRecorder::today()]));

    $e = DiaryEntry::first();
    expect($e->area_m2)->toBe(125.5)
        ->and($e->land_unit_id)->toBe($season->land_unit_id)
        ->and($e->workers)->toHaveCount(1)
        ->and($e->review_flags)->toBeNull()
        ->and($e->is_late)->toBeFalse()
        ->and($e->recorded_by)->toBe($user->id)
        ->and($e->photos)->toHaveCount(1);

    $plan = app(DiaryPlanner::class)->forSeason($season, Carbon::parse(DiaryRecorder::today()));
    $item = collect($plan['items'])->first(fn ($i) => $i['activity']->id === $scout->id);
    expect($item['done'])->toBe(1)->and($item['required'])->toBe(2)->and($item['complete'])->toBeFalse()->and($item['done_today'])->toBeTrue();

    $this->actingAs($user)->get(route('diary.index'))->assertOk()->assertSee('Scouted block 1')->assertSee('Tunde 1.5h')->assertSee('1 of 2 this week')->assertSee('125.5')->assertDontSee('No crop work planned');
    $this->actingAs($user)->get(route('crops.seasons.show', $season))->assertOk()->assertSee('1 of 2 done this week')->assertSee('Scouted block 1');
});

it('uses the whole season\'s area when no plots are ticked', function () {
    $season = diarySeason();
    app(DiaryRecorder::class)->save(['entry_date' => DiaryRecorder::today(), 'activity_type' => 'weeding', 'title' => 'Weeded all blocks',
        'crop_season_id' => $season->id, 'workers' => [['name' => 'Bisi', 'hours' => 6]]], null, null);

    expect(DiaryEntry::first()->area_m2)->toBe(500.0);
});

it('flags work on land without an area, and entries without workers', function () {
    app(DiaryRecorder::class)->save(['entry_date' => DiaryRecorder::today(), 'activity_type' => 'spraying', 'title' => 'Sprayed the pepper'], null, null);
    expect(DiaryEntry::first()->review_flags)->toBe(['no_area', 'no_workers']);

    app(DiaryRecorder::class)->save(['entry_date' => DiaryRecorder::today(), 'activity_type' => 'egg_collection', 'title' => 'Eggs, house 2',
        'quantity' => 41, 'quantity_unit' => 'crates', 'workers' => [['name' => 'Ade', 'hours' => 1]]], null, null);
    expect(DiaryEntry::latest('id')->first()->review_flags)->toBeNull();
});

it('records the area in acres or plots and keeps square metres behind it', function () {
    app(DiaryRecorder::class)->save(['entry_date' => DiaryRecorder::today(), 'activity_type' => 'land_preparation', 'title' => 'Cleared Field B',
        'area_value' => 2, 'area_unit' => 'acre', 'workers' => [['name' => 'Contract gang', 'units' => 2]]], null, null);
    expect(DiaryEntry::first()->area_m2)->toBe(8093.7128);
});

it('asks why when work is recorded after the day, and refuses future dates', function () {
    $user = diaryUser();
    $yesterday = Carbon::parse(DiaryRecorder::today())->subDay()->toDateString();
    $base = ['activity_type' => 'feeding', 'title' => 'Fed house 1', 'workers' => [['name' => 'Ade', 'hours' => 1]]];

    $this->actingAs($user)->post(route('diary.store'), $base + ['entry_date' => $yesterday])->assertSessionHasErrors('late_reason');
    $this->actingAs($user)->post(route('diary.store'), $base + ['entry_date' => $yesterday, 'late_reason' => 'No network at the pen'])->assertRedirect();
    $e = DiaryEntry::first();
    expect($e->is_late)->toBeTrue()->and($e->review_flags)->toBe(['late'])->and($e->late_reason)->toBe('No network at the pen');

    $this->actingAs($user)->post(route('diary.store'), $base + ['entry_date' => Carbon::parse(DiaryRecorder::today())->addDay()->toDateString()])->assertSessionHasErrors('entry_date');
});

it('locks a day once the farm manager approves it; later changes need a reason and are logged', function () {
    $manager = diaryUser();
    $keeper = diaryUser(DIARY_KEEPER);
    $today = DiaryRecorder::today();
    $entry = app(DiaryRecorder::class)->save(['entry_date' => $today, 'activity_type' => 'harvest', 'title' => 'First pick', 'area_value' => 100, 'area_unit' => 'm2',
        'quantity' => 40, 'quantity_unit' => 'kg', 'workers' => [['name' => 'Bisi', 'hours' => 2]]], null, $keeper);

    $this->actingAs($keeper)->post(route('diary.approve'), ['date' => $today])->assertForbidden();
    $this->actingAs($manager)->post(route('diary.approve'), ['date' => $today])->assertRedirect();
    $this->actingAs($manager)->get(route('diary.index'))->assertSee('Approved by ' . $manager->name);

    $form = ['entry_date' => $today, 'activity_type' => 'harvest', 'title' => 'First pick', 'area_value' => 100, 'area_unit' => 'm2', 'quantity' => 46, 'quantity_unit' => 'kg',
        'workers' => [['name' => 'Bisi', 'hours' => 2]]];
    $this->actingAs($keeper)->put(route('diary.update', $entry), $form)->assertForbidden();
    $this->actingAs($keeper)->post(route('diary.store'), $form + ['title' => 'Second pick'])->assertSessionHasErrors('entry_date');
    $this->actingAs($manager)->put(route('diary.update', $entry), $form)->assertSessionHasErrors('change_reason');
    $this->actingAs($manager)->put(route('diary.update', $entry), $form + ['change_reason' => 'Scale was re-checked'])->assertRedirect();

    expect($entry->fresh()->quantity)->toBe(46.0);
    $change = DiaryChange::first();
    expect($change->changes)->toEqual(['quantity' => [40, 46]])->and($change->reason)->toBe('Scale was re-checked')->and($change->user_id)->toBe($manager->id);

    $this->actingAs($manager)->delete(route('diary.destroy', $entry), ['change_reason' => 'Duplicate'])->assertRedirect();
    expect(DiaryEntry::count())->toBe(0)->and(DiaryChange::where('action', 'deleted')->first()->changes['title'])->toBe('First pick');

    $this->actingAs($manager)->post(route('diary.reopen'), ['date' => $today, 'reason' => 'Late harvest records'])->assertRedirect();
    $this->actingAs($keeper)->post(route('diary.store'), $form + ['title' => 'Second pick'])->assertRedirect();
    expect(DiaryEntry::count())->toBe(1);
});

it('audits ordinary edits before approval too', function () {
    $user = diaryUser();
    $entry = app(DiaryRecorder::class)->save(['entry_date' => DiaryRecorder::today(), 'activity_type' => 'feeding', 'title' => 'Fed house 1',
        'workers' => [['name' => 'Ade', 'hours' => 1]]], null, $user);
    $this->actingAs($user)->put(route('diary.update', $entry), ['entry_date' => DiaryRecorder::today(), 'activity_type' => 'feeding', 'title' => 'Fed house 1 and 2',
        'workers' => [['name' => 'Ade', 'hours' => 2]]])->assertRedirect();

    $c = DiaryChange::first()->changes;
    expect($c['title'])->toBe(['Fed house 1', 'Fed house 1 and 2'])->and($c['workers'])->toBe(['Ade 1h', 'Ade 2h']);
    $this->actingAs($user)->get(route('diary.edit', $entry))->assertOk()->assertSee('Change history');
});

it('shows the last 14 days and keeps the diary behind its permissions', function () {
    $season = diarySeason();
    $viewer = diaryUser(['View diary']);
    $this->actingAs($viewer)->get(route('diary.index'))->assertOk()->assertSee('Last 14 days')->assertSee('Tomato trial')->assertDontSee('Record work</a>', false);
    $this->actingAs($viewer)->get(route('diary.create'))->assertForbidden();
    $this->actingAs(diaryUser(['View crops']))->get(route('diary.index'))->assertForbidden();
});
