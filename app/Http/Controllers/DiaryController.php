<?php

namespace App\Http\Controllers;

use App\Models\CropActivityTemplate;
use App\Models\CropSeason;
use App\Models\DiaryChange;
use App\Models\DiaryDay;
use App\Models\DiaryEntry;
use App\Models\Flock;
use App\Models\LandUnit;
use App\Models\LivestockUnit;
use App\Models\User;
use App\Services\DiaryPlanner;
use App\Services\DiaryRecorder;
use App\Support\Area;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The daily farm diary: planned work, entries for the day, supervisor approval and lock, and the change trail. */
class DiaryController extends Controller
{
    public function __construct(private DiaryRecorder $recorder, private DiaryPlanner $planner)
    {
        $this->middleware('permission:View diary', ['only' => ['index']]);
        $this->middleware('permission:Create diary entry', ['only' => ['create', 'store']]);
        $this->middleware('permission:Update diary entry', ['only' => ['edit', 'update']]);
        $this->middleware('permission:Delete diary entry', ['only' => ['destroy']]);
        $this->middleware('permission:Approve diary', ['only' => ['approve', 'reopen']]);
    }

    private function day(Request $request): Carbon
    {
        $today = DiaryRecorder::today();
        $d = $request->input('date', $today);
        try {
            $d = Carbon::parse($d)->toDateString();
        } catch (\Throwable $e) {
            $d = $today;
        }

        return Carbon::parse(min($d, $today));
    }

    public function index(Request $request)
    {
        $day = $this->day($request);
        $entries = DiaryEntry::with(['season', 'workers', 'inputs', 'photos', 'voiceNotes', 'recorder', 'flock', 'livestockUnit', 'land', 'template'])
            ->whereDate('entry_date', $day->toDateString())->orderByRaw('start_time is null')->orderBy('start_time')->orderBy('id')->get();
        $approval = DiaryDay::with('approver')->whereDate('day', $day->toDateString())->first();

        // Last 14 days: entries per day and whether each day is approved
        $from = $day->copy()->subDays(13)->toDateString();
        $counts = DiaryEntry::whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $day->toDateString())->selectRaw('entry_date, count(*) as n')->groupBy('entry_date')
            ->pluck('n', 'entry_date')->mapWithKeys(fn ($n, $d) => [Carbon::parse($d)->toDateString() => $n]);
        $approved = DiaryDay::whereDate('day', '>=', $from)->whereDate('day', '<=', $day->toDateString())->whereNotNull('approved_at')->pluck('day')->map(fn ($d) => Carbon::parse($d)->toDateString())->all();
        $recent = collect(range(13, 0))->map(function ($i) use ($day, $counts, $approved) {
            $d = $day->copy()->subDays($i)->toDateString();

            return ['date' => $d, 'entries' => (int) ($counts[$d] ?? 0), 'approved' => in_array($d, $approved, true)];
        });

        return view('diary.index', [
            'pagetitle' => 'Daily farm diary',
            'day' => $day, 'isToday' => $day->toDateString() === DiaryRecorder::today(),
            'entries' => $entries, 'approval' => $approval, 'locked' => (bool) $approval?->approved_at,
            'plan' => $this->planner->forDay($day),
            'recent' => $recent,
            'changes' => DiaryChange::with('user')->whereDate('entry_date', $day->toDateString())->latest('id')->get(),
            'hours' => $entries->sum(fn ($e) => $e->totalHours()),
        ]);
    }

    public function create(Request $request)
    {
        $season = $request->filled('season') ? CropSeason::with('plots', 'crop')->find($request->integer('season')) : null;
        $template = $season && $request->filled('template') ? CropActivityTemplate::where('crop_id', $season->crop_id)->find($request->integer('template')) : null;
        $entry = new DiaryEntry([
            'entry_date' => $this->day($request)->toDateString(),
            'crop_season_id' => $season?->id, 'crop_activity_template_id' => $template?->id,
            'activity_type' => $template ? (array_key_exists($template->activity_type, DiaryEntry::TYPES) ? $template->activity_type : 'other') : $request->input('type', 'other'),
            'title' => $template?->name ?? '',
            'flock_id' => $request->integer('flock') ?: null,
        ]);

        return view('diary.form', $this->formData($entry) + ['pagetitle' => 'Record work']);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        if (DiaryDay::isLocked($data['entry_date']) && ! $request->user()->can('Approve diary')) {
            return back()->withInput()->withErrors(['entry_date' => 'That day has been approved and locked. Ask the farm manager to add the entry.']);
        }
        $entry = $this->recorder->save($data, null, $request->user(), null, $request->file('photos', []));

        return redirect()->route('diary.index', ['date' => $entry->entry_date->toDateString()])
            ->with('success', "Recorded: {$entry->title}." . ($entry->review_flags ? ' Marked for the supervisor to check.' : ''));
    }

    public function edit(DiaryEntry $entry)
    {
        $entry->load('workers', 'inputs', 'photos');

        return view('diary.form', ['pagetitle' => 'Edit diary entry',
            'locked' => DiaryDay::isLocked($entry->entry_date), 'history' => DiaryChange::with('user')->where('diary_entry_id', $entry->id)->latest('id')->get()] + $this->formData($entry));
    }

    public function update(Request $request, DiaryEntry $entry)
    {
        $data = $this->validated($request);
        $locked = DiaryDay::isLocked($entry->entry_date) || DiaryDay::isLocked($data['entry_date']);
        if ($locked) {
            abort_unless($request->user()->can('Approve diary'), 403, 'This day is approved and locked.');
            $request->validate(['change_reason' => 'required|string|max:255'], ['change_reason.required' => 'This day is locked: give a reason for the change.']);
        }
        $this->recorder->save($data, $entry, $request->user(), $request->input('change_reason'), $request->file('photos', []));

        return redirect()->route('diary.index', ['date' => $entry->fresh()->entry_date->toDateString()])->with('success', 'Entry updated. The change is kept in the audit trail.');
    }

    public function destroy(Request $request, DiaryEntry $entry)
    {
        $date = $entry->entry_date->toDateString();
        if (DiaryDay::isLocked($date)) {
            abort_unless($request->user()->can('Approve diary'), 403, 'This day is approved and locked.');
            $request->validate(['change_reason' => 'required|string|max:255']);
        }
        $this->recorder->delete($entry, $request->user(), $request->input('change_reason'));

        return redirect()->route('diary.index', ['date' => $date])->with('success', 'Entry deleted. It stays in the audit trail.');
    }

    public function approve(Request $request)
    {
        $data = $request->validate(['date' => 'required|date|before_or_equal:' . DiaryRecorder::today(), 'notes' => 'nullable|string|max:1000']);
        $date = Carbon::parse($data['date'])->toDateString();
        $day = DiaryDay::whereDate('day', $date)->first() ?? new DiaryDay(['day' => $date]);
        $day->fill(['approved_by' => $request->user()->id, 'approved_at' => now(), 'notes' => $data['notes'] ?? $day->notes])->save();

        return redirect()->route('diary.index', ['date' => $date])->with('success', Carbon::parse($date)->format('j M Y') . ' approved and locked.');
    }

    public function reopen(Request $request)
    {
        $data = $request->validate(['date' => 'required|date', 'reason' => 'required|string|max:255']);
        $date = Carbon::parse($data['date'])->toDateString();
        $day = DiaryDay::whereDate('day', $date)->first();
        if ($day) {
            $day->update(['approved_at' => null, 'notes' => trim(($day->notes ? $day->notes . "\n" : '') . 'Reopened by ' . $request->user()->name . ': ' . $data['reason'])]);
        }

        return redirect()->route('diary.index', ['date' => $date])->with('success', 'Day reopened for changes.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'entry_date' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'start_time' => 'nullable|date_format:H:i', 'end_time' => 'nullable|date_format:H:i|after_or_equal:start_time',
            'activity_type' => ['required', Rule::in(array_keys(DiaryEntry::TYPES))],
            'title' => 'required|string|max:255',
            'crop_season_id' => ['nullable', Rule::exists('crop_seasons', 'id')],
            'plot_ids' => 'nullable|array', 'plot_ids.*' => ['integer', Rule::exists('crop_plots', 'id')->where('crop_season_id', $request->input('crop_season_id'))],
            'crop_activity_template_id' => ['nullable', Rule::exists('crop_activity_templates', 'id')],
            'land_unit_id' => ['nullable', Rule::exists('land_units', 'id')],
            'flock_id' => ['nullable', Rule::exists('flocks', 'id')],
            'livestock_unit_id' => ['nullable', Rule::exists('livestock_units', 'id')],
            'area_value' => 'nullable|numeric|min:0|max:100000000', 'area_unit' => ['nullable', Rule::in(array_keys(Area::UNITS))],
            'quantity' => 'nullable|numeric|min:0', 'quantity_unit' => 'nullable|string|max:30',
            'water_litres' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:3000',
            'workers' => 'nullable|array', 'workers.*.name' => 'nullable|string|max:120', 'workers.*.hours' => 'nullable|numeric|min:0|max:24',
            'workers.*.units' => 'nullable|numeric|min:0', 'workers.*.user_id' => ['nullable', Rule::exists('users', 'id')],
            'inputs' => 'nullable|array', 'inputs.*.item' => 'nullable|string|max:160', 'inputs.*.quantity' => 'nullable|numeric|min:0',
            'inputs.*.unit' => 'nullable|string|max:30', 'inputs.*.batch' => 'nullable|string|max:60',
            'photos' => 'nullable|array|max:6', 'photos.*' => 'image|max:8192',
            'late_reason' => 'nullable|string|max:255',
        ]);
        if (Carbon::parse($data['entry_date'])->toDateString() < DiaryRecorder::today() && blank($data['late_reason'] ?? null)) {
            $request->validate(['late_reason' => 'required'], ['late_reason.required' => 'This work is being recorded after the day it was done. Say why (for example: no network on the field).']);
        }
        if (! empty($data['crop_activity_template_id']) && ! empty($data['crop_season_id'])) {
            $season = CropSeason::find($data['crop_season_id']);
            if (! CropActivityTemplate::where('crop_id', $season->crop_id)->whereKey($data['crop_activity_template_id'])->exists()) {
                $data['crop_activity_template_id'] = null;
            }
        } elseif (empty($data['crop_season_id'])) {
            $data['crop_activity_template_id'] = null;
        }
        $data['area_unit'] = $data['area_unit'] ?? 'm2';

        return $data;
    }

    private function formData(DiaryEntry $entry): array
    {
        $seasons = CropSeason::with(['plots', 'crop.activities'])->where('closed', false)->orWhere('id', $entry->crop_season_id)->orderBy('name')->get();

        return [
            'entry' => $entry,
            'seasons' => $seasons,
            'flocks' => Flock::where('status', 'active')->orWhere('id', $entry->flock_id)->orderBy('name')->get(['id', 'name']),
            'livestockUnits' => \Illuminate\Support\Facades\Schema::hasTable('livestock_units') ? LivestockUnit::with('type')->where('status', 'active')->orderBy('name')->get() : collect(),
            'land' => LandUnit::where('status', 'active')->orderBy('name')->get(),
            'staff' => User::orderBy('name')->get(['id', 'name']),
            'locked' => false, 'history' => collect(),
        ];
    }
}
