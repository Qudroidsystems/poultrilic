<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\DiaryEntryWorker;
use App\Models\Expense;
use App\Models\LedgerAccount;
use App\Models\PayRun;
use App\Models\PayRunLine;
use App\Models\TaskRate;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerAdvance;
use App\Models\WorkTicket;
use App\Support\Sequence;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Labour and payroll.
 *  - Attendance by roll call or by scanning a worker's QR card (clock in, then clock out).
 *  - Work tickets for task-paid workers, made from the diary (hours or units × the task rate), approved by a supervisor.
 *  - Advances are paid (and charged to labour) when given, then deducted from pay.
 *  - A pay run works out salary (pro rata), daily pay from attendance, approved tickets, deductions and net pay;
 *    paying a line charges the net to labour by enterprise and crop season; remitting PAYE/pension charges the rest.
 *    So labour cost = advances + net pay + remitted deductions = gross pay.
 */
class Payroll
{
    public function rollCall(string $date, array $rows, User $user): int
    {
        $n = 0;
        foreach ($rows as $workerId => $r) {
            if (empty($r['status'])) {
                continue;
            }
            Attendance::updateOrCreate(['worker_id' => $workerId, 'day' => $date],
                ['status' => $r['status'], 'clock_in' => $r['clock_in'] ?? null, 'clock_out' => $r['clock_out'] ?? null, 'method' => 'roll', 'notes' => $r['notes'] ?? null, 'recorded_by' => $user->id]);
            $n++;
        }

        return $n;
    }

    /** A card scan: first scan of the day clocks in, the next clocks out. */
    public function scan(Worker $w, User $user): string
    {
        $today = DiaryRecorder::today();
        $time = now()->timezone(config('poultrilic.timezone'))->format('H:i');
        $a = Attendance::where('worker_id', $w->id)->whereDate('day', $today)->first();
        if (! $a) {
            Attendance::create(['worker_id' => $w->id, 'day' => $today, 'status' => 'present', 'clock_in' => $time, 'method' => 'card', 'recorded_by' => $user->id]);

            return "{$w->name} clocked in at {$time}.";
        }
        if (! $a->clock_out) {
            $a->update(['clock_out' => $time, 'status' => $a->status === 'absent' ? 'present' : $a->status]);

            return "{$w->name} clocked out at {$time}.";
        }

        return "{$w->name} already clocked out today at " . substr($a->clock_out, 0, 5) . '.';
    }

    /** The task rate for a diary activity: same activity and unit first, then any rate for the activity. */
    public function rateFor(string $activity, string $unit): ?TaskRate
    {
        $rates = TaskRate::where('active', true)->where('activity_type', $activity)->get();

        return $rates->firstWhere('unit', $unit) ?? $rates->first();
    }

    /** Work tickets for task-paid workers named on diary entries in the period. Returns [made, skipped reasons]. */
    public function makeTickets(string $from, string $to): array
    {
        $made = 0;
        $skipped = [];
        $rows = DiaryEntryWorker::with('entry')->whereNotNull('worker_id')->whereDoesntHave('ticket')
            ->whereHas('entry', fn ($q) => $q->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to))->get();
        foreach ($rows as $dw) {
            $w = Worker::find($dw->worker_id);
            if (! $w || $w->pay_type !== 'piece') {
                continue;
            }
            $e = $dw->entry;
            $qty = $dw->units ?? $dw->hours;
            if (! $qty) {
                $skipped[] = "{$w->name}, {$e->entry_date->format('j M')} " . strtolower($e->title ?: $e->activity_type) . ': no hours or units on the diary entry';
                continue;
            }
            $rate = $this->rateFor($e->activity_type, $dw->units !== null ? ($e->quantity_unit ?: 'job') : 'hour');
            if (! $rate) {
                $skipped[] = "{$w->name}, {$e->entry_date->format('j M')}: no task rate for " . strtolower(\App\Models\DiaryEntry::TYPES[$e->activity_type] ?? $e->activity_type);
                continue;
            }
            WorkTicket::create(['worker_id' => $w->id, 'diary_entry_worker_id' => $dw->id, 'diary_entry_id' => $e->id, 'worked_on' => $e->entry_date->toDateString(),
                'task_rate_id' => $rate->id, 'description' => $e->title ?: $rate->name, 'quantity' => $qty, 'unit' => $rate->unit, 'rate' => $rate->rate,
                'amount' => round($qty * $rate->rate, 2), 'enterprise' => $this->enterpriseOf($e, $w), 'crop_season_id' => $e->crop_season_id, 'flock_id' => $e->flock_id,
                'area_m2' => $e->area_m2]);
            $made++;
        }

        return [$made, $skipped];
    }

    private function enterpriseOf($entry, Worker $w): string
    {
        return $entry->crop_season_id ? 'crops' : ($entry->flock_id ? 'poultry' : ($entry->livestock_unit_id ? 'livestock' : $w->enterprise));
    }

    public function giveAdvance(Worker $w, array $d, User $user): WorkerAdvance
    {
        return DB::transaction(function () use ($w, $d, $user) {
            $exp = Expense::create(['enterprise' => $w->enterprise, 'expense_date' => $d['given_on'], 'category' => 'labor', 'description' => 'Pay advance – ' . $w->name,
                'amount' => $d['amount'], 'paid_from_account_id' => LedgerAccount::forMethod($d['method'] === 'mobile_money' ? 'other' : $d['method'])->id, 'created_by' => $user->id]);

            return WorkerAdvance::create(['worker_id' => $w->id, 'given_on' => $d['given_on'], 'amount' => $d['amount'], 'method' => $d['method'],
                'reference' => $d['reference'] ?? null, 'notes' => $d['notes'] ?? null, 'expense_id' => $exp->id, 'recorded_by' => $user->id]);
        });
    }

    /** Share of a month the period covers (whole months count as 1 each). */
    public static function proration(Carbon $from, Carbon $to): float
    {
        $days = $from->diffInDays($to) + 1;
        if ($from->isSameMonth($to)) {
            return min(1.0, round($days / $from->daysInMonth, 4));
        }

        return round($days / 30.4375, 4);
    }

    public function buildRun(string $from, string $to, User $user): PayRun
    {
        if ($to < $from) {
            throw ValidationException::withMessages(['period_to' => 'The end is before the start.']);
        }
        if (PayRun::whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)->exists()) {
            throw ValidationException::withMessages(['period_from' => 'Another pay run already covers part of this period.']);
        }

        return DB::transaction(function () use ($from, $to, $user) {
            $run = PayRun::create(['number' => Sequence::next('pay_runs', 'number', 'PAY', (int) substr($to, 0, 4)), 'period_from' => $from, 'period_to' => $to, 'created_by' => $user->id]);
            foreach (Worker::where('pay_type', '!=', 'none')->where(fn ($q) => $q->where('active', true)->orWhereDate('left_on', '>=', $from))->orderBy('name')->get() as $w) {
                $line = new PayRunLine(['pay_run_id' => $run->id, 'worker_id' => $w->id, 'method' => $w->pay_method]);
                $this->compute($line, $w, $run);
                if ($line->gross > 0) {
                    $line->save();
                }
            }

            return $run->fresh('lines');
        });
    }

    /** Work out one person's pay for the run (also after a bonus is changed). */
    public function compute(PayRunLine $line, Worker $w, PayRun $run): void
    {
        $from = $run->period_from->copy();
        $to = $run->period_to->copy();
        // Joined or left during the period: only their days
        $start = $w->started_on && $w->started_on->gt($from) ? $w->started_on->copy() : $from;
        $end = $w->left_on && $w->left_on->lt($to) ? $w->left_on->copy() : $to;
        $share = $end->lt($start) ? 0.0 : self::proration($start, $end);
        $periodShare = self::proration($from, $to);

        $salary = $w->pay_type === 'monthly' ? round((float) $w->monthly_salary * $share, 2) : 0.0;
        $days = (float) Attendance::where('worker_id', $w->id)->whereDate('day', '>=', $from->toDateString())->whereDate('day', '<=', $to->toDateString())->get()
            ->sum(fn ($a) => Attendance::PAID[$a->status] ?? 0);
        $dayPay = $w->pay_type === 'daily' ? round($days * (float) $w->daily_rate, 2) : 0.0;
        $tickets = $w->pay_type === 'piece' ? WorkTicket::where('worker_id', $w->id)->where('status', 'approved')->where(fn ($q) => $q->whereNull('pay_run_id')->orWhere('pay_run_id', $run->id))
            ->whereDate('worked_on', '<=', $to->toDateString())->get() : collect();
        $ticketPay = round((float) $tickets->sum('amount'), 2);
        $bonus = (float) ($line->bonus ?? 0);
        $gross = round($salary + $dayPay + $ticketPay + $bonus, 2);

        $paye = $w->pay_type === 'monthly' ? round((float) $w->paye_monthly * $share, 2) : round((float) $w->paye_monthly * $periodShare, 2);
        $pension = round(($salary + $dayPay) * (float) $w->pension_pct / 100, 2);
        $other = round((float) $w->other_deduction * min($periodShare, 1.0), 2);
        $statutory = min($gross, $paye + $pension + $other);
        $room = round($gross - $statutory, 2);

        // Advances given up to the end of the period, oldest first
        $advances = [];
        $advTotal = 0.0;
        foreach (WorkerAdvance::where('worker_id', $w->id)->whereDate('given_on', '<=', $to->toDateString())->whereColumn('deducted', '<', 'amount')->orderBy('given_on')->get() as $a) {
            $take = round(min($a->amount - $a->deducted, $room - $advTotal), 2);
            if ($take <= 0) {
                break;
            }
            $advances[$a->id] = $take;
            $advTotal += $take;
        }
        $net = round($gross - $statutory - $advTotal, 2);

        // Net pay by enterprise and crop season, in proportion to what was earned where
        $parts = [];
        $add = function (string $ent, ?int $season, ?int $flock, float $amt) use (&$parts) {
            $k = $ent . '|' . $season . '|' . $flock;
            $parts[$k] = ['enterprise' => $ent, 'crop_season_id' => $season, 'flock_id' => $flock, 'amount' => ($parts[$k]['amount'] ?? 0) + $amt];
        };
        if ($salary + $dayPay + $bonus > 0) {
            $add($w->enterprise, null, null, $salary + $dayPay + $bonus);
        }
        foreach ($tickets as $t) {
            $add($t->enterprise, $t->crop_season_id, $t->flock_id, $t->amount);
        }
        $split = [];
        $left = $net;
        $parts = array_values($parts);
        foreach ($parts as $i => $p) {
            $amt = $i === count($parts) - 1 ? round($left, 2) : round($gross > 0 ? $net * $p['amount'] / $gross : 0, 2);
            $left -= $amt;
            $split[] = ['enterprise' => $p['enterprise'], 'crop_season_id' => $p['crop_season_id'], 'flock_id' => $p['flock_id'], 'amount' => $amt];
        }

        $line->fill(['days_worked' => $days, 'salary' => $salary, 'day_pay' => $dayPay, 'ticket_pay' => $ticketPay, 'bonus' => $bonus, 'gross' => $gross,
            'advances' => round($advTotal, 2), 'paye' => $paye, 'pension' => $pension, 'other_deductions' => round($statutory - $paye - $pension, 2), 'net' => $net,
            'split' => $split, 'advance_ids' => $advances]);
    }

    public function updateLine(PayRunLine $line, array $d): void
    {
        if ($line->run->status !== 'draft') {
            throw ValidationException::withMessages(['bonus' => 'This pay run is approved; changes are not possible.']);
        }
        $line->fill(['bonus' => $d['bonus'] ?? 0, 'bonus_note' => $d['bonus_note'] ?? null, 'method' => $d['method'] ?? $line->method]);
        $this->compute($line, $line->worker, $line->run);
        $line->save();
    }

    public function refresh(PayRun $run): void
    {
        if ($run->status !== 'draft') {
            return;
        }
        foreach ($run->lines as $l) {
            $this->compute($l, $l->worker, $run);
            $l->save();
        }
    }

    /** Lock the run: tickets and advance deductions are taken by this run. */
    public function approve(PayRun $run, User $user): void
    {
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['run' => 'Already approved.']);
        }
        DB::transaction(function () use ($run, $user) {
            $this->refresh($run);
            foreach ($run->lines()->get() as $l) {
                if ($l->worker->pay_type === 'piece') {
                    WorkTicket::where('worker_id', $l->worker_id)->where('status', 'approved')->whereNull('pay_run_id')->whereDate('worked_on', '<=', $run->period_to->toDateString())->update(['pay_run_id' => $run->id]);
                }
                foreach ($l->advance_ids ?? [] as $id => $amt) {
                    WorkerAdvance::whereKey($id)->increment('deducted', $amt);
                }
            }
            $run->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]);
        });
    }

    /** Pay one person: their net pay is charged to labour by enterprise/season, from the account for the payment method. */
    public function pay(PayRunLine $line, array $d, User $user): void
    {
        $run = $line->run;
        if ($run->status === 'draft') {
            throw ValidationException::withMessages(['pay' => 'Approve the pay run first.']);
        }
        if ($line->paid) {
            throw ValidationException::withMessages(['pay' => 'Already paid.']);
        }
        if ($d['method'] === 'cash' && empty($d['signed'])) {
            throw ValidationException::withMessages(['signed' => 'Cash pay needs the worker\'s signature or thumbprint on the pay sheet. Tick when it is signed.']);
        }
        if ($d['method'] !== 'cash' && blank($d['reference'] ?? null)) {
            throw ValidationException::withMessages(['reference' => 'Enter the transfer or mobile-money reference.']);
        }
        DB::transaction(function () use ($line, $run, $d, $user) {
            $account = LedgerAccount::forMethod($d['method'] === 'mobile_money' ? 'other' : $d['method'])->id;
            $ids = [];
            foreach ($line->split ?? [] as $p) {
                if ($p['amount'] <= 0) {
                    continue;
                }
                $ids[] = Expense::create(['enterprise' => $p['enterprise'], 'crop_season_id' => $p['crop_season_id'], 'flock_id' => $p['flock_id'], 'expense_date' => $d['paid_on'],
                    'category' => 'labor', 'description' => 'Wages ' . $run->number . ' – ' . $line->worker->name, 'paid_from_account_id' => $account, 'amount' => $p['amount'], 'created_by' => $user->id])->id;
            }
            $line->update(['paid' => true, 'paid_on' => $d['paid_on'], 'method' => $d['method'], 'reference' => $d['reference'] ?? null, 'signed' => ! empty($d['signed']), 'expense_ids' => $ids]);
            if ($run->lines()->where('paid', false)->doesntExist()) {
                $run->update(['status' => 'paid']);
            }
        });
    }

    /** PAYE, pension and other deductions paid over: charged to labour (general). */
    public function remit(PayRun $run, array $d, User $user): void
    {
        $total = round((float) $run->lines()->get()->sum(fn ($l) => $l->paye + $l->pension + $l->other_deductions), 2);
        if ($total <= 0 || $run->deductions_remitted_on) {
            throw ValidationException::withMessages(['remit' => $total <= 0 ? 'No deductions in this pay run.' : 'Already recorded.']);
        }
        $exp = Expense::create(['enterprise' => 'general', 'expense_date' => $d['paid_on'], 'category' => 'labor', 'description' => 'PAYE, pension and other deductions – ' . $run->number,
            'paid_from_account_id' => LedgerAccount::forMethod($d['method'])->id, 'amount' => $total, 'created_by' => $user->id]);
        $run->update(['deductions_remitted_on' => $d['paid_on'], 'remittance_expense_id' => $exp->id]);
    }

    /** Labour cost for a period: by enterprise, by crop season (with per-acre), by activity (tickets), and output per worker. */
    public function costs(string $from, string $to): array
    {
        $exp = Expense::where('category', 'labor')->whereDate('expense_date', '>=', $from)->whereDate('expense_date', '<=', $to)->get();
        $tickets = WorkTicket::with('worker', 'entry', 'season')->where('status', 'approved')->whereDate('worked_on', '>=', $from)->whereDate('worked_on', '<=', $to)->get();
        $seasons = $exp->whereNotNull('crop_season_id')->groupBy('crop_season_id')->map(function ($g, $id) use ($tickets) {
            $s = \App\Models\CropSeason::with('plots')->find($id);
            $m2 = $s?->areaM2() ?: 0;
            $cost = (float) $g->sum('amount');

            return ['season' => $s, 'cost' => $cost, 'acres' => $m2 ? round($m2 / 4046.8564, 2) : null, 'per_acre' => $m2 ? round($cost / ($m2 / 4046.8564)) : null];
        })->values();

        return [
            'total' => (float) $exp->sum('amount'), 'by_enterprise' => $exp->groupBy('enterprise')->map(fn ($g) => (float) $g->sum('amount'))->sortDesc(),
            'seasons' => $seasons,
            'by_activity' => $tickets->groupBy(fn ($t) => $t->entry?->activity_type ?? 'other')->map(fn ($g) => ['amount' => (float) $g->sum('amount'), 'qty' => $g->groupBy('unit')->map->sum('quantity')])->sortByDesc('amount'),
            'by_worker' => $tickets->groupBy('worker_id')->map(fn ($g) => ['worker' => $g->first()->worker, 'amount' => (float) $g->sum('amount'), 'qty' => $g->groupBy('unit')->map->sum('quantity')])->sortByDesc('amount')->values(),
        ];
    }
}
