<?php

use App\Models\DiaryEntry;
use App\Models\Setting;
use App\Models\Sop;
use App\Models\User;
use App\Models\Worker;
use App\Services\DiaryRecorder;
use App\Services\SopBook;
use App\Support\FarmSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function sopuser(): User
{
    $u = User::factory()->create();
    foreach (['View SOPs', 'Manage SOPs', 'Approve SOPs', 'Record training', 'Manage staff list'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo(['View SOPs', 'Manage SOPs', 'Approve SOPs', 'Record training', 'Manage staff list']);

    return $u;
}

it('versions an SOP: drafts need approval, approving retires the old version, translations are kept per version', function () {
    $u = sopuser();
    $this->actingAs($u)->post(route('sops.starter'))->assertSessionHasNoErrors();
    expect(Sop::count())->toBe(6);
    $spray = Sop::where('code', 'SOP-002')->first();
    expect($spray->high_risk)->toBeTrue()->and($spray->current())->toBeNull();

    $v1 = $spray->versions()->first();
    $this->actingAs($u)->post(route('sops.approve', $v1))->assertSessionHasNoErrors();
    expect($spray->current()->id)->toBe($v1->id);
    $this->actingAs($u)->post(route('sops.translate', $v1), ['language' => 'yo', 'body' => 'Itumọ̀ …', 'translated_by' => 'Bola'])->assertSessionHasNoErrors();

    $this->actingAs($u)->post(route('sops.versions.store', $spray), ['body' => "1. New step\n2. Another", 'changes' => 'Added wind limit']);
    expect($spray->current()->version)->toBe(1);
    $v2 = $spray->versions()->where('status', 'draft')->first();
    $this->actingAs($u)->post(route('sops.approve', $v2));
    expect($spray->fresh()->current()->version)->toBe(2)->and($v1->fresh()->status)->toBe('retired');
    $this->actingAs($u)->get(route('sops.show', $spray))->assertOk()->assertSee('New step');
    $this->actingAs($u)->get(route('sops.index'))->assertOk()->assertSee('SOP-006');
});

it('only lets trained staff do high-risk work and tracks refreshers', function () {
    $u = sopuser();
    app(SopBook::class)->seedStarters($u);
    $spray = Sop::where('code', 'SOP-002')->first();
    app(SopBook::class)->approve($spray->versions()->first(), $u);
    $this->actingAs($u)->post(route('staff.store'), ['name' => 'Tunde Ade', 'kind' => 'permanent', 'job_title' => 'Field hand'])->assertSessionHasNoErrors();
    $tunde = Worker::first();
    $today = DiaryRecorder::today();
    $rec = app(DiaryRecorder::class);
    $data = ['entry_date' => $today, 'activity_type' => 'spraying', 'title' => 'Spray', 'area_value' => 100, 'area_unit' => 'm2', 'workers' => [['name' => 'tunde  ade']]];

    expect(fn () => $rec->save($data, null, $u))->toThrow(\Illuminate\Validation\ValidationException::class, 'not trained on SOP-002');
    expect(fn () => $rec->save(array_merge($data, ['workers' => [['name' => 'Stranger']]]), null, $u))->toThrow(\Illuminate\Validation\ValidationException::class, 'not on the staff list');

    // Trained 13 months ago (refresh every 12): expired; trained today: fine and linked to the staff list
    $old = Carbon::parse($today)->subMonths(13)->toDateString();
    $this->actingAs($u)->post(route('sops.train'), ['worker_ids' => [$tunde->id], 'sop_id' => $spray->id, 'trained_on' => $old, 'method' => 'on_the_job', 'passed' => 1]);
    expect(fn () => $rec->save($data, null, $u))->toThrow(\Illuminate\Validation\ValidationException::class, 'refresher');
    $this->actingAs($u)->post(route('sops.train'), ['worker_ids' => [$tunde->id], 'sop_id' => $spray->id, 'trained_on' => $today, 'method' => 'assessment', 'passed' => 1]);
    $e = $rec->save($data, null, $u);
    expect($e->workers()->first()->worker_id)->toBe($tunde->id)->and(app(SopBook::class)->status($tunde->id, $spray->id)['status'])->toBe('valid');

    // Rule 1 = flag instead of refuse; low-risk work is never blocked
    FarmSettings::set(['competency_rule' => 1]);
    $f = $rec->save(array_merge($data, ['workers' => [['name' => 'Stranger']]]), null, $u);
    expect($f->review_flags)->toContain('untrained');
    $ok = $rec->save(['entry_date' => $today, 'activity_type' => 'weeding', 'title' => 'Weeding', 'area_value' => 100, 'area_unit' => 'm2', 'workers' => [['name' => 'Stranger']]], null, $u);
    expect($ok->review_flags ?? [])->not->toContain('untrained');

    $this->actingAs($u)->get(route('sops.matrix'))->assertOk()->assertSee('Tunde Ade');
    $this->actingAs($u)->get(route('staff.index'))->assertOk()->assertSee('Field hand');
});
