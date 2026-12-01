<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\EquipmentLog;
use App\Models\EquipmentSchedule;
use App\Models\LandUnit;
use App\Models\LedgerAccount;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\Expense;
use App\Services\DiaryRecorder;
use App\Services\EquipmentBook;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Equipment register and maintenance log. */
class EquipmentController extends Controller
{
    public function __construct(private EquipmentBook $book)
    {
        $this->middleware('permission:View equipment', ['only' => ['index', 'show']]);
        $this->middleware('permission:Record maintenance', ['only' => ['storeLog', 'storeSchedule', 'updateSchedule']]);
        $this->middleware('permission:Manage equipment', ['only' => ['create', 'store', 'edit', 'update', 'depreciate']]);
    }

    public function index(Request $request)
    {
        $this->book->depreciate();
        $show = $request->query('show', 'here');

        return view('equipment.index', ['pagetitle' => 'Equipment and maintenance', 'summary' => $this->book->summary(), 'due' => $this->book->due()->where('status', '!=', 'ok')->values(),
            'show' => $show, 'today' => DiaryRecorder::today(),
            'equipment' => Equipment::with('land')->when($show === 'here', fn ($q) => $q->whereNotIn('status', Equipment::GONE))
                ->when($show === 'gone', fn ($q) => $q->whereIn('status', Equipment::GONE))->orderBy('category')->orderBy('name')->get(),
            'recent' => EquipmentLog::with('equipment')->latest('logged_on')->latest('id')->limit(15)->get()]);
    }

    private function formData(): array
    {
        return ['lands' => LandUnit::orderBy('name')->get(['id', 'name']), 'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'moneyAccounts' => LedgerAccount::where('is_money', true)->orderBy('code')->get()];
    }

    public function create()
    {
        return view('equipment.form', ['pagetitle' => 'Add equipment', 'eq' => new Equipment(['status' => 'in_use', 'enterprise' => 'general', 'capitalised' => true, 'funding' => 'opening', 'meter' => 'none'])] + $this->formData());
    }

    public function edit(Equipment $equipment)
    {
        return view('equipment.form', ['pagetitle' => 'Edit ' . $equipment->name, 'eq' => $equipment] + $this->formData());
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'code' => ['nullable', 'string', 'max:20'], 'name' => ['required', 'string', 'max:150'], 'category' => ['required', Rule::in(array_keys(Equipment::CATEGORIES))],
            'enterprise' => ['required', Rule::in(array_keys(Expense::ENTERPRISES))], 'make' => ['nullable', 'string', 'max:80'], 'model' => ['nullable', 'string', 'max:80'],
            'serial_no' => ['nullable', 'string', 'max:80'], 'land_unit_id' => ['nullable', 'exists:land_units,id'], 'responsible' => ['nullable', 'string', 'max:120'],
            'bought_on' => ['nullable', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'cost' => ['nullable', 'numeric', 'min:0'], 'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'capitalised' => ['nullable', 'boolean'], 'funding' => ['required', Rule::in(['opening', 'paid', 'payable'])], 'paid_from_account_id' => ['nullable', 'exists:ledger_accounts,id'],
            'useful_life_years' => ['nullable', 'numeric', 'min:0.5', 'max:60'], 'salvage_value' => ['nullable', 'numeric', 'min:0'], 'depreciate_from' => ['nullable', 'date'],
            'meter' => ['required', Rule::in(['none', 'hours', 'km'])], 'meter_reading' => ['nullable', 'numeric', 'min:0'], 'fuel_type' => ['nullable', Rule::in(['petrol', 'diesel', 'gas', 'none'])],
            'fuel_capacity_l' => ['nullable', 'numeric', 'min:0'], 'warranty_until' => ['nullable', 'date'], 'status' => ['required', Rule::in(array_keys(Equipment::STATUSES))],
            'disposed_on' => ['nullable', 'date', 'required_if:status,sold,written_off,stolen'], 'disposal_value' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'], 'add_starter_schedules' => ['nullable', 'boolean'],
        ], ['disposed_on.required_if' => 'Give the date it left the farm.']);
        $d['capitalised'] = $request->boolean('capitalised');
        $d['cost'] ??= 0;
        $d['salvage_value'] ??= 0;
        if ($d['funding'] === 'payable' && empty($d['supplier_id'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['supplier_id' => 'Choose the supplier owed.']);
        }

        return $d;
    }

    public function store(Request $request)
    {
        $eq = $this->book->save($this->validated($request));

        return redirect()->route('equipment.show', $eq)->with('success', $eq->name . ' added.');
    }

    public function update(Request $request, Equipment $equipment)
    {
        $this->book->save($this->validated($request), $equipment);

        return redirect()->route('equipment.show', $equipment)->with('success', 'Saved.');
    }

    public function show(Equipment $equipment)
    {
        $this->book->depreciate();
        $e = $equipment->load('land', 'supplier', 'depreciations');

        return view('equipment.show', ['pagetitle' => $e->name, 'eq' => $e, 'due' => $this->book->due($e), 'today' => DiaryRecorder::today(),
            'logs' => $e->logs()->with('schedule', 'storeItem')->paginate(30), 'fuelRate' => $this->book->fuelRate($e),
            'items' => StoreItem::whereIn('category', ['maintenance', 'equipment', 'other', 'utilities'])->orderBy('name')->get(['id', 'name', 'unit']),
            'costs' => ['maintenance' => (float) $e->logs()->whereIn('kind', ['service', 'repair', 'breakdown', 'inspection'])->sum('cost'), 'fuel' => (float) $e->logs()->where('kind', 'fuel')->sum('cost'),
                'fuel_l' => (float) $e->logs()->where('kind', 'fuel')->sum('fuel_litres'), 'downtime' => (float) $e->logs()->sum('downtime_hours'),
                'open' => $e->logs()->where('kind', 'breakdown')->where('fixed', false)->get()]]);
    }

    public function storeLog(Request $request, Equipment $equipment)
    {
        $d = $request->validate([
            'kind' => ['required', Rule::in(array_keys(EquipmentLog::KINDS))], 'logged_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()],
            'equipment_schedule_id' => ['nullable', 'integer'], 'meter_reading' => ['nullable', 'numeric', 'min:0'], 'meter_reset' => ['nullable', 'boolean'],
            'run_hours' => ['nullable', 'numeric', 'min:0', 'max:24'], 'fuel_litres' => ['nullable', 'numeric', 'min:0'], 'from_fuel_stock' => ['nullable', 'boolean'], 'description' => ['nullable', 'string', 'max:2000'],
            'parts' => ['nullable', 'string', 'max:255'], 'store_item_id' => ['nullable', 'exists:store_items,id'], 'store_quantity' => ['nullable', 'numeric', 'min:0'],
            'cost' => ['nullable', 'numeric', 'min:0'], 'vendor' => ['nullable', 'string', 'max:120'], 'done_by' => ['nullable', 'string', 'max:120'],
            'downtime_hours' => ['nullable', 'numeric', 'min:0'], 'fixed' => ['nullable', 'boolean'], 'being_repaired' => ['nullable', 'boolean'], 'late_reason' => ['nullable', 'string', 'max:255'],
        ]);
        $log = $this->book->log($equipment, $d, $request->user());

        return back()->with('success', $log->kindLabel() . ' recorded' . ($log->expense_id ? ' (cost added to Expenses)' : '') . '.');
    }

    public function storeSchedule(Request $request, Equipment $equipment)
    {
        $equipment->schedules()->create($this->scheduleData($request));

        return back()->with('success', 'Service plan added.');
    }

    public function updateSchedule(Request $request, EquipmentSchedule $schedule)
    {
        $schedule->update($this->scheduleData($request) + ['active' => $request->boolean('active', true)]);

        return back()->with('success', 'Service plan saved.');
    }

    private function scheduleData(Request $request): array
    {
        $d = $request->validate(['task' => ['required', 'string', 'max:150'], 'every_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'every_meter' => ['nullable', 'numeric', 'min:1'], 'last_done_on' => ['nullable', 'date'], 'last_done_meter' => ['nullable', 'numeric', 'min:0'], 'notes' => ['nullable', 'string', 'max:255']]);
        if (empty($d['every_days']) && empty($d['every_meter'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['every_days' => 'Set how often: every so many days, or every so many hours/km.']);
        }

        return $d;
    }
}
