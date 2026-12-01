<?php

namespace App\Services;

use App\Models\DailyEntry;
use App\Models\Equipment;
use App\Models\EquipmentLog;
use App\Models\Expense;
use App\Models\FuelPurchase;
use App\Models\PowerEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Energy and fuel: fuel bought into the farm's drums and drawn into equipment, power cuts, prepaid grid units,
 * and the cost of power per day and per crate of eggs.
 */
class EnergyBook
{
    public function buyFuel(array $d, User $user): FuelPurchase
    {
        return DB::transaction(function () use ($d, $user) {
            $exp = Expense::create(['enterprise' => 'general', 'expense_date' => $d['bought_on'], 'category' => 'fuel',
                'description' => FuelPurchase::TYPES[$d['fuel_type']] . ' ' . rtrim(rtrim(number_format((float) $d['litres'], 2), '0'), '.') . ' L into the fuel store',
                'vendor' => $d['vendor'] ?? null, 'quantity' => $d['litres'], 'unit' => 'litres', 'unit_cost' => round($d['cost'] / max((float) $d['litres'], 0.01), 2),
                'amount' => $d['cost'], 'created_by' => $user->id]);

            return FuelPurchase::create($d + ['expense_id' => $exp->id, 'recorded_by' => $user->id]);
        });
    }

    public function deleteFuel(FuelPurchase $p): void
    {
        DB::transaction(function () use ($p) {
            $exp = $p->expense;
            $p->delete();
            $exp?->delete();
        });
    }

    /** Litres bought, drawn into equipment, on hand, average drawn a day (14 days) and days left, by fuel type. */
    public function fuelStock(): array
    {
        $today = Carbon::parse(DiaryRecorder::today());
        $bought = FuelPurchase::selectRaw('fuel_type, sum(litres) l')->groupBy('fuel_type')->pluck('l', 'fuel_type');
        $draws = EquipmentLog::where('kind', 'fuel')->where('from_fuel_stock', true)->with('equipment:id,fuel_type')->get(['equipment_id', 'fuel_litres', 'logged_on']);
        $out = [];
        foreach (array_keys(FuelPurchase::TYPES) as $t) {
            $mine = $draws->filter(fn ($l) => ($l->equipment->fuel_type ?: 'diesel') === $t);
            $in = (float) ($bought[$t] ?? 0);
            if ($in <= 0 && $mine->isEmpty()) {
                continue;
            }
            $recent = (float) $mine->filter(fn ($l) => $l->logged_on->gte($today->copy()->subDays(13)))->sum('fuel_litres');
            $perDay = $recent / 14;
            $onHand = round($in - (float) $mine->sum('fuel_litres'), 2);
            $out[$t] = ['bought' => $in, 'drawn' => (float) $mine->sum('fuel_litres'), 'on_hand' => $onHand, 'per_day' => round($perDay, 1),
                'days_left' => $perDay > 0 ? round($onHand / $perDay, 1) : null];
        }

        return $out;
    }

    /** Power cut (start/end in farm time), prepaid units bought (an expense), or a meter reading. */
    public function recordPower(array $d, User $user): PowerEvent
    {
        $tz = config('poultrilic.timezone');
        $row = ['kind' => $d['kind'], 'event_on' => $d['event_on'], 'reference' => $d['reference'] ?? null, 'notes' => $d['notes'] ?? null, 'recorded_by' => $user->id];
        if ($d['kind'] === 'outage') {
            if (empty($d['start_time'])) {
                throw ValidationException::withMessages(['start_time' => 'When did the power go off?']);
            }
            $start = Carbon::parse($d['event_on'] . ' ' . $d['start_time'], $tz);
            $end = ! empty($d['end_time']) ? Carbon::parse(($d['end_on'] ?? $d['event_on']) . ' ' . $d['end_time'], $tz) : null;
            if ($end && $end->lte($start)) {
                throw ValidationException::withMessages(['end_time' => 'The power came back before it went off; check the dates.']);
            }
            $row += ['started_at' => $start->utc(), 'ended_at' => $end?->utc(), 'hours' => $end ? round($start->diffInMinutes($end) / 60, 2) : null];
        } elseif ($d['kind'] === 'grid_token') {
            if (empty($d['amount'])) {
                throw ValidationException::withMessages(['amount' => 'Enter what was paid.']);
            }
            $row += ['amount' => $d['amount'], 'kwh' => $d['kwh'] ?? null];
        } else {
            if (! isset($d['kwh']) || $d['kwh'] === '') {
                throw ValidationException::withMessages(['kwh' => 'Enter the reading (kWh).']);
            }
            $row += ['kwh' => $d['kwh']];
        }

        return DB::transaction(function () use ($row, $user) {
            $ev = PowerEvent::create($row);
            if ($ev->kind === 'grid_token') {
                $exp = Expense::create(['enterprise' => 'general', 'expense_date' => $ev->event_on->toDateString(), 'category' => 'fuel',
                    'description' => 'Electricity units' . ($ev->kwh ? ' ' . rtrim(rtrim(number_format($ev->kwh, 2), '0'), '.') . ' kWh' : '') . ($ev->reference ? ' (token ' . $ev->reference . ')' : ''),
                    'amount' => $ev->amount, 'created_by' => $user->id]);
                $ev->update(['expense_id' => $exp->id]);
            }

            return $ev;
        });
    }

    /** "Power back" for an open power cut. */
    public function endOutage(PowerEvent $ev, string $date, string $time): void
    {
        $end = Carbon::parse($date . ' ' . $time, config('poultrilic.timezone'));
        if ($end->lte($ev->started_at)) {
            throw ValidationException::withMessages(['end_time' => 'That is before the power went off.']);
        }
        $ev->update(['ended_at' => $end->utc(), 'hours' => round($ev->started_at->diffInMinutes($end) / 60, 2)]);
    }

    public function deletePower(PowerEvent $ev): void
    {
        DB::transaction(function () use ($ev) {
            $exp = $ev->expense;
            $ev->delete();
            $exp?->delete();
        });
    }

    public function summary(): array
    {
        $today = Carbon::parse(DiaryRecorder::today());
        $from = $today->copy()->subDays(29)->toDateString();
        $outages = PowerEvent::where('kind', 'outage')->whereDate('event_on', '>=', $from)->get();
        $cost = (float) Expense::where('category', 'fuel')->whereDate('expense_date', '>=', $from)->sum('amount');
        $eggs = (int) DailyEntry::whereDate('entry_date', '>=', $from)->sum('eggs_produced');
        $gens = Equipment::where('category', 'generator')->whereNotIn('status', Equipment::GONE)->get()->map(function ($g) use ($from) {
            $r = $g->logs()->whereDate('logged_on', '>=', $from)->whereNotNull('meter_reading')->reorder('logged_on')->orderBy('id')->pluck('meter_reading');
            $before = $g->logs()->whereDate('logged_on', '<', $from)->whereNotNull('meter_reading')->reorder()->orderByDesc('logged_on')->orderByDesc('id')->value('meter_reading');
            $start = $before ?? $r->first();
            $hours = $r->isNotEmpty() && $start !== null ? max(0, $r->last() - $start) : null;
            $fuel = (float) $g->logs()->whereDate('logged_on', '>=', $from)->where('kind', 'fuel')->sum('fuel_litres');

            return ['equipment' => $g, 'hours' => $hours, 'per_day' => $hours !== null ? round($hours / 30, 1) : null, 'fuel' => $fuel,
                'l_per_hour' => $hours ? round($fuel / $hours, 2) : null];
        });
        $months = collect(range(5, 0))->map(function ($i) use ($today) {
            $m = $today->copy()->startOfMonth()->subMonthsNoOverflow($i);
            $rows = Expense::where('category', 'fuel')->whereBetween('expense_date', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()])->get(['description', 'amount']);
            $grid = (float) $rows->filter(fn ($e) => str_starts_with($e->description, 'Electricity units'))->sum('amount');

            return ['month' => $m, 'total' => (float) $rows->sum('amount'), 'grid' => $grid, 'fuel' => (float) $rows->sum('amount') - $grid];
        });

        return [
            'cost_30' => $cost, 'cost_per_day' => round($cost / 30), 'crates_30' => round($eggs / 30, 1), 'cost_per_crate' => $eggs ? round($cost / ($eggs / 30), 2) : null,
            'outages_30' => $outages->count(), 'off_hours_30' => round((float) $outages->sum('hours'), 1), 'off_per_day' => round((float) $outages->sum('hours') / 30, 1),
            'open_outage' => PowerEvent::where('kind', 'outage')->whereNull('ended_at')->latest('started_at')->first(),
            'longest' => $outages->sortByDesc('hours')->first(), 'generators' => $gens, 'months' => $months,
        ];
    }
}
