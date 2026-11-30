<?php

namespace App\Http\Controllers;

use App\Models\CropSeason;
use App\Models\Flock;
use App\Models\LandUnit;
use App\Models\WaterDraw;
use App\Models\WaterSource;
use App\Models\WaterTank;
use App\Models\WaterUse;
use App\Services\DiaryRecorder;
use App\Services\WaterBook;
use App\Support\Area;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Water use register: sources and tanks, water drawn, water used, tank levels, balance and intake. */
class WaterController extends Controller
{
    public function __construct(private WaterBook $book)
    {
        $this->middleware('permission:View water', ['only' => ['index', 'flock', 'sources']]);
        $this->middleware('permission:Record water', ['only' => ['storeDraw', 'destroyDraw', 'storeUse', 'updateUse', 'destroyUse', 'storeLevel']]);
        $this->middleware('permission:Manage water sources', ['only' => ['storeSource', 'updateSource', 'storeTank', 'updateTank']]);
    }

    public function index(Request $request)
    {
        $today = DiaryRecorder::today();
        $t = Carbon::parse($today);
        $daily = $this->book->daily($t->copy()->subDays(13)->toDateString(), $today);
        $monthStart = $t->copy()->startOfMonth()->toDateString();
        $month = WaterUse::whereDate('used_on', '>=', $monthStart)->whereDate('used_on', '<=', $today)->get(['purpose', 'litres'])->groupBy('purpose')
            ->map(fn ($g) => (float) $g->sum('litres'))->sortDesc();

        return view('water.index', [
            'pagetitle' => 'Water use register', 'today' => $today, 'daily' => $daily, 'month' => $month,
            'tanks' => $this->book->daysLeft(), 'flocks' => $this->book->flockSummary(), 'seasons' => $this->book->seasonSummary($t->copy()->subDays(120)->toDateString()),
            'kpi' => [
                'today' => (float) WaterUse::whereDate('used_on', $today)->sum('litres'),
                'drawn_today' => (float) WaterDraw::whereDate('drawn_on', $today)->sum('litres'),
                'cost_month' => (float) WaterDraw::whereDate('drawn_on', '>=', $monthStart)->whereDate('drawn_on', '<=', $today)->sum('cost'),
                'used_month' => (float) $month->sum(),
            ],
            'uses' => WaterUse::with('flock', 'season', 'land', 'source', 'diaryEntry')->latest('used_on')->latest('id')->limit(25)->get(),
            'draws' => WaterDraw::with('source')->latest('drawn_on')->latest('id')->limit(15)->get(),
            'sources' => WaterSource::where('active', true)->orderBy('name')->get(),
            'activeFlocks' => Flock::where('status', 'active')->orderBy('name')->get(),
            'cropSeasons' => CropSeason::where('closed', false)->orderBy('name')->get(),
            'lands' => LandUnit::orderBy('name')->get(['id', 'name', 'kind', 'area_m2']),
        ]);
    }

    public function sources()
    {
        return view('water.sources', ['pagetitle' => 'Water sources and tanks', 'sources' => WaterSource::with('land')->orderBy('name')->get(),
            'tanks' => WaterTank::with('source', 'land', 'latestLevel')->orderBy('name')->get(), 'lands' => LandUnit::orderBy('name')->get(['id', 'name'])]);
    }

    public function flock(Flock $flock)
    {
        return view('water.flock', ['pagetitle' => 'Water · ' . $flock->display_name, 'flock' => $flock, 'intake' => $this->book->flockIntake($flock, 28)]);
    }

    public function storeDraw(Request $request)
    {
        $d = $request->validate([
            'water_source_id' => ['required', 'exists:water_sources,id'], 'drawn_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()],
            'method' => ['required', Rule::in(array_keys(WaterSource::MEASURES))], 'meter_reading' => ['nullable', 'numeric', 'min:0'], 'meter_reset' => ['nullable', 'boolean'],
            'pump_minutes' => ['nullable', 'numeric', 'min:0', 'max:1440'], 'litres' => ['nullable', 'numeric', 'min:0'], 'cost' => ['nullable', 'numeric', 'min:0'],
            'supplier' => ['nullable', 'string', 'max:120'], 'reference' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $draw = $this->book->recordDraw(WaterSource::findOrFail($d['water_source_id']), $d, $request->user());

        return back()->with('success', number_format($draw->litres) . ' litres drawn from ' . $draw->source->name . ($draw->meter_baseline ? ' (starting meter reading saved; litres are counted from the next reading)' : '') . '.');
    }

    public function destroyDraw(WaterDraw $draw)
    {
        $this->book->deleteDraw($draw);

        return back()->with('success', 'Water drawn record deleted.');
    }

    private function useData(Request $request): array
    {
        return $request->validate([
            'used_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'purpose' => ['required', Rule::in(array_keys(WaterUse::PURPOSES))],
            'method' => ['required', Rule::in(['meter', 'pump_minutes', 'containers', 'tank', 'estimate'])],
            'litres' => ['nullable', 'numeric', 'min:0'], 'pump_minutes' => ['nullable', 'numeric', 'min:0', 'max:1440'],
            'containers' => ['nullable', 'numeric', 'min:0'], 'container_litres' => ['nullable', 'numeric', 'min:0'],
            'water_source_id' => ['nullable', 'exists:water_sources,id'], 'flock_id' => ['nullable', 'exists:flocks,id'], 'birds' => ['nullable', 'integer', 'min:1'],
            'crop_season_id' => ['nullable', 'exists:crop_seasons,id'], 'land_unit_id' => ['nullable', 'exists:land_units,id'],
            'area_value' => ['nullable', 'numeric', 'min:0'], 'area_unit' => ['nullable', Rule::in(array_keys(Area::UNITS))], 'notes' => ['nullable', 'string', 'max:500'],
        ]);
    }

    public function storeUse(Request $request)
    {
        $use = $this->book->recordUse($this->useData($request), $request->user());

        return back()->with('success', number_format($use->litres) . ' litres recorded for ' . strtolower($use->purposeLabel()) . '.');
    }

    public function updateUse(Request $request, WaterUse $use)
    {
        abort_if($use->diary_entry_id, 403, 'This came from the diary; change it there.');
        $this->book->recordUse($this->useData($request), $request->user(), $use);

        return back()->with('success', 'Water use updated.');
    }

    public function destroyUse(WaterUse $use)
    {
        if ($use->diary_entry_id) {
            return back()->withErrors(['water' => 'This came from a diary entry; remove the litres in the diary instead.']);
        }
        $use->delete();

        return back()->with('success', 'Water use deleted.');
    }

    public function storeLevel(Request $request, WaterTank $tank)
    {
        $d = $request->validate(['read_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'litres' => ['nullable', 'numeric', 'min:0'],
            'percent' => ['nullable', 'numeric', 'min:0', 'max:100'], 'notes' => ['nullable', 'string', 'max:200']]);
        $litres = $d['litres'] ?? null;
        if (($litres === null || $litres === '') && isset($d['percent'])) {
            $litres = round($tank->capacity_l * $d['percent'] / 100);
        }
        if ($litres === null || $litres === '') {
            return back()->withErrors(['litres' => 'Enter the litres in the tank, or how full it is (%).']);
        }
        $this->book->recordLevel($tank, $d['read_on'], (float) $litres, $d['notes'] ?? null, $request->user());

        return back()->with('success', $tank->name . ': ' . number_format($litres) . ' litres.');
    }

    private function sourceData(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'kind' => ['required', Rule::in(array_keys(WaterSource::KINDS))],
            'measured_by' => ['required', Rule::in(array_keys(WaterSource::MEASURES))], 'meter_unit' => ['nullable', Rule::in(['m3', 'litres'])],
            'pump_flow_lph' => ['nullable', 'numeric', 'min:0'], 'cost_per_1000l' => ['nullable', 'numeric', 'min:0'],
            'land_unit_id' => ['nullable', 'exists:land_units,id'], 'active' => ['nullable', 'boolean'], 'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $d['meter_unit'] ??= 'm3';
        $d['active'] = $request->boolean('active', true);

        return $d;
    }

    public function storeSource(Request $request)
    {
        WaterSource::create($this->sourceData($request));

        return back()->with('success', 'Water source added.');
    }

    public function updateSource(Request $request, WaterSource $source)
    {
        $source->update($this->sourceData($request));

        return back()->with('success', 'Water source saved.');
    }

    private function tankData(Request $request): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'capacity_l' => ['required', 'numeric', 'min:1'],
            'water_source_id' => ['nullable', 'exists:water_sources,id'], 'land_unit_id' => ['nullable', 'exists:land_units,id'], 'active' => ['nullable', 'boolean']]);
        $d['active'] = $request->boolean('active', true);

        return $d;
    }

    public function storeTank(Request $request)
    {
        WaterTank::create($this->tankData($request));

        return back()->with('success', 'Tank added.');
    }

    public function updateTank(Request $request, WaterTank $tank)
    {
        $tank->update($this->tankData($request));

        return back()->with('success', 'Tank saved.');
    }
}
