<?php

namespace App\Http\Controllers;

use App\Models\Flock;
use App\Models\HealthEvent;
use App\Models\StoreItem;
use App\Models\User;
use App\Models\VaccinationProgramme;
use App\Models\VaccinationProgrammeItem;
use App\Services\DiaryRecorder;
use App\Services\FlockHealth;
use App\Support\VaccinationTemplates;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Poultry health: vaccination calendar, treatments, withdrawal periods and programmes. */
class HealthController extends Controller
{
    public function __construct(private FlockHealth $health)
    {
        $this->middleware('permission:View health', ['only' => ['index', 'flock', 'show', 'programmes']]);
        $this->middleware('permission:Record health', ['only' => ['create', 'store']]);
        $this->middleware('permission:Manage health programmes', ['only' => ['storeProgramme', 'updateProgramme', 'storeItem', 'updateItem', 'destroyItem', 'assign']]);
    }

    public function index(Request $request)
    {
        $today = DiaryRecorder::today();
        $events = HealthEvent::with('flock', 'item')
            ->when($request->filled('flock'), fn ($q) => $q->where('flock_id', $request->integer('flock')))
            ->when($request->filled('kind'), fn ($q) => $q->where('kind', $request->input('kind')))
            ->latest('event_date')->latest('id')->paginate(30)->withQueryString();
        $flocks = Flock::where('status', 'active')->with('vaccinationProgramme')->orderBy('name')->get();
        $monthStart = Carbon::parse($today)->startOfMonth()->toDateString();

        return view('health.index', [
            'pagetitle' => 'Poultry health', 'today' => $today, 'events' => $events, 'flocks' => $flocks,
            'allFlocks' => Flock::orderBy('name')->get(['id', 'name']),
            'withheld' => $this->health->withheldFlocks($today),
            'meat' => HealthEvent::with('flock')->whereNotNull('meat_ok_from')->whereDate('event_date', '<=', $today)->whereDate('meat_ok_from', '>', $today)->get()->unique('flock_id'),
            'due' => $this->health->dueAcrossFlocks(),
            'kpi' => [
                'month' => HealthEvent::whereDate('event_date', '>=', $monthStart)->count(),
                'disease' => HealthEvent::where('kind', 'disease')->whereDate('event_date', '>=', Carbon::parse($today)->subDays(30)->toDateString())->count(),
                'cost' => (float) \App\Models\Expense::whereIn('id', HealthEvent::whereDate('event_date', '>=', $monthStart)->whereNotNull('expense_id')->pluck('expense_id'))->sum('amount'),
                'no_programme' => $flocks->whereNull('vaccination_programme_id')->count(),
            ],
        ]);
    }

    public function flock(Flock $flock)
    {
        $today = DiaryRecorder::today();

        return view('health.flock', [
            'pagetitle' => 'Health · ' . $flock->display_name, 'flock' => $flock->load('vaccinationProgramme'), 'today' => $today,
            'calendar' => $this->health->calendar($flock),
            'events' => $flock->healthEvents()->with('item', 'programmeItem')->latest('event_date')->latest('id')->get(),
            'eggs' => $this->health->eggWithdrawal($flock->id, $today),
            'meat' => $this->health->meatWithdrawal($flock->id, $today),
            'programmes' => VaccinationProgramme::where('active', true)->orderBy('name')->get(),
            'hatch' => $flock->hatchDate(),
        ]);
    }

    public function create(Request $request)
    {
        $flock = $request->filled('flock') ? Flock::find($request->integer('flock')) : null;
        $pItem = $request->filled('item') ? VaccinationProgrammeItem::with('item')->find($request->integer('item')) : null;

        return view('health.create', [
            'pagetitle' => 'Record health work', 'today' => DiaryRecorder::today(), 'flock' => $flock, 'pItem' => $pItem, 'due' => $request->input('due'),
            'kind' => $request->input('kind', $pItem ? 'vaccination' : 'treatment'),
            'flocks' => Flock::where('status', 'active')->orWhere('id', $flock?->id)->orderBy('name')->get(),
            'items' => StoreItem::where('active', true)->whereIn('category', ['drugs', 'other'])->withSum('batches', 'remaining')->orderBy('name')->get(),
            'staff' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'flock_id' => ['required', Rule::exists('flocks', 'id')],
            'event_date' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'kind' => ['required', Rule::in(array_keys(HealthEvent::KINDS))],
            'vaccination_programme_item_id' => ['nullable', Rule::exists('vaccination_programme_items', 'id')],
            'due_date' => 'nullable|date',
            'store_item_id' => ['nullable', Rule::exists('store_items', 'id')],
            'product_name' => 'nullable|string|max:255',
            'quantity' => 'nullable|numeric|min:0',
            'route' => ['nullable', Rule::in(array_keys(VaccinationProgrammeItem::ROUTES))],
            'birds' => 'nullable|integer|min:0', 'course_days' => 'nullable|integer|min:1|max:60',
            'reason' => 'nullable|string|max:255', 'signs' => 'nullable|string|max:2000', 'vet_name' => 'nullable|string|max:255',
            'batch_no' => 'nullable|string|max:60', 'egg_withdrawal_days' => 'nullable|integer|min:0|max:120', 'meat_withdrawal_days' => 'nullable|integer|min:0|max:365',
            'deaths' => 'nullable|integer|min:0', 'operator_name' => 'nullable|string|max:120', 'notes' => 'nullable|string|max:2000',
            'late_reason' => 'nullable|string|max:255',
        ]);
        if ($data['event_date'] < DiaryRecorder::today() && blank($data['late_reason'] ?? null)) {
            return back()->withInput()->withErrors(['late_reason' => 'This is being recorded after the day. Say why.']);
        }
        if ($data['kind'] === 'disease' && blank($data['reason'] ?? null) && blank($data['signs'] ?? null)) {
            return back()->withInput()->withErrors(['signs' => 'Describe the signs or the suspected disease.']);
        }
        $event = $this->health->record(Flock::findOrFail($data['flock_id']), $data, $request->user());

        return redirect()->route('health.flock', $event->flock)->with('success', $event->kindLabel() . " recorded ({$event->number})."
            . ($event->eggs_ok_from ? ' Eggs from this flock must not be sold until ' . $event->eggs_ok_from->format('D j M') . '.' : ''));
    }

    public function show(HealthEvent $event)
    {
        return view('health.show', ['pagetitle' => $event->number, 'event' => $event->load('flock', 'item', 'programmeItem', 'expense', 'diaryEntry', 'creator'), 'today' => DiaryRecorder::today()]);
    }

    public function programmes()
    {
        return view('health.programmes', ['pagetitle' => 'Vaccination programmes', 'programmes' => VaccinationProgramme::with('items.item')->withCount('flocks')->orderBy('name')->get(),
            'items' => StoreItem::where('active', true)->where('category', 'drugs')->orderBy('name')->get(['id', 'name']), 'templates' => VaccinationTemplates::PROGRAMMES]);
    }

    public function storeProgramme(Request $request)
    {
        if ($request->filled('template')) {
            $request->validate(['template' => ['required', Rule::in(array_keys(VaccinationTemplates::PROGRAMMES))]]);
            $p = VaccinationTemplates::create($request->input('template'));

            return back()->with('success', "\"{$p->name}\" added. Check every line with your vet and change it to match.");
        }
        VaccinationProgramme::create($request->validate(['name' => 'required|string|max:255', 'flock_type' => 'nullable|in:layer,broiler', 'notes' => 'nullable|string|max:2000']));

        return back()->with('success', 'Programme added.');
    }

    public function updateProgramme(Request $request, VaccinationProgramme $programme)
    {
        $data = $request->validate(['name' => 'required|string|max:255', 'flock_type' => 'nullable|in:layer,broiler', 'notes' => 'nullable|string|max:2000']);
        $data['active'] = $request->boolean('active', true);
        $programme->update($data);

        return back()->with('success', 'Programme updated.');
    }

    public function storeItem(Request $request, VaccinationProgramme $programme)
    {
        $programme->items()->create($this->itemData($request));

        return back()->with('success', 'Vaccination added to the programme.');
    }

    public function updateItem(Request $request, VaccinationProgrammeItem $item)
    {
        $item->update($this->itemData($request));

        return back()->with('success', 'Vaccination updated.');
    }

    public function destroyItem(VaccinationProgrammeItem $item)
    {
        $item->delete();

        return back()->with('success', 'Removed from the programme. Vaccinations already recorded are kept.');
    }

    public function assign(Request $request, Flock $flock)
    {
        $data = $request->validate(['vaccination_programme_id' => ['nullable', Rule::exists('vaccination_programmes', 'id')]]);
        $flock->update(['vaccination_programme_id' => $data['vaccination_programme_id'] ?? null]);

        return back()->with('success', $flock->vaccination_programme_id ? 'Programme set; the calendar below follows the flock\'s age.' : 'Programme removed.');
    }

    private function itemData(Request $request): array
    {
        return $request->validate([
            'age_days' => 'required|integer|min:0|max:1000',
            'vaccine' => 'required|string|max:255',
            'store_item_id' => ['nullable', Rule::exists('store_items', 'id')],
            'route' => ['required', Rule::in(array_keys(VaccinationProgrammeItem::ROUTES))],
            'repeat_every_days' => 'nullable|integer|min:7|max:365',
            'notes' => 'nullable|string|max:255',
        ]);
    }
}
