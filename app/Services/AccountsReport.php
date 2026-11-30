<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Order;
use App\Models\Sale;
use App\Models\StoreBatch;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Trial balance, profit and loss (by enterprise), balance sheet, account ledgers and checks against the farm records. */
class AccountsReport
{
    /**
     * Debit and credit totals per account for entries dated in a range (from may be null = from the start).
     *
     * @return Collection<int, array{account: LedgerAccount, debit: float, credit: float, balance: float}>  balance in the account's normal direction
     */
    public function balances(?string $from, string $to, ?string $enterprise = null): Collection
    {
        $sums = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereDate('journal_entries.entry_date', '<=', $to)
            ->when($from, fn ($q) => $q->whereDate('journal_entries.entry_date', '>=', $from))
            ->when($enterprise, fn ($q) => $q->where('journal_lines.enterprise', $enterprise))
            ->groupBy('journal_lines.ledger_account_id')
            ->selectRaw('journal_lines.ledger_account_id as id, sum(journal_lines.debit) as dr, sum(journal_lines.credit) as cr')
            ->get()->keyBy('id');

        return LedgerAccount::orderBy('code')->get()->map(function ($a) use ($sums) {
            $dr = round((float) ($sums[$a->id]->dr ?? 0), 2);
            $cr = round((float) ($sums[$a->id]->cr ?? 0), 2);

            return ['account' => $a, 'debit' => $dr, 'credit' => $cr, 'balance' => round($a->isDebitNormal() ? $dr - $cr : $cr - $dr, 2)];
        });
    }

    public function trialBalance(string $asAt): array
    {
        $rows = $this->balances(null, $asAt)->filter(fn ($r) => abs($r['debit']) + abs($r['credit']) >= 0.005)->map(function ($r) {
            $net = round($r['debit'] - $r['credit'], 2);

            return $r + ['dr' => max($net, 0), 'cr' => max(-$net, 0)];
        })->values();

        return ['rows' => $rows, 'dr' => round($rows->sum('dr'), 2), 'cr' => round($rows->sum('cr'), 2)];
    }

    /**
     * Income and expenses for a period, split by enterprise.
     *
     * @return array{income: Collection, expense: Collection, columns: array, totals: array}
     */
    public function profitAndLoss(string $from, string $to): array
    {
        $lines = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->whereIn('ledger_accounts.type', ['income', 'expense'])
            ->whereDate('journal_entries.entry_date', '>=', $from)->whereDate('journal_entries.entry_date', '<=', $to)
            ->groupBy('journal_lines.ledger_account_id', 'journal_lines.enterprise')
            ->selectRaw('journal_lines.ledger_account_id as id, journal_lines.enterprise as ent, sum(journal_lines.debit) as dr, sum(journal_lines.credit) as cr')
            ->get();
        $columns = Expense::ENTERPRISES;
        $accounts = LedgerAccount::whereIn('type', ['income', 'expense'])->orderBy('code')->get();
        $build = function (string $type) use ($accounts, $lines, $columns) {
            return $accounts->where('type', $type)->map(function ($a) use ($lines, $columns, $type) {
                $by = [];
                foreach ($columns as $k => $_) {
                    $by[$k] = 0.0;
                }
                foreach ($lines->where('id', $a->id) as $l) {
                    $ent = isset($columns[$l->ent]) ? $l->ent : 'general';
                    $by[$ent] += $type === 'income' ? (float) $l->cr - (float) $l->dr : (float) $l->dr - (float) $l->cr;
                }
                $by = array_map(fn ($v) => round($v, 2), $by);

                return ['account' => $a, 'by' => $by, 'total' => round(array_sum($by), 2)];
            })->filter(fn ($r) => abs($r['total']) >= 0.005 || collect($r['by'])->contains(fn ($v) => abs($v) >= 0.005))->values();
        };
        $income = $build('income');
        $expense = $build('expense');
        $totals = [];
        foreach (array_keys($columns) as $k) {
            $totals[$k] = ['income' => round($income->sum(fn ($r) => $r['by'][$k]), 2), 'expense' => round($expense->sum(fn ($r) => $r['by'][$k]), 2)];
            $totals[$k]['profit'] = round($totals[$k]['income'] - $totals[$k]['expense'], 2);
        }
        $totals['all'] = ['income' => round($income->sum('total'), 2), 'expense' => round($expense->sum('total'), 2)];
        $totals['all']['profit'] = round($totals['all']['income'] - $totals['all']['expense'], 2);

        return ['income' => $income, 'expense' => $expense, 'columns' => $columns, 'totals' => $totals];
    }

    public function balanceSheet(string $asAt): array
    {
        $all = $this->balances(null, $asAt);
        $yearStart = Carbon::parse($asAt)->startOfYear()->toDateString();
        $thisYear = $this->balances($yearStart, $asAt);
        $profit = fn ($rows) => round($rows->filter(fn ($r) => $r['account']->type === 'income')->sum('balance') - $rows->filter(fn ($r) => $r['account']->type === 'expense')->sum('balance'), 2);
        $profitAll = $profit($all);
        $profitYear = $profit($thisYear);
        $pick = fn ($type) => $all->filter(fn ($r) => $r['account']->type === $type && abs($r['balance']) >= 0.005)->values();
        $assets = $pick('asset');
        $liabilities = $pick('liability');
        $equity = $pick('equity');
        $equityTotal = round($equity->sum('balance') + $profitAll, 2);

        return ['assets' => $assets, 'liabilities' => $liabilities, 'equity' => $equity, 'profit_earlier' => round($profitAll - $profitYear, 2), 'profit_year' => $profitYear,
            'total_assets' => round($assets->sum('balance'), 2), 'total_liabilities' => round($liabilities->sum('balance'), 2), 'total_equity' => $equityTotal,
            'balanced' => abs($assets->sum('balance') - $liabilities->sum('balance') - $equityTotal) < 0.01];
    }

    /** One account's lines with a running balance. */
    public function accountLedger(LedgerAccount $a, string $from, string $to): array
    {
        $opening = $this->balances(null, Carbon::parse($from)->subDay()->toDateString())->first(fn ($r) => $r['account']->id === $a->id)['balance'] ?? 0;
        $bal = $opening;
        $rows = JournalLine::with('entry', 'customer', 'supplier')->where('ledger_account_id', $a->id)
            ->whereHas('entry', fn ($q) => $q->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to))
            ->get()->sortBy(fn ($l) => $l->entry->entry_date->format('Ymd') . str_pad((string) $l->journal_entry_id, 10, '0', STR_PAD_LEFT))->values()
            ->map(function ($l) use (&$bal, $a) {
                $bal = round($bal + ($a->isDebitNormal() ? $l->debit - $l->credit : $l->credit - $l->debit), 2);

                return ['line' => $l, 'balance' => $bal];
            });

        return ['opening' => round($opening, 2), 'rows' => $rows, 'closing' => round($bal, 2)];
    }

    /**
     * Control accounts checked against the records they summarise.
     *
     * @return array<int, array{label: string, ledger: float, records: float, ok: bool, note: string}>
     */
    public function checks(string $asAt): array
    {
        $bal = $this->balances(null, $asAt)->keyBy(fn ($r) => $r['account']->system_key);
        $get = fn ($key) => (float) ($bal[$key]['balance'] ?? 0);

        $owedByCustomers = round(Sale::whereDate('sale_date', '<=', $asAt)->sum('total')
            - \App\Models\SalePayment::whereDate('paid_on', '<=', $asAt)->sum('amount')
            + Order::whereNotNull('invoice_number')->where('status', '!=', 'cancelled')->whereDate('invoiced_on', '<=', $asAt)->sum('total')
            - \App\Models\OrderPayment::whereDate('paid_on', '<=', $asAt)->sum('amount'), 2);
        $owedToSuppliers = round(SupplierBill::where('status', 'posted')->whereDate('bill_date', '<=', $asAt)->sum('total')
            - SupplierPayment::whereNotNull('supplier_bill_id')->whereDate('paid_on', '<=', $asAt)->sum('amount'), 2);
        $advances = round(SupplierPayment::whereNull('supplier_bill_id')->whereDate('paid_on', '<=', $asAt)->sum('amount'), 2);
        $store = round((float) StoreBatch::where('remaining', '>', 0)->selectRaw('sum(remaining * unit_cost) as v')->value('v'), 2);
        $today = $asAt >= DiaryRecorder::today();

        $rows = [
            ['label' => 'Customers owe us', 'ledger' => $get('receivables'), 'records' => $owedByCustomers, 'note' => 'unpaid egg and order invoices'],
            ['label' => 'Suppliers we owe', 'ledger' => $get('payables'), 'records' => $owedToSuppliers, 'note' => 'posted bills less payments against them'],
            ['label' => 'Advances paid to suppliers', 'ledger' => $get('supplier_advances'), 'records' => $advances, 'note' => 'payments not yet set against a bill'],
        ];
        if ($today) {
            $rows[] = ['label' => 'Input store', 'ledger' => $get('inventory'), 'records' => $store, 'note' => 'batches in store × their cost'];
        }

        return array_map(fn ($r) => $r + ['ok' => abs($r['ledger'] - $r['records']) < 0.01], $rows);
    }

    /** Money accounts (cash, bank, mobile money) with their balances. */
    public function money(string $asAt): Collection
    {
        return $this->balances(null, $asAt)->filter(fn ($r) => $r['account']->is_money)->values();
    }
}
