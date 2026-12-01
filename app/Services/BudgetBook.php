<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\CashForecastItem;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Order;
use App\Models\Sale;
use App\Models\SupplierBill;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Budgets (by account, enterprise and month) against actual postings, and the 13-week cash-flow forecast. */
class BudgetBook
{
    /** Actual amounts by account (and enterprise) and month of a year, from the ledger: income as credits, expenses as debits. */
    public function actuals(int $year): Collection
    {
        return JournalLine::query()->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->whereIn('ledger_accounts.type', ['income', 'expense'])
            ->whereYear('journal_entries.entry_date', $year)
            ->get(['journal_lines.ledger_account_id', 'journal_lines.enterprise', 'journal_lines.debit', 'journal_lines.credit', 'journal_entries.entry_date', 'ledger_accounts.type'])
            ->groupBy(fn ($r) => $r->ledger_account_id . '|' . ($r->enterprise ?? ''))
            ->map(function ($g) {
                $m = array_fill(0, 12, 0.0);
                foreach ($g as $r) {
                    $i = (int) Carbon::parse($r->entry_date)->month - 1;
                    $m[$i] += $r->type === 'income' ? $r->credit - $r->debit : $r->debit - $r->credit;
                }

                return array_map(fn ($v) => round($v, 2), $m);
            });
    }

    /** One row per budget line (plus unbudgeted accounts with actuals): budget, actual and difference by month and to date. */
    public function comparison(Budget $b): array
    {
        $act = $this->actuals($b->year);
        $today = Carbon::parse(DiaryRecorder::today());
        $upTo = $b->year < $today->year ? 12 : ($b->year > $today->year ? 0 : $today->month);
        $rows = collect();
        $used = [];
        foreach ($b->lines()->with('account')->get() as $l) {
            $key = $l->ledger_account_id . '|' . ($l->enterprise ?? '');
            $actual = $l->enterprise ? ($act[$key] ?? array_fill(0, 12, 0.0))
                : collect($act)->filter(fn ($v, $k) => str_starts_with($k, $l->ledger_account_id . '|'))->reduce(fn ($c, $v) => array_map(fn ($a, $b) => $a + $b, $c, $v), array_fill(0, 12, 0.0));
            $used[] = $l->enterprise ? $key : $l->ledger_account_id . '|*';
            $rows->push($this->row($l->account, $l->enterprise, array_map('floatval', $l->months), $actual, $upTo, $l));
        }
        foreach ($act as $key => $m) {
            [$acc, $ent] = explode('|', $key);
            if (in_array($key, $used, true) || in_array($acc . '|*', $used, true) || array_sum($m) == 0) {
                continue;
            }
            $rows->push($this->row(LedgerAccount::find($acc), $ent ?: null, array_fill(0, 12, 0.0), $m, $upTo, null));
        }
        $inc = $rows->where('account.type', 'income');
        $exp = $rows->where('account.type', 'expense');

        return ['rows' => $rows->sortBy(fn ($r) => [$r['account']->type === 'income' ? 0 : 1, $r['account']->code])->values(), 'upTo' => $upTo,
            'income' => ['budget' => $inc->sum('budget_ytd'), 'actual' => $inc->sum('actual_ytd'), 'year' => $inc->sum('budget_year')],
            'expense' => ['budget' => $exp->sum('budget_ytd'), 'actual' => $exp->sum('actual_ytd'), 'year' => $exp->sum('budget_year')]];
    }

    private function row($account, ?string $ent, array $budget, array $actual, int $upTo, ?BudgetLine $line): array
    {
        $bYtd = array_sum(array_slice($budget, 0, $upTo));
        $aYtd = array_sum(array_slice($actual, 0, $upTo));
        $income = $account->type === 'income';
        $diff = round($aYtd - $bYtd, 2);

        return ['account' => $account, 'enterprise' => $ent, 'line' => $line, 'budget' => $budget, 'actual' => $actual, 'budget_year' => array_sum($budget),
            'budget_ytd' => round($bYtd, 2), 'actual_ytd' => round($aYtd, 2), 'diff' => $diff, 'pct' => $bYtd ? round($diff / $bYtd * 100, 1) : null,
            'bad' => $bYtd > 0 && ($income ? $diff < -0.1 * $bYtd : $diff > 0.1 * $bYtd)];
    }

    /** New budget lines from last year's actuals (optionally + a percentage). */
    public function fromLastYear(Budget $b, float $uplift = 0): int
    {
        $n = 0;
        DB::transaction(function () use ($b, $uplift, &$n) {
            foreach ($this->actuals($b->year - 1) as $key => $m) {
                [$acc, $ent] = explode('|', $key);
                if (array_sum($m) == 0) {
                    continue;
                }
                BudgetLine::updateOrCreate(['budget_id' => $b->id, 'ledger_account_id' => $acc, 'enterprise' => $ent ?: null],
                    ['months' => array_map(fn ($v) => round($v * (1 + $uplift / 100)), $m)]);
                $n++;
            }
        });

        return $n;
    }

    /** Average weekly cash in and out over the last 8 weeks (money accounts, leaving out transfers between them). */
    public function rhythm(): array
    {
        $to = Carbon::parse(DiaryRecorder::today());
        $from = $to->copy()->subWeeks(8)->addDay();
        $money = LedgerAccount::where('is_money', true)->pluck('id');
        $lines = JournalLine::query()->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereDate('journal_entries.entry_date', '>=', $from->toDateString())->whereDate('journal_entries.entry_date', '<=', $to->toDateString())
            ->get(['journal_lines.journal_entry_id', 'journal_lines.ledger_account_id', 'journal_lines.debit', 'journal_lines.credit']);
        $in = 0.0;
        $out = 0.0;
        foreach ($lines->groupBy('journal_entry_id') as $g) {
            $moneyLines = $g->whereIn('ledger_account_id', $money);
            if ($moneyLines->count() === $g->count()) {
                continue;    // a transfer between cash and bank
            }
            $in += (float) $moneyLines->sum('debit');
            $out += (float) $moneyLines->sum('credit');
        }

        return ['in' => round($in / 8, 2), 'out' => round($out / 8, 2)];
    }

    /** 13 weeks from today: opening cash, usual cash in/out, one-off items, closing; plus what customers owe and what we owe suppliers. */
    public function cashForecast(int $weeks = 13): array
    {
        $today = Carbon::parse(DiaryRecorder::today());
        $opening = round((float) app(AccountsReport::class)->money($today->toDateString())->sum('balance'), 2);
        $r = $this->rhythm();
        $items = CashForecastItem::where('done', false)->whereDate('expected_on', '<=', $today->copy()->addWeeks($weeks)->toDateString())->orderBy('expected_on')->get();
        $rows = [];
        $bal = $opening;
        for ($w = 0; $w < $weeks; $w++) {
            $start = $today->copy()->addWeeks($w);
            $end = $start->copy()->addDays(6);
            $mine = $items->filter(fn ($i) => $w === 0 ? $i->expected_on->lte($end) : $i->expected_on->between($start, $end));
            $in = $r['in'] + (float) $mine->where('direction', 'in')->sum('amount');
            $out = $r['out'] + (float) $mine->where('direction', 'out')->sum('amount');
            $open = $bal;
            $bal = round($bal + $in - $out, 2);
            $rows[] = ['start' => $start, 'end' => $end, 'opening' => $open, 'in' => round($in, 2), 'out' => round($out, 2), 'closing' => $bal, 'items' => $mine->values()];
        }
        $owedToUs = Order::with('customer')->whereNotNull('invoice_number')->where('status', '!=', 'cancelled')->get()->filter(fn ($o) => $o->balance > 0.5)
            ->map(fn ($o) => ['what' => $o->invoice_number . ' · ' . ($o->customer?->name ?? ''), 'due' => $o->payment_due_on, 'amount' => $o->balance])
            ->merge(Sale::with('customer')->get()->filter(fn ($s) => $s->balance > 0.5)->map(fn ($s) => ['what' => $s->invoice_number . ' · ' . ($s->customer?->name ?? ''),
                'due' => $s->sale_date->copy()->addDays((int) ($s->customer?->payment_terms_days ?? 0)), 'amount' => $s->balance]))->sortBy(fn ($x) => $x['due']?->timestamp ?? 0)->values();
        $weOwe = SupplierBill::with('supplier')->where('status', 'posted')->get()->filter(fn ($b) => $b->balance > 0.5)
            ->map(fn ($b) => ['what' => $b->bill_number . ' · ' . $b->supplier->name, 'due' => $b->due_on, 'amount' => $b->balance])->sortBy(fn ($x) => $x['due']?->timestamp ?? 0)->values();
        $low = collect($rows)->sortBy('closing')->first();

        return ['opening' => $opening, 'rhythm' => $r, 'rows' => $rows, 'items' => $items, 'owed_to_us' => $owedToUs, 'we_owe' => $weOwe, 'lowest' => $low,
            'short' => collect($rows)->first(fn ($x) => $x['closing'] < 0)];
    }

    public function alerts(): iterable
    {
        $f = $this->cashForecast(8);
        if ($f['short']) {
            yield ['key' => 'cash:short:' . $f['short']['start']->format('Ymd'), 'module' => 'money', 'level' => 'danger', 'title' => 'Cash could run short',
                'message' => 'At the usual rate of spending, cash and bank fall below zero in the week of ' . $f['short']['start']->format('j M') . ' (₦' . number_format($f['short']['closing']) . '). Chase what customers owe or delay spending.',
                'url' => route('budgets.cash'), 'permission' => 'View budgets'];
        }
    }
}
