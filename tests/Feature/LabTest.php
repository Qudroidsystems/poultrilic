<?php

use App\Models\Expense;
use App\Models\LabSample;
use App\Models\LabTestType;
use App\Models\LandUnit;
use App\Models\User;
use App\Models\WaterSource;
use App\Services\DiaryRecorder;
use App\Services\LabBook;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function labuser(): User
{
    $u = User::factory()->create();
    foreach (['View lab tests', 'Record lab tests', 'Manage lab tests'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo(['View lab tests', 'Record lab tests', 'Manage lab tests']);

    return $u;
}

it('records a soil sample, flags results against the ranges and keeps the lab report', function () {
    Storage::fake('local');
    $u = labuser();
    $this->actingAs($u)->post(route('lab.starter'))->assertSessionHasNoErrors();
    expect(LabTestType::count())->toBe(6);
    $this->actingAs($u)->post(route('lab.starter'));
    expect(LabTestType::count())->toBe(6);

    $field = LandUnit::create(['name' => 'Block 2', 'kind' => 'field', 'area_value' => 1, 'area_unit' => 'acre']);
    $soil = LabTestType::where('sample_kind', 'soil')->first();
    $today = DiaryRecorder::today();
    $this->actingAs($u)->post(route('lab.store'), ['lab_test_type_id' => $soil->id, 'sampled_on' => $today, 'sent_on' => $today, 'land_unit_id' => $field->id, 'description' => '12 cores, 0–20 cm',
        'lab_name' => 'IITA Ibadan', 'cost' => 15000])->assertRedirect();
    $s = LabSample::first();
    expect($s->number)->toStartWith('LAB-')->and(round($s->area_m2))->toBe(4047.0)->and(Expense::first()->amount)->toEqual(15000)->and(Expense::first()->enterprise)->toBe('crops');

    $ph = $soil->parameters()->where('name', 'pH (water)')->first();
    $p = $soil->parameters()->where('name', 'like', 'Available phosphorus%')->first();
    $tex = $soil->parameters()->where('name', 'Texture')->first();
    $this->actingAs($u)->post(route('lab.results', $s), ['values' => [$ph->id => '5.4', $p->id => '22', $tex->id => 'Sandy loam'], 'interpretation' => 'Lime 1 t/ha',
        'report' => UploadedFile::fake()->create('report.pdf', 120, 'application/pdf')])->assertSessionHasNoErrors();
    $s = $s->fresh('results');
    expect($s->results->firstWhere('lab_parameter_id', $ph->id)->flag)->toBe('low')->and($s->results->firstWhere('lab_parameter_id', $p->id)->flag)->toBe('ok')
        ->and($s->results->firstWhere('lab_parameter_id', $tex->id)->text_value)->toBe('Sandy loam')->and($s->report_path)->not->toBeNull();
    Storage::disk('local')->assertExists($s->report_path);

    $sm = app(LabBook::class)->summary();
    expect($sm['out_of_range'])->toHaveCount(1)->and($sm['waiting'])->toHaveCount(0);
    $this->actingAs($u)->get(route('lab.index'))->assertOk()->assertSee('outside the usual range');
    $this->actingAs($u)->get(route('lab.show', $s))->assertOk()->assertSee('Lime 1 t/ha');
    $this->actingAs($u)->get(route('lab.report', $s))->assertOk();
});

it('reminds when a water source has no recent test and when results are late', function () {
    $u = labuser();
    app(LabBook::class)->seedTemplates();
    $src = WaterSource::create(['name' => 'Borehole', 'kind' => 'borehole', 'measured_by' => 'meter']);
    expect(app(LabBook::class)->summary()['water_due']->pluck('id')->all())->toBe([$src->id]);
    $w = LabTestType::where('name', 'like', 'Drinking%')->first();
    $old = Carbon::parse(DiaryRecorder::today())->subDays(20)->toDateString();
    app(LabBook::class)->createSample(['lab_test_type_id' => $w->id, 'sampled_on' => $old, 'sent_on' => $old, 'water_source_id' => $src->id], $u);
    $sm = app(LabBook::class)->summary();
    expect($sm['water_due'])->toHaveCount(0)->and($sm['late'])->toHaveCount(1);
    $this->actingAs($u)->get(route('lab.setup'))->assertOk()->assertSee('E. coli');
});
