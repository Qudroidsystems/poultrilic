<?php

namespace App\Services;

use App\Models\Equipment;
use App\Models\EquipmentDepreciation;
use App\Models\EquipmentLog;
use App\Models\EquipmentSchedule;
use App\Models\Expense;
use App\Models\StoreItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Equipment and maintenance: monthly straight-line depreciation, service schedules by days or running hours/km,
 * the maintenance log with its costs (maintenance and fuel expenses, parts from the store), breakdowns and repairs.
 */
class EquipmentBook
{
    /** Typical service plans offered when equipment is added. */
    public const STARTER_SCHEDULES = [
        'generator' => [['Oil and oil filter change', null, 250], ['Air filter clean / change', null, 500], ['Fuel filter change', null, 500], ['General check (belts, battery, leaks)', 30, null]],
        'pump' => [['Check pump, pressure and leaks', 30, null], ['Service pump and electrics', 180, null]],
        'vehicle' => [['Oil change', null, 5000], ['Tyres, brakes and lights check', 30, null]],
        'tractor' => [['Oil and filter change', null, 250], ['Grease all points', null, 50]],
        'sprayer' => [['Clean, check nozzles and calibrate', 30, null]],
        'solar' => [['Clean panels, check batteries and connections', 30, null]],
        'cold_room' => [['Clean condenser, check temperature and door seals', 30, null]],
        'feed_mill' => [['Check hammers/screens, grease bearings', 30, null]],
        'incubator' => [['Clean, disinfect and check thermostat', 30, null]],
    ];

    public function __construct(private InputStore $store, private DiaryRecorder $diary)
    {
    }

    public function save(array $d, ?Equipment $eq = null): Equipment
    {
        return DB::transaction(function () use ($d, $eq) {
            $new = ! $eq;
            $eq ??= new Equipment();
            $eq->fill($d)->save();
            if ($new && ! empty($d['add_starter_schedules'])) {
                foreach (self::STARTER_SCHEDULES[$eq->category] ?? [] as [$task, $days, $meter]) {
                    if ($meter && $eq->meter === 'none') {
                        continue;
                    }
                    $eq->schedules()->create(['task' => $task, 'every_days' => $days, 'every_meter' => $meter, 'last_done_on' => $eq->bought_on ?? DiaryRecorder::today(),
                        'last_done_meter' => $meter ? ($eq->meter_reading ?? 0) : null]);
                }
            }

            return $eq;
        });
    }

    /**
     * Post straight-line depreciation for every month that has ended, up to $upTo (default: the end of last month).
     * Stops at the residual value and at the month the equipment left the farm. Returns the number of months posted.
     */
    public function depreciate(?string $upTo = null): int
    {
        $end = Carbon::parse($upTo ?? Carbon::parse(DiaryRecorder::today())->subMonthNoOverflow()->endOfMonth())->endOfMonth();
        $n = 0;
        foreach (Equipment::where('capitalised', true)->whereNotNull('useful_life_years')->get() as $eq) {
            if (! $eq->depreciable() || ! $eq->startMonth()) {
                continue;
            }
            $stop = $eq->disposed_on ? $eq->disposed_on->copy()->endOfMonth() : $end;
            $limit = round($eq->cost - $eq->salvage_value, 2);
            $done = $eq->depreciations()->pluck('amount', 'month_end')->mapWithKeys(fn ($a, $m) => [substr($m, 0, 10) => $a]);
            $total = (float) $done->sum();
            for ($m = $eq->startMonth()->copy()->endOfMonth(); $m->lte($end) && $m->lte($stop) && $total < $limit; $m = $m->copy()->addDay()->endOfMonth()) {
                if ($done->has($m->toDateString())) {
                    continue;
                }
                $amt = min($eq->monthlyDepreciation(), round($limit - $total, 2));
                EquipmentDepreciation::create(['equipment_id' => $eq->id, 'month_end' => $m->toDateString(), 'amount' => $amt]);
                $total += $amt;
                $n++;
            }
        }

        return $n;
    }

    /** Record a log entry; costs become expenses, parts are issued from the store, schedules and status follow. */
    public function log(Equipment $eq, array $d, User $user): EquipmentLog
    {
        $kind = $d['kind'];
        $meter = isset($d['meter_reading']) && $d['meter_reading'] !== '' ? (float) $d['meter_reading'] : null;
        if ($meter !== null && $eq->meter_reading !== null && $meter < $eq->meter_reading && empty($d['meter_reset'])) {
            throw ValidationException::withMessages(['meter_reading' => 'The reading is below the last one (' . number_format($eq->meter_reading, 1) . '). Tick "meter replaced" if so.']);
        }
        if ($kind === 'fuel' && empty($d['fuel_litres'])) {
            throw ValidationException::withMessages(['fuel_litres' => 'Enter the litres of fuel added.']);
        }
        if ($kind === 'meter' && $meter === null && empty($d['run_hours'])) {
            throw ValidationException::withMessages(['meter_reading' => 'Enter the meter reading or the hours it ran.']);
        }
        if (in_array($kind, ['breakdown', 'repair'], true) && blank($d['description'] ?? null)) {
            throw ValidationException::withMessages(['description' => $kind === 'breakdown' ? 'Describe the fault.' : 'Describe the repair.']);
        }
        $fromStock = $kind === 'fuel' && ! empty($d['from_fuel_stock']);
        if ($fromStock) {
            $type = $eq->fuel_type ?: 'diesel';
            $left = app(EnergyBook::class)->fuelStock()[$type]['on_hand'] ?? 0;
            if ((float) $d['fuel_litres'] - $left > 0.001) {
                throw ValidationException::withMessages(['fuel_litres' => 'Only ' . rtrim(rtrim(number_format($left, 2), '0'), '.') . ' L of ' . $type . ' is in the fuel store records. Record the fuel bought first.']);
            }
            $d['cost'] = null;    // charged when the drum was bought
        }
        $schedule = ! empty($d['equipment_schedule_id']) ? $eq->schedules()->find($d['equipment_schedule_id']) : null;
        $date = $d['logged_on'];

        return DB::transaction(function () use ($eq, $d, $kind, $meter, $schedule, $date, $user, $fromStock) {
            // Running hours without a meter: add to the reading
            if ($meter === null && ! empty($d['run_hours']) && $eq->meter !== 'none') {
                $meter = round((float) ($eq->meter_reading ?? 0) + (float) $d['run_hours'], 1);
            }
            $log = EquipmentLog::create([
                'equipment_id' => $eq->id, 'logged_on' => $date, 'kind' => $kind, 'equipment_schedule_id' => $schedule?->id, 'meter_reading' => $meter,
                'run_hours' => $d['run_hours'] ?? null, 'fuel_litres' => $d['fuel_litres'] ?? null, 'from_fuel_stock' => $fromStock, 'description' => $d['description'] ?? null, 'parts' => $d['parts'] ?? null,
                'cost' => $d['cost'] ?? null, 'done_by' => $d['done_by'] ?? null, 'downtime_hours' => $d['downtime_hours'] ?? null,
                'fixed' => in_array($kind, ['repair', 'service'], true) && ! empty($d['fixed']), 'fixed_on' => in_array($kind, ['repair', 'service'], true) && ! empty($d['fixed']) ? $date : null,
                'recorded_by' => $user->id,
            ]);

            if ((float) ($d['cost'] ?? 0) > 0) {
                $exp = Expense::create(['enterprise' => $eq->enterprise, 'expense_date' => $date, 'category' => $kind === 'fuel' ? 'fuel' : 'maintenance',
                    'description' => ($kind === 'fuel' ? 'Fuel ' . rtrim(rtrim(number_format((float) $d['fuel_litres'], 2), '0'), '.') . ' L' : $log->kindLabel()) . ' – ' . $eq->label()
                        . ($log->description ? ': ' . str($log->description)->limit(80) : ''),
                    'vendor' => $d['vendor'] ?? null, 'quantity' => $kind === 'fuel' ? $d['fuel_litres'] : null, 'unit' => $kind === 'fuel' ? 'litres' : null,
                    'unit_cost' => $kind === 'fuel' ? round($d['cost'] / max((float) $d['fuel_litres'], 0.01), 2) : null, 'amount' => $d['cost'], 'created_by' => $user->id]);
                $log->update(['expense_id' => $exp->id]);
            }
            if (! empty($d['store_item_id']) && (float) ($d['store_quantity'] ?? 0) > 0) {
                $item = StoreItem::findOrFail($d['store_item_id']);
                $exp = $this->store->issue($item, (float) $d['store_quantity'], $date, ['enterprise' => $eq->enterprise, 'land_unit_id' => $eq->land_unit_id,
                    'issued_to' => $d['done_by'] ?? null, 'reason' => $log->kindLabel() . ' – ' . $eq->label()], $user);
                $log->update(['store_item_id' => $item->id, 'store_quantity' => $d['store_quantity'], 'store_expense_id' => $exp?->id]);
            }
            if ($meter !== null) {
                $eq->update(['meter_reading' => $meter]);
            }
            if ($schedule && in_array($kind, ['service', 'inspection', 'repair'], true)) {
                $schedule->update(['last_done_on' => $date, 'last_done_meter' => $meter ?? $eq->meter_reading]);
            }
            if ($kind === 'breakdown') {
                $eq->update(['status' => ! empty($d['being_repaired']) ? 'under_repair' : 'broken']);
            }
            if ($log->fixed) {
                EquipmentLog::where('equipment_id', $eq->id)->where('kind', 'breakdown')->where('fixed', false)->update(['fixed' => true, 'fixed_on' => $date]);
                if (in_array($eq->status, ['broken', 'under_repair'], true)) {
                    $eq->update(['status' => 'in_use']);
                }
            }
            if (in_array($kind, ['service', 'repair', 'breakdown'], true)) {
                $entry = $this->diary->save(['entry_date' => $date, 'activity_type' => 'repairs', 'land_unit_id' => $eq->land_unit_id,
                    'title' => $log->kindLabel() . ' – ' . $eq->label() . ($schedule ? ' (' . $schedule->task . ')' : ''),
                    'notes' => trim(($log->description ?? '') . ($log->parts ? ' Parts: ' . $log->parts : '')),
                    'workers' => filled($d['done_by'] ?? null) ? [['name' => $d['done_by'], 'hours' => $d['downtime_hours'] ?? null]] : [],
                    'late_reason' => $d['late_reason'] ?? ($date < DiaryRecorder::today() ? 'Entered in the equipment log' : null)], null, $user);
                $log->update(['diary_entry_id' => $entry->id]);
            }

            return $log;
        });
    }

    /** Schedules with due date / due reading and status (overdue, due soon, ok) for equipment still on the farm. */
    public function due(?Equipment $only = null): Collection
    {
        $today = Carbon::parse(DiaryRecorder::today());

        return EquipmentSchedule::with('equipment')->where('active', true)
            ->when($only, fn ($q) => $q->where('equipment_id', $only->id))
            ->whereHas('equipment', fn ($q) => $q->whereNotIn('status', Equipment::GONE))->get()
            ->map(function (EquipmentSchedule $s) use ($today) {
                $eq = $s->equipment;
                $dueOn = $s->every_days ? ($s->last_done_on ? $s->last_done_on->copy()->addDays($s->every_days) : $today->copy()) : null;
                $dueAt = $s->every_meter && $eq->meter !== 'none' ? (float) ($s->last_done_meter ?? 0) + $s->every_meter : null;
                $overdue = ($dueOn && $dueOn->lt($today)) || ($dueAt !== null && $eq->meter_reading !== null && $eq->meter_reading >= $dueAt);
                $soon = ! $overdue && (($dueOn && $dueOn->lte($today->copy()->addDays(7))) || ($dueAt !== null && $eq->meter_reading !== null && $eq->meter_reading >= $dueAt - $s->every_meter * 0.1));

                return ['schedule' => $s, 'equipment' => $eq, 'due_on' => $dueOn, 'due_at' => $dueAt, 'status' => $overdue ? 'overdue' : ($soon ? 'soon' : 'ok'),
                    'left' => $dueAt !== null && $eq->meter_reading !== null ? round($dueAt - $eq->meter_reading, 1) : null];
            })->sortBy(fn ($r) => [$r['status'] === 'overdue' ? 0 : ($r['status'] === 'soon' ? 1 : 2), $r['due_on']?->timestamp ?? PHP_INT_MAX])->values();
    }

    public function summary(): array
    {
        $today = Carbon::parse(DiaryRecorder::today());
        $all = Equipment::all();
        $here = $all->reject(fn ($e) => $e->isGone());
        $from = $today->copy()->subDays(29)->toDateString();
        $logs = EquipmentLog::whereDate('logged_on', '>=', $from)->get();
        $due = $this->due();

        return [
            'count' => $here->count(), 'broken' => $here->whereIn('status', ['broken', 'under_repair'])->values(),
            'cost' => round($here->where('capitalised', true)->sum('cost'), 2), 'book' => round($here->sum(fn ($e) => $e->bookValue()), 2),
            'overdue' => $due->where('status', 'overdue')->values(), 'soon' => $due->where('status', 'soon')->values(),
            'warranty' => $here->filter(fn ($e) => $e->warranty_until && $e->warranty_until->between($today, $today->copy()->addDays(30)))->values(),
            'maintenance_30' => round((float) $logs->whereIn('kind', ['service', 'repair', 'breakdown', 'inspection'])->sum('cost'), 2),
            'fuel_30' => round((float) $logs->where('kind', 'fuel')->sum('fuel_litres'), 1), 'fuel_cost_30' => round((float) $logs->where('kind', 'fuel')->sum('cost'), 2),
            'downtime_30' => round((float) $logs->sum('downtime_hours'), 1),
        ];
    }

    /** Fuel per running hour (or per km) from the last 90 days of fuel and meter records. */
    public function fuelRate(Equipment $eq): ?float
    {
        if ($eq->meter === 'none') {
            return null;
        }
        $from = Carbon::parse(DiaryRecorder::today())->subDays(90)->toDateString();
        $readings = $eq->logs()->whereDate('logged_on', '>=', $from)->whereNotNull('meter_reading')->reorder('logged_on')->orderBy('id')->pluck('meter_reading');
        $fuel = (float) $eq->logs()->whereDate('logged_on', '>=', $from)->where('kind', 'fuel')->sum('fuel_litres');
        $run = $readings->count() >= 2 ? $readings->last() - $readings->first() : 0;

        return $run > 0 && $fuel > 0 ? round($fuel / $run, 2) : null;
    }
}
