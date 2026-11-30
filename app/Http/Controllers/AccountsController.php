<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use App\Services\AccountsReport;
use App\Services\DiaryRecorder;
use App\Services\Ledger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The farm's books: overview, chart of accounts, journals, ledgers, trial balance, profit and loss, balance sheet, closing months. */
class AccountsController extends Controller
{
    public function __construct(private AccountsReport $report, private Ledger $ledger)
    {
        $this->middleware('permission:View accounts', ['only' => ['index', 'chart', 'ledger', 'journals', 'journal', 'trialBalance', 'profitLoss', 'balanceSheet']]);
        $this->middleware('permission:Post journals', ['only' => ['createJournal', 'storeJournal', 'reverse', 'resync']]);
        $this->middleware('permission:Manage chart of accounts', ['only' => ['storeAccount', 'updateAccount']]);
        $this->middleware('permission:Close accounting periods', ['only' => ['lock']]);
    }

    public function index()
    {
        $today = DiaryRecorder::today();
        if (! \App\Models\Setting::where('key', 'ledger_built_at')->exists()) {
            $this->ledger->syncAll();   // first visit: build the books from every record already kept
            \App\Models\Setting::updateOrCreate(['key' => 'ledger_built_at'], ['value' => now()->toDateTimeString()]);
        }
        $monthStart = Carbon::parse($today)->startOfMonth()->toDateString();
        $yearStart = Carbon::parse($today)->startOfYear()->toDateString();

        return view('accounts.index', [
            'pagetitle' => 'Accounts', 'today' => $today,
            'money' => $this->report->money($today),
            'month' => $this->report->profitAndLoss($monthStart, $today)['totals'],
            'year' => $this->report->profitAndLoss($yearStart, $today)['totals'],
            'checks' => $this->report->checks($today),
            'tb' => $this->report->trialBalance($today),
            'lockedUntil' => Ledger::lockedUntil(),
            'recent' => JournalEntry::with('lines')->latest('entry_date')->latest('id')->limit(10)->get(),
            'bs' => $this->report->balanceSheet($today),
        ]);
    }

    public function chart()
    {
        $bal = $this->report->balances(null, DiaryRecorder::today())->keyBy(fn ($r) => $r['account']->id);

        return view('accounts.chart', ['pagetitle' => 'Chart of accounts', 'accounts' => LedgerAccount::orderBy('code')->get()->groupBy('type'), 'bal' => $bal,
            'methods' => \App\Models\SalePayment::METHODS]);
    }

    public function storeAccount(Request $request)
    {
        $data = $this->accountData($request, null);
        DB::transaction(function () use ($data) {
            $acc = LedgerAccount::create($data);
            $this->moveMethods($acc, (array) $data['methods']);
        });

        return back()->with('success', 'Account added.');
    }

    public function updateAccount(Request $request, LedgerAccount $account)
    {
        $data = $this->accountData($request, $account);
        if ($account->system_key) {
            unset($data['type']);   // automatic postings depend on it
        }
        DB::transaction(function () use ($account, $data) {
            $account->update($data);
            $this->moveMethods($account, (array) ($data['methods'] ?? []));
        });

        return back()->with('success', 'Account updated.');
    }

    public function ledger(Request $request, LedgerAccount $account)
    {
        [$from, $to] = $this->period($request, 'month');

        return view('accounts.ledger', ['pagetitle' => $account->label(), 'account' => $account, 'from' => $from, 'to' => $to,
            'data' => $this->report->accountLedger($account, $from, $to), 'accounts' => LedgerAccount::orderBy('code')->get()]);
    }

    public function journals(Request $request)
    {
        [$from, $to] = $this->period($request, 'month');
        $entries = JournalEntry::with('lines.account')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)
            ->when($request->input('kind') === 'manual', fn ($q) => $q->where(fn ($w) => $w->whereNull('source_key')->orWhere('source_key', 'like', 'manual%')))
            ->when($request->input('kind') === 'adjustments', fn ($q) => $q->where('is_adjustment', true))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('description', 'like', '%' . $request->input('q') . '%')->orWhere('number', 'like', '%' . $request->input('q') . '%')))
            ->orderByDesc('entry_date')->orderByDesc('id')->paginate(40)->withQueryString();

        return view('accounts.journals', ['pagetitle' => 'Journal', 'entries' => $entries, 'from' => $from, 'to' => $to]);
    }

    public function journal(JournalEntry $entry)
    {
        return view('accounts.journal', ['pagetitle' => $entry->number, 'entry' => $entry->load('lines.account', 'lines.customer', 'lines.supplier', 'creator', 'reverses'),
            'reversedBy' => JournalEntry::where('reverses_id', $entry->id)->first(), 'locked' => Ledger::isLocked($entry->entry_date->toDateString())]);
    }

    public function createJournal()
    {
        return view('accounts.journal-form', ['pagetitle' => 'New journal', 'accounts' => LedgerAccount::where('active', true)->orderBy('code')->get(),
            'today' => DiaryRecorder::today(), 'enterprises' => Expense::ENTERPRISES, 'firstOpen' => Ledger::firstOpenDate(),
            'customers' => Customer::orderBy('name')->get(['id', 'name']), 'suppliers' => Supplier::orderBy('name')->get(['id', 'name'])]);
    }

    public function storeJournal(Request $request)
    {
        $data = $request->validate([
            'entry_date' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'description' => 'required|string|max:255',
            'lines' => 'required|array|min:2',
            'lines.*.ledger_account_id' => ['nullable', Rule::exists('ledger_accounts', 'id')],
            'lines.*.debit' => 'nullable|numeric|min:0', 'lines.*.credit' => 'nullable|numeric|min:0',
            'lines.*.memo' => 'nullable|string|max:255',
            'lines.*.enterprise' => ['nullable', Rule::in(array_keys(Expense::ENTERPRISES))],
            'lines.*.customer_id' => ['nullable', Rule::exists('customers', 'id')],
            'lines.*.supplier_id' => ['nullable', Rule::exists('suppliers', 'id')],
        ]);
        if (Ledger::isLocked($data['entry_date'])) {
            throw ValidationException::withMessages(['entry_date' => 'That month is closed. Date the journal on or after ' . Carbon::parse(Ledger::firstOpenDate())->format('j M Y') . '.']);
        }
        $lines = collect($data['lines'])->filter(fn ($l) => ! empty($l['ledger_account_id']) && ((float) ($l['debit'] ?? 0) > 0 || (float) ($l['credit'] ?? 0) > 0))
            ->map(fn ($l) => [(int) $l['ledger_account_id'], (float) ($l['debit'] ?? 0), (float) ($l['credit'] ?? 0), $l['memo'] ?? null, $l['enterprise'] ?? null,
                ($l['customer_id'] ?? null) ?: null, ($l['supplier_id'] ?? null) ?: null])->values()->all();
        foreach ($lines as $l) {
            if ($l[1] > 0 && $l[2] > 0) {
                throw ValidationException::withMessages(['lines' => 'A line is either a debit or a credit, not both.']);
            }
        }
        $dr = round(array_sum(array_column($lines, 1)), 2);
        $cr = round(array_sum(array_column($lines, 2)), 2);
        if (count($lines) < 2 || $dr <= 0 || abs($dr - $cr) >= 0.01) {
            throw ValidationException::withMessages(['lines' => 'Debits (₦' . number_format($dr, 2) . ') and credits (₦' . number_format($cr, 2) . ') must be equal, on at least two lines.']);
        }
        $entry = $this->ledger->write(new JournalEntry(['source_key' => 'manual']), $data['entry_date'], $data['description'], null, $lines, $request->user()->id);

        return redirect()->route('accounts.journal', $entry)->with('success', "Journal {$entry->number} posted.");
    }

    /** Reverse a manual journal with an equal and opposite one (journals are never edited or deleted). */
    public function reverse(Request $request, JournalEntry $entry)
    {
        abort_unless($entry->isManual() && ! $entry->reverses_id, 403, 'Only manual journals can be reversed; automatic ones follow their records.');
        abort_if(JournalEntry::where('reverses_id', $entry->id)->exists(), 422, 'Already reversed.');
        $date = DiaryRecorder::today();
        $rev = $this->ledger->write(new JournalEntry(['source_key' => 'manual-reversal', 'reverses_id' => $entry->id]), $date, 'Reversal of ' . $entry->number . ': ' . $entry->description, null,
            $entry->lines->map(fn ($l) => [$l->ledger_account_id, $l->credit, $l->debit, $l->memo, $l->enterprise, $l->customer_id, $l->supplier_id])->all(), $request->user()->id);

        return redirect()->route('accounts.journal', $rev)->with('success', 'Reversed.');
    }

    public function trialBalance(Request $request)
    {
        $asAt = $request->input('as_at', DiaryRecorder::today());
        $tb = $this->report->trialBalance($asAt);
        if ($request->input('format') === 'csv') {
            return $this->csv('trial-balance-' . $asAt . '.csv', array_merge([['Code', 'Account', 'Type', 'Debit', 'Credit']],
                $tb['rows']->map(fn ($r) => [$r['account']->code, $r['account']->name, $r['account']->type, $r['dr'], $r['cr']])->all(), [['', 'Total', '', $tb['dr'], $tb['cr']]]));
        }

        return view('accounts.trial-balance', ['pagetitle' => 'Trial balance', 'asAt' => $asAt, 'tb' => $tb]);
    }

    public function profitLoss(Request $request)
    {
        [$from, $to] = $this->period($request, 'year');
        $pl = $this->report->profitAndLoss($from, $to);
        if ($request->input('format') === 'csv') {
            $head = array_merge(['Code', 'Account'], array_values($pl['columns']), ['Total']);
            $row = fn ($r) => array_merge([$r['account']->code, $r['account']->name], array_values($r['by']), [$r['total']]);

            return $this->csv('profit-and-loss-' . $from . '-to-' . $to . '.csv', array_merge([$head], [['', 'INCOME']], $pl['income']->map($row)->all(), [['', 'EXPENSES']], $pl['expense']->map($row)->all(),
                [array_merge(['', 'PROFIT'], array_map(fn ($k) => $pl['totals'][$k]['profit'], array_keys($pl['columns'])), [$pl['totals']['all']['profit']])]));
        }

        return view('accounts.profit-loss', ['pagetitle' => 'Profit and loss', 'from' => $from, 'to' => $to, 'pl' => $pl]);
    }

    public function balanceSheet(Request $request)
    {
        $asAt = $request->input('as_at', DiaryRecorder::today());

        return view('accounts.balance-sheet', ['pagetitle' => 'Balance sheet', 'asAt' => $asAt, 'bs' => $this->report->balanceSheet($asAt), 'checks' => $this->report->checks($asAt)]);
    }

    public function lock(Request $request)
    {
        $data = $request->validate(['locked_until' => 'nullable|date', 'action' => 'required|in:close,reopen']);
        if ($data['action'] === 'close') {
            $this->ledger->lock($data['locked_until'] ?? Carbon::parse(DiaryRecorder::today())->subMonthNoOverflow()->endOfMonth()->toDateString());
        } else {
            $this->ledger->unlock($data['locked_until'] ?? null);
        }
        $l = Ledger::lockedUntil();

        return back()->with('success', $l ? 'Books closed up to ' . Carbon::parse($l)->format('j M Y') . '. Changes to records in closed months now post as adjustments.' : 'All months are open.');
    }

    public function resync()
    {
        $n = $this->ledger->syncAll();

        return back()->with('success', $n ? "$n entr" . ($n === 1 ? 'y' : 'ies') . ' brought up to date.' : 'Every record is posted correctly.');
    }

    /** A payment method lands in one account only. */
    private function moveMethods(LedgerAccount $to, array $methods): void
    {
        if (! $methods) {
            return;
        }
        foreach (LedgerAccount::where('id', '!=', $to->id)->where('is_money', true)->get() as $other) {
            $other->update(['methods' => array_values(array_diff((array) $other->methods, $methods))]);
        }
    }

    private function accountData(Request $request, ?LedgerAccount $account): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', Rule::unique('ledger_accounts', 'code')->ignore($account?->id)],
            'name' => 'required|string|max:255',
            'type' => ['required', Rule::in(array_keys(LedgerAccount::TYPES))],
            'description' => 'nullable|string|max:255',
            'methods' => 'nullable|array', 'methods.*' => [Rule::in(array_keys(\App\Models\SalePayment::METHODS))],
        ]);
        $data['is_money'] = $request->boolean('is_money') && $data['type'] === 'asset';
        $data['methods'] = $data['is_money'] ? array_values($data['methods'] ?? []) : null;
        if ($request->has('active')) {
            $data['active'] = $request->boolean('active');
        }

        return $data;
    }

    private function period(Request $request, string $default): array
    {
        $today = DiaryRecorder::today();
        $to = $request->input('to', $today);
        $from = $request->input('from', $default === 'year' ? Carbon::parse($to)->startOfYear()->toDateString() : Carbon::parse($to)->startOfMonth()->toDateString());
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);

        return [$from, $to];
    }

    private function csv(string $name, array $rows)
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
