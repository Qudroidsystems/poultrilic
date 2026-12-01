<?php

namespace App\Http\Controllers;

use App\Models\CropSeason;
use App\Models\FeedType;
use App\Models\Flock;
use App\Models\LabParameter;
use App\Models\LabSample;
use App\Models\LabTestType;
use App\Models\LandUnit;
use App\Models\WaterSource;
use App\Services\DiaryRecorder;
use App\Services\LabBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Soil, water and lab tests. */
class LabController extends Controller
{
    public function __construct(private LabBook $book)
    {
        $this->middleware('permission:View lab tests', ['only' => ['index', 'show', 'report']]);
        $this->middleware('permission:Record lab tests', ['only' => ['store', 'update', 'results']]);
        $this->middleware('permission:Manage lab tests', ['only' => ['setup', 'starter', 'storeType', 'updateType', 'storeParameter', 'updateParameter']]);
    }

    public function index(Request $request)
    {
        $type = $request->query('type');

        return view('lab.index', ['pagetitle' => 'Soil, water and lab tests', 'today' => DiaryRecorder::today(), 'summary' => $this->book->summary(),
            'types' => LabTestType::where('active', true)->orderBy('name')->get(), 'type' => $type,
            'samples' => LabSample::with('type', 'land', 'season', 'source', 'flock', 'feedType', 'results')->when($type, fn ($q) => $q->where('lab_test_type_id', $type))
                ->latest('sampled_on')->latest('id')->paginate(30)->withQueryString(),
            'lands' => LandUnit::orderBy('name')->get(['id', 'name', 'area_m2']), 'seasons' => CropSeason::orderByDesc('id')->get(['id', 'name']),
            'sources' => WaterSource::orderBy('name')->get(['id', 'name']), 'flocks' => Flock::where('status', 'active')->orderBy('name')->get(), 'feedTypes' => FeedType::orderBy('name')->get(['id', 'name'])]);
    }

    private function sampleData(Request $request, bool $new = true): array
    {
        return $request->validate(array_filter([
            'lab_test_type_id' => $new ? ['required', 'exists:lab_test_types,id'] : null,
            'sampled_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'sent_on' => ['nullable', 'date', 'after_or_equal:sampled_on'],
            'lab_name' => ['nullable', 'string', 'max:120'], 'lab_reference' => ['nullable', 'string', 'max:60'], 'land_unit_id' => ['nullable', 'exists:land_units,id'],
            'crop_season_id' => ['nullable', 'exists:crop_seasons,id'], 'water_source_id' => ['nullable', 'exists:water_sources,id'], 'flock_id' => ['nullable', 'exists:flocks,id'],
            'feed_type_id' => ['nullable', 'exists:feed_types,id'], 'description' => ['nullable', 'string', 'max:255'], 'depth' => ['nullable', 'string', 'max:30'],
            'cost' => ['nullable', 'numeric', 'min:0'], 'sampled_by' => ['nullable', 'string', 'max:120'],
        ]));
    }

    public function store(Request $request)
    {
        $s = $this->book->createSample($this->sampleData($request), $request->user());

        return redirect()->route('lab.show', $s)->with('success', $s->number . ' recorded. Enter the results when the lab sends them.');
    }

    public function update(Request $request, LabSample $sample)
    {
        $this->book->updateSample($sample, $this->sampleData($request, false), $request->user());

        return back()->with('success', 'Saved.');
    }

    public function show(LabSample $sample)
    {
        $s = $sample->load('type.parameters', 'results.parameter', 'land', 'season', 'source', 'flock', 'feedType');

        return view('lab.show', ['pagetitle' => $s->number, 's' => $s, 'history' => $this->book->history($s), 'today' => DiaryRecorder::today(),
            'lands' => LandUnit::orderBy('name')->get(['id', 'name']), 'seasons' => CropSeason::orderByDesc('id')->get(['id', 'name']),
            'sources' => WaterSource::orderBy('name')->get(['id', 'name']), 'flocks' => Flock::orderBy('name')->get(), 'feedTypes' => FeedType::orderBy('name')->get(['id', 'name'])]);
    }

    public function results(Request $request, LabSample $sample)
    {
        $d = $request->validate(['values' => ['nullable', 'array'], 'values.*' => ['nullable', 'string', 'max:255'], 'results_on' => ['nullable', 'date', 'before_or_equal:' . DiaryRecorder::today()],
            'interpretation' => ['nullable', 'string', 'max:3000'], 'report' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']]);
        $s = $this->book->saveResults($sample, $d['values'] ?? [], $d['results_on'] ?? null, $d['interpretation'] ?? null, $request->file('report'));
        $out = $s->results->whereIn('flag', ['low', 'high'])->count();

        return back()->with($out ? 'warning' : 'success', 'Results saved' . ($out ? ': ' . $out . ' outside the usual range.' : '.'));
    }

    public function report(LabSample $sample)
    {
        abort_unless($sample->report_path && Storage::disk('local')->exists($sample->report_path), 404);

        return Storage::disk('local')->download($sample->report_path, $sample->number . '.' . pathinfo($sample->report_path, PATHINFO_EXTENSION));
    }

    public function setup()
    {
        return view('lab.setup', ['pagetitle' => 'Lab test types', 'types' => LabTestType::with('parameters')->orderBy('name')->get()]);
    }

    public function starter()
    {
        $n = $this->book->seedTemplates();

        return back()->with('success', $n ? $n . ' starter test type(s) added.' : 'The starter test types are already there.');
    }

    public function storeType(Request $request)
    {
        LabTestType::create($request->validate(['name' => ['required', 'string', 'max:120'], 'sample_kind' => ['required', Rule::in(array_keys(LabTestType::KINDS))], 'notes' => ['nullable', 'string', 'max:1000']]));

        return back()->with('success', 'Test type added. Add its parameters.');
    }

    public function updateType(Request $request, LabTestType $type)
    {
        $type->update($request->validate(['name' => ['required', 'string', 'max:120'], 'sample_kind' => ['required', Rule::in(array_keys(LabTestType::KINDS))], 'notes' => ['nullable', 'string', 'max:1000']])
            + ['active' => $request->boolean('active', true)]);

        return back()->with('success', 'Saved.');
    }

    private function paramData(Request $request): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'unit' => ['nullable', 'string', 'max:30'], 'min_ok' => ['nullable', 'numeric'], 'max_ok' => ['nullable', 'numeric'],
            'is_text' => ['nullable', 'boolean'], 'sort' => ['nullable', 'integer', 'min:0'], 'notes' => ['nullable', 'string', 'max:255']]);
        $d['is_text'] = $request->boolean('is_text');

        return $d;
    }

    public function storeParameter(Request $request, LabTestType $type)
    {
        $type->parameters()->create($this->paramData($request) + ['sort' => $type->parameters()->count()]);

        return back()->with('success', 'Parameter added.');
    }

    public function updateParameter(Request $request, LabParameter $parameter)
    {
        $parameter->update($this->paramData($request));

        return back()->with('success', 'Saved.');
    }
}
