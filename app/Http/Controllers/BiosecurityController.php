<?php

namespace App\Http\Controllers;

use App\Models\BiosecurityRecord;
use App\Models\BiosecurityStation;
use App\Models\BiosecurityVisit;
use App\Models\Flock;
use App\Models\LandUnit;
use App\Models\StoreItem;
use App\Services\BiosecurityLog;
use App\Services\DiaryRecorder;
use App\Support\Area;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Biosecurity log: status, visitor log, station refreshing, cleaning, pest control, disposal, perimeter checks and incidents. */
class BiosecurityController extends Controller
{
    public function __construct(private BiosecurityLog $log)
    {
        $this->middleware('permission:View biosecurity', ['only' => ['index', 'visitors', 'records']]);
        $this->middleware('permission:Record biosecurity', ['only' => ['storeVisit', 'signOut', 'store', 'quickChange', 'resolve']]);
        $this->middleware('permission:Manage biosecurity', ['only' => ['stations', 'storeStation', 'updateStation', 'destroyRecord']]);
    }

    private function formData(): array
    {
        return [
            'today' => DiaryRecorder::today(), 'allStations' => BiosecurityStation::where('active', true)->orderBy('name')->get(),
            'lands' => LandUnit::orderBy('name')->get(['id', 'name', 'kind', 'area_m2']), 'flocks' => Flock::where('status', 'active')->orderBy('name')->get(),
            'items' => StoreItem::where('is_feed', false)->whereIn('category', ['drugs', 'other', 'maintenance', 'utilities', 'insecticide'])->orderBy('name')->get(['id', 'name', 'unit']),
        ];
    }

    public function index()
    {
        $today = DiaryRecorder::today();

        return view('biosecurity.index', ['pagetitle' => 'Biosecurity', 'status' => $this->log->status(),
            'onSite' => BiosecurityVisit::whereDate('visited_on', $today)->orderBy('time_in')->get(),
            'recent' => BiosecurityRecord::with('station', 'land', 'flock')->latest('done_on')->latest('id')->limit(15)->get(),
            'contactHours' => BiosecurityLog::contactHours()] + $this->formData());
    }

    public function records(Request $request)
    {
        $kind = $request->query('kind');

        return view('biosecurity.records', ['pagetitle' => 'Biosecurity records', 'kind' => $kind,
            'records' => BiosecurityRecord::with('station', 'land', 'flock', 'item')->when($kind && isset(BiosecurityRecord::KINDS[$kind]), fn ($q) => $q->where('kind', $kind))
                ->latest('done_on')->latest('id')->paginate(40)->withQueryString()]);
    }

    public function visitors(Request $request)
    {
        $from = $request->query('from', Carbon::parse(DiaryRecorder::today())->subDays(30)->toDateString());

        return view('biosecurity.visitors', ['pagetitle' => 'Visitor log', 'from' => $from, 'contactHours' => BiosecurityLog::contactHours(),
            'visits' => BiosecurityVisit::with('approver')->whereDate('visited_on', '>=', $from)->latest('visited_on')->latest('time_in')->paginate(50)->withQueryString()] + $this->formData());
    }

    public function storeVisit(Request $request)
    {
        $d = $request->validate([
            'visited_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'time_in' => ['nullable', 'date_format:H:i'], 'time_out' => ['nullable', 'date_format:H:i'],
            'name' => ['required', 'string', 'max:120'], 'organisation' => ['nullable', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'],
            'purpose' => ['required', Rule::in(array_keys(BiosecurityVisit::PURPOSES))], 'vehicle_reg' => ['nullable', 'string', 'max:30'],
            'vehicle_disinfected' => ['nullable', 'boolean'], 'entered_bird_areas' => ['nullable', 'boolean'], 'land_unit_ids' => ['nullable', 'array'], 'land_unit_ids.*' => ['exists:land_units,id'],
            'other_poultry_contact' => ['nullable', 'boolean'], 'last_contact_on' => ['nullable', 'date', 'before_or_equal:visited_on'], 'contact_where' => ['nullable', 'string', 'max:150'],
            'footbath' => ['nullable', 'boolean'], 'ppe' => ['nullable', 'boolean'], 'override_reason' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $v = $this->log->recordVisit($d, $request->user());

        return back()->with('success', $v->name . ' signed in' . ($v->flags ? ' (flagged: ' . collect($v->flags)->map(fn ($f) => strtolower(BiosecurityVisit::FLAGS[$f]))->implode('; ') . ')' : '') . '.');
    }

    public function signOut(Request $request, BiosecurityVisit $visit)
    {
        $visit->update(['time_out' => $request->input('time_out') ?: now()->timezone(config('poultrilic.timezone'))->format('H:i')]);

        return back()->with('success', $visit->name . ' signed out.');
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'kind' => ['required', Rule::in(array_keys(BiosecurityRecord::KINDS))], 'done_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()],
            'biosecurity_station_id' => ['nullable', 'exists:biosecurity_stations,id'], 'land_unit_id' => ['nullable', 'exists:land_units,id'],
            'area_value' => ['nullable', 'numeric', 'min:0'], 'area_unit' => ['nullable', Rule::in(array_keys(Area::UNITS))], 'flock_id' => ['nullable', 'exists:flocks,id'],
            'cleaning_type' => ['nullable', Rule::in(array_keys(BiosecurityRecord::CLEANING_TYPES))], 'store_item_id' => ['nullable', 'exists:store_items,id'],
            'product' => ['nullable', 'string', 'max:120'], 'quantity' => ['nullable', 'numeric', 'min:0'], 'unit' => ['nullable', 'string', 'max:20'],
            'count' => ['nullable', 'integer', 'min:0'], 'method' => ['nullable', 'string', 'max:30'], 'outcome' => ['nullable', Rule::in(['ok', 'problem'])],
            'details' => ['nullable', 'string', 'max:1000'], 'action_taken' => ['nullable', 'string', 'max:1000'], 'operator_name' => ['nullable', 'string', 'max:120'],
            'late_reason' => ['nullable', 'string', 'max:255'],
        ]);
        $rec = $this->log->record($d, $request->user());

        return back()->with('success', $rec->kindLabel() . ' recorded' . ($rec->expense_id ? '; product issued from the store' : '') . '.');
    }

    /** One tap: a station refreshed today with its usual product. */
    public function quickChange(Request $request, BiosecurityStation $station)
    {
        $this->log->record(['kind' => 'station_change', 'done_on' => DiaryRecorder::today(), 'biosecurity_station_id' => $station->id,
            'product' => $station->product, 'operator_name' => $request->input('operator_name')], $request->user());

        return back()->with('success', $station->name . ' refreshed today.');
    }

    public function resolve(Request $request, BiosecurityRecord $record)
    {
        $d = $request->validate(['resolved_note' => ['required', 'string', 'max:255']]);
        $this->log->resolve($record, $d['resolved_note'], DiaryRecorder::today());

        return back()->with('success', 'Marked as dealt with.');
    }

    public function destroyRecord(BiosecurityRecord $record)
    {
        if ($record->expense_id) {
            return back()->withErrors(['record' => 'A product was issued from the store with this record; it cannot be deleted. Correct it with a store count.']);
        }
        $record->delete();

        return back()->with('success', 'Record deleted (its diary entry stays; remove it in the diary if it was wrong).');
    }

    public function stations()
    {
        return view('biosecurity.stations', ['pagetitle' => 'Biosecurity stations', 'stations' => BiosecurityStation::with('land', 'lastChange')->orderBy('name')->get(),
            'lands' => LandUnit::orderBy('name')->get(['id', 'name']), 'contactHours' => BiosecurityLog::contactHours()]);
    }

    private function stationData(Request $request): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'kind' => ['required', Rule::in(array_keys(BiosecurityStation::KINDS))],
            'land_unit_id' => ['nullable', 'exists:land_units,id'], 'change_every_days' => ['required', 'integer', 'min:1', 'max:60'],
            'product' => ['nullable', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:500']]);
        $d['active'] = $request->boolean('active', true);

        return $d;
    }

    public function storeStation(Request $request)
    {
        BiosecurityStation::create($this->stationData($request));

        return back()->with('success', 'Station added.');
    }

    public function updateStation(Request $request, BiosecurityStation $station)
    {
        $station->update($this->stationData($request));

        return back()->with('success', 'Station saved.');
    }
}
