<?php

namespace App\Http\Controllers;

use App\Models\Crop;
use App\Models\CropPlot;
use App\Models\CropSeason;
use App\Models\CropStage;
use App\Models\CropStageObservation;
use App\Models\LandUnit;
use App\Models\User;
use App\Services\CropCalendar;
use App\Services\CropSeasonBuilder;
use App\Support\Area;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Crop seasons: each shows its week, stage, activities due and expected harvest, plots and stage observations. */
class CropSeasonController extends Controller
{
    public function __construct(private CropCalendar $calendar)
    {
        $this->middleware('permission:View crops', ['only' => ['index', 'show']]);
        $this->middleware('permission:Manage crop seasons', ['only' => ['create', 'store', 'update', 'updatePlots', 'destroy']]);
        $this->middleware('permission:Record crop observations', ['only' => ['storeObservation', 'destroyObservation']]);
    }

    public function index()
    {
        $seasons = CropSeason::with(['crop.stages', 'crop.activities', 'land', 'plots', 'observations'])->latest('id')->get();
        $cards = $seasons->map(fn (CropSeason $s) => ['season' => $s, 'status' => $this->calendar->status($s)]);

        return view('crops.index', [
            'pagetitle' => 'Crops',
            'running' => $cards->where('season.closed', false)->values(),
            'closed' => $cards->where('season.closed', true)->values(),
            'calendar' => $this->calendar,
            'hasProfiles' => Crop::exists(),
        ]);
    }

    public function create(Request $request)
    {
        $crops = Crop::with('varieties')->where('active', true)->orderBy('name')->get();
        $crop = $crops->firstWhere('id', (int) $request->input('crop')) ?? $crops->first();

        return view('crops.create', [
            'pagetitle' => 'New crop season',
            'crops' => $crops, 'crop' => $crop,
            'land' => LandUnit::where('status', 'active')->whereNotIn('kind', ['poultry_house', 'pen', 'pond', 'store'])->orderBy('name')->get(),
            'managers' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, CropSeasonBuilder $builder)
    {
        $data = $request->validate($this->seasonRules() + [
            'crop_id' => ['required', Rule::exists('crops', 'id')],
            'blocks' => 'required|integer|min:1|max:20',
            'randomise' => 'nullable|boolean',
            'plants' => 'array', 'plants.*' => 'nullable|integer|min:0|max:10000000',
        ]);
        $crop = Crop::with('varieties')->findOrFail($data['crop_id']);
        $allocations = collect($data['plants'] ?? [])
            ->filter(fn ($n, $vid) => (int) $n > 0 && $crop->varieties->contains('id', (int) $vid))
            ->map(fn ($n, $vid) => ['variety_id' => (int) $vid, 'plants' => (int) $n])->values()->all();
        if (! $allocations) {
            return back()->withInput()->withErrors(['plants' => 'Enter the number of plants for at least one variety.']);
        }
        if (! $request->filled('sowing_date') && ! $request->filled('transplant_date')) {
            return back()->withInput()->withErrors(['transplant_date' => 'Enter the sowing or transplanting date (planned dates are fine).']);
        }

        $season = CropSeason::create(collect($data)->except(['blocks', 'randomise', 'plants'])->all() + ['created_by' => $request->user()?->id]);
        $builder->build($season, $allocations, (int) $data['blocks'], $request->boolean('randomise', true));

        return redirect()->route('crops.seasons.show', $season)->with('success', "{$season->name} created with " . $season->plots()->count() . ' plots.');
    }

    public function show(CropSeason $season)
    {
        $season->load(['crop.stages', 'crop.activities', 'crop.varieties', 'land', 'plots.variety', 'observations.stage', 'observations.plot', 'observations.user', 'manager']);
        $status = $this->calendar->status($season);
        $plan = [];
        $ref = $status['reference'];
        $weeks = range($season->sowing_date || $ref ? 0 : 1, $status['cycle_weeks']);
        foreach ($weeks as $w) {
            $plan[$w] = ['activities' => $this->calendar->activitiesFor($season->crop->activities, $w),
                'stage' => $season->crop->stages->first(fn ($s) => $w >= $s->start_week && $w <= $s->end_week),
                'starts' => $ref && $w > 0 ? $this->calendar->weekStart($ref, $w) : null];
        }

        return view('crops.show', [
            'pagetitle' => $season->name,
            'season' => $season, 'status' => $status, 'plan' => $plan,
            'headline' => $this->calendar->headline($status),
            'land' => LandUnit::where('status', 'active')->orderBy('name')->get(),
            'managers' => User::orderBy('name')->get(['id', 'name']),
            'area' => Area::summary($season->areaM2()),
            'weekPlan' => app(\App\Services\DiaryPlanner::class)->forSeason($season, \Carbon\Carbon::parse(\App\Services\DiaryRecorder::today())),
            'harvest' => app(\App\Services\HarvestStats::class)->forSeason($season),
            'picks' => $season->harvests()->reorder()->with('plot')->latest('harvest_date')->latest('id')->limit(30)->get()->groupBy('diary_entry_id'),
            'sprayStatus' => app(\App\Services\SprayRegister::class)->status($season),
            'sprays' => \App\Models\SprayApplication::with('item', 'plots')->where('crop_season_id', $season->id)->latest('applied_on')->latest('id')->limit(8)->get(),
            'diary' => \App\Models\DiaryEntry::with('workers')->where('crop_season_id', $season->id)->latest('entry_date')->latest('id')->limit(15)->get(),
        ]);
    }

    public function update(Request $request, CropSeason $season)
    {
        $data = $request->validate($this->seasonRules() + ['actual_first_harvest' => 'nullable|date', 'final_harvest' => 'nullable|date', 'closed' => 'nullable|boolean']);
        $data['closed'] = $request->boolean('closed');
        $season->update($data);

        return back()->with('success', 'Season saved.');
    }

    public function updatePlots(Request $request, CropSeason $season)
    {
        $request->validate(['plots' => 'array', 'plots.*.planted_stands' => 'nullable|integer|min:0', 'plots.*.established_stands' => 'nullable|integer|min:0',
            'plots.*.area_value' => 'nullable|numeric|min:0', 'plots.*.area_unit' => ['nullable', Rule::in(array_keys(Area::UNITS))], 'plots.*.label' => 'nullable|string|max:40']);
        foreach ((array) $request->input('plots', []) as $id => $row) {
            $plot = CropPlot::where('crop_season_id', $season->id)->find($id);
            if (! $plot) {
                continue;
            }
            $plot->update(array_filter([
                'label' => $row['label'] ?? null,
                'planted_stands' => $row['planted_stands'] ?? null,
                'area_value' => $row['area_value'] ?? null,
                'area_unit' => $row['area_unit'] ?? null,
            ], fn ($v) => $v !== null && $v !== '') + ['established_stands' => ($row['established_stands'] ?? '') === '' ? null : (int) $row['established_stands']]);
        }

        return back()->with('success', 'Plots saved.');
    }

    public function storeObservation(Request $request, CropSeason $season)
    {
        $data = $request->validate([
            'crop_stage_id' => ['required', Rule::exists('crop_stages', 'id')->where('crop_id', $season->crop_id)],
            'crop_plot_id' => ['nullable', Rule::exists('crop_plots', 'id')->where('crop_season_id', $season->id)],
            'observed_on' => 'required|date|before_or_equal:' . \App\Services\DiaryRecorder::today(),
            'notes' => 'nullable|string|max:1000',
            'photo' => 'nullable|image|max:8192',
        ]);
        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('crop-observations', 'public');
        }
        unset($data['photo']);
        $obs = $season->observations()->create($data + ['user_id' => $request->user()?->id]);
        $stage = CropStage::find($obs->crop_stage_id);

        return back()->with('success', "{$stage->name} recorded for " . ($obs->plot?->label ?? 'the whole season') . ' on ' . $obs->observed_on->format('j M Y') . '.');
    }

    public function destroyObservation(CropSeason $season, CropStageObservation $observation)
    {
        abort_unless($observation->crop_season_id === $season->id, 404);
        $observation->delete();

        return back()->with('success', 'Observation removed.');
    }

    public function destroy(CropSeason $season)
    {
        $season->delete();

        return redirect()->route('crops.index')->with('success', "{$season->name} and its plots were deleted.");
    }

    private function seasonRules(): array
    {
        return [
            'name' => 'required|string|max:120',
            'type' => ['required', Rule::in(['trial', 'production'])],
            'land_unit_id' => ['nullable', Rule::exists('land_units', 'id')],
            'sowing_date' => 'nullable|date',
            'transplant_date' => 'nullable|date|after_or_equal:sowing_date',
            'crate_kg' => 'nullable|numeric|min:0.1|max:1000',
            'cost_allocation' => ['required', Rule::in(['plants', 'area', 'use', 'manual'])],
            'row_spacing_m' => 'nullable|numeric|min:0.05|max:50',
            'plant_spacing_m' => 'nullable|numeric|min:0.01|max:50',
            'manager_id' => ['nullable', Rule::exists('users', 'id')],
            'notes' => 'nullable|string|max:3000',
        ];
    }
}
