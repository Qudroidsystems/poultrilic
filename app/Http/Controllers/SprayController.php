<?php

namespace App\Http\Controllers;

use App\Models\CropSeason;
use App\Models\ProduceLot;
use App\Models\SprayApplication;
use App\Models\StoreItem;
use App\Models\User;
use App\Services\DiaryRecorder;
use App\Services\SprayRegister;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The spray register and holds on produce. */
class SprayController extends Controller
{
    public function __construct(private SprayRegister $register)
    {
        $this->middleware('permission:View sprays', ['only' => ['index', 'show']]);
        $this->middleware('permission:Record sprays', ['only' => ['create', 'store']]);
        $this->middleware('permission:Release held produce', ['only' => ['hold', 'release']]);
    }

    public function index(Request $request)
    {
        $today = DiaryRecorder::today();
        $sprays = SprayApplication::with('season', 'item', 'plots')
            ->when($request->filled('season'), fn ($q) => $q->where('crop_season_id', $request->integer('season')))
            ->when($request->filled('item'), fn ($q) => $q->where('store_item_id', $request->integer('item')))
            ->when($request->input('show') === 'active', fn ($q) => $q->whereDate('harvest_allowed_from', '>', $today))
            ->latest('applied_on')->latest('id')->paginate(30)->withQueryString();
        $active = SprayApplication::with('plots', 'item', 'season')->whereDate('harvest_allowed_from', '>', $today)->get();

        return view('sprays.index', [
            'pagetitle' => 'Spray register', 'sprays' => $sprays, 'today' => $today,
            'seasons' => CropSeason::orderByDesc('id')->get(['id', 'name']),
            'items' => StoreItem::whereIn('category', StoreItem::CHEMICALS)->orderBy('name')->get(['id', 'name']),
            'kpi' => [
                'month' => SprayApplication::whereDate('applied_on', '>=', \Carbon\Carbon::parse($today)->startOfMonth()->toDateString())->count(),
                'plots_waiting' => $active->flatMap->plots->unique('id')->count(),
                'next_clear' => $active->min('harvest_allowed_from'),
                'held' => ProduceLot::where('on_hold', true)->where('on_hand', '>', 0)->get(),
                'flagged' => SprayApplication::whereNotNull('flags')->whereDate('applied_on', '>=', \Carbon\Carbon::parse($today)->subDays(30)->toDateString())->count(),
            ],
            'openSeasons' => CropSeason::where('closed', false)->orderByDesc('id')->get(['id', 'name']),
        ]);
    }

    public function create(CropSeason $season)
    {
        $season->load('plots.variety', 'crop');

        return view('sprays.create', [
            'pagetitle' => 'Record a spray · ' . $season->name, 'season' => $season, 'today' => DiaryRecorder::today(),
            'items' => StoreItem::where('active', true)->whereIn('category', StoreItem::CHEMICALS)->withSum('batches', 'remaining')->orderBy('name')->get()
                ->each(fn ($i) => $i->setAttribute('used', SprayApplication::where('crop_season_id', $season->id)->where('store_item_id', $i->id)->count())),
            'staff' => User::orderBy('name')->get(['id', 'name']),
            'status' => $this->register->status($season),
        ]);
    }

    public function store(Request $request, CropSeason $season)
    {
        $data = $request->validate([
            'applied_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'start_time' => 'nullable|date_format:H:i', 'end_time' => 'nullable|date_format:H:i|after_or_equal:start_time',
            'store_item_id' => ['required', Rule::exists('store_items', 'id')],
            'plot_ids' => 'required|array|min:1', 'plot_ids.*' => ['integer', Rule::exists('crop_plots', 'id')->where('crop_season_id', $season->id)],
            'target' => 'required|string|max:255',
            'method' => ['required', Rule::in(array_keys(SprayApplication::METHODS))],
            'product_quantity' => 'required|numeric|gt:0',
            'water_litres' => 'nullable|numeric|min:0',
            'operator_name' => 'required|string|max:120',
            'ppe' => 'nullable|array', 'ppe.*' => [Rule::in(array_keys(SprayApplication::PPE))],
            'wind' => ['required', Rule::in(array_keys(SprayApplication::WIND))],
            'rain_expected' => 'nullable|boolean', 'temperature_c' => 'nullable|numeric|min:0|max:55',
            'notes' => 'nullable|string|max:1000', 'late_reason' => 'nullable|string|max:255',
        ]);
        if ($data['applied_on'] < DiaryRecorder::today() && blank($data['late_reason'] ?? null)) {
            return back()->withInput()->withErrors(['late_reason' => 'This spray is being recorded after the day. Say why.']);
        }
        $spray = $this->register->record($season, $data, $request->user());

        return redirect()->route('sprays.show', $spray)->with('success', "{$spray->number} recorded" . ($spray->phi_days ? '. No harvest from these plots before ' . $spray->harvest_allowed_from->format('D j M') . '.' : '.'));
    }

    public function show(SprayApplication $spray)
    {
        return view('sprays.show', ['pagetitle' => $spray->number, 'spray' => $spray->load('season.crop', 'item', 'plots.variety', 'diaryEntry', 'expense', 'creator'),
            'today' => DiaryRecorder::today(),
            'lots' => ProduceLot::where('crop_season_id', $spray->crop_season_id)->whereIn('crop_plot_id', $spray->plots->pluck('id'))
                ->whereDate('produced_on', '>=', $spray->applied_on)->whereDate('produced_on', '<', $spray->harvest_allowed_from)->get()]);
    }

    /** Put a lot on hold by hand (suspected contamination, complaint, test pending). */
    public function hold(Request $request, ProduceLot $lot)
    {
        $data = $request->validate(['hold_reason' => 'required|string|max:255']);
        $lot->update(['on_hold' => true, 'hold_reason' => $data['hold_reason'] . ' (held by ' . $request->user()->name . ')', 'hold_released_by' => null, 'hold_released_at' => null, 'release_note' => null]);

        return back()->with('success', "Lot {$lot->lot_code} is on hold: it cannot be sold or sent out.");
    }

    public function release(Request $request, ProduceLot $lot)
    {
        $data = $request->validate(['release_note' => 'required|string|max:255']);
        $this->register->release($lot, $data['release_note'], $request->user());

        return back()->with('success', "Lot {$lot->lot_code} released for sale.");
    }
}
