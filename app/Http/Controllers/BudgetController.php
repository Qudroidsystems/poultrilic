<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\CashForecastItem;
use App\Models\Expense;
use App\Models\LedgerAccount;
use App\Services\BudgetBook;
use App\Services\DiaryRecorder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Budgets against actuals, and the cash-flow forecast. */
class BudgetController extends Controller
{
    public function __construct(private BudgetBook $book)
    {
        $this->middleware('permission:View budgets', ['only' => ['index', 'show', 'cash']]);
        $this->middleware('permission:Manage budgets', ['only' => ['store', 'update', 'storeLine', 'updateLine', 'destroyLine', 'fromLastYear', 'storeItem', 'doneItem', 'destroyItem']]);
    }

    public function index()
    {
        return view('budgets.index', ['pagetitle' => 'Budgets', 'budgets' => Budget::withCount('lines')->orderByDesc('year')->get(), 'year' => Carbon::parse(DiaryRecorder::today())->year]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'year' => ['required', 'integer', 'min:2020', 'max:2100'], 'from_last_year' => ['nullable', 'boolean'], 'uplift' => ['nullable', 'numeric', 'min:-90', 'max:500']]);
        $b = Budget::create(['name' => $d['name'], 'year' => $d['year']]);
        $n = $request->boolean('from_last_year') ? $this->book->fromLastYear($b, (float) ($d['uplift'] ?? 0)) : 0;

        return redirect()->route('budgets.show', $b)->with('success', 'Budget created' . ($n ? " with {$n} lines from last year's actuals" : '') . '.');
    }

    public function show(Budget $budget)
    {
        return view('budgets.show', ['pagetitle' => $budget->name, 'budget' => $budget, 'c' => $this->book->comparison($budget),
            'accounts' => LedgerAccount::whereIn('type', ['income', 'expense'])->orderBy('code')->get()]);
    }

    public function update(Request $request, Budget $budget)
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:2000'], 'status' => ['required', Rule::in(['draft', 'approved'])]]);
        $budget->update($d + ['approved_by' => $d['status'] === 'approved' ? $request->user()->id : null]);

        return back()->with('success', 'Saved.');
    }

    private function lineData(Request $request): array
    {
        $d = $request->validate(['ledger_account_id' => ['required', 'exists:ledger_accounts,id'], 'enterprise' => ['nullable', Rule::in(array_keys(Expense::ENTERPRISES))],
            'months' => ['nullable', 'array', 'size:12'], 'months.*' => ['nullable', 'numeric'], 'annual' => ['nullable', 'numeric'], 'note' => ['nullable', 'string', 'max:255']]);
        $months = array_map(fn ($v) => (float) ($v ?? 0), $d['months'] ?? array_fill(0, 12, 0));
        if (isset($d['annual']) && $d['annual'] !== '' && array_sum($months) == 0) {
            $months = array_fill(0, 12, round($d['annual'] / 12, 2));
        }

        return ['ledger_account_id' => $d['ledger_account_id'], 'enterprise' => $d['enterprise'] ?? null, 'months' => $months, 'note' => $d['note'] ?? null];
    }

    public function storeLine(Request $request, Budget $budget)
    {
        $budget->lines()->create($this->lineData($request));

        return back()->with('success', 'Line added.');
    }

    public function updateLine(Request $request, BudgetLine $line)
    {
        $line->update($this->lineData($request));

        return back()->with('success', 'Saved.');
    }

    public function destroyLine(BudgetLine $line)
    {
        $line->delete();

        return back()->with('success', 'Line removed.');
    }

    public function fromLastYear(Request $request, Budget $budget)
    {
        $n = $this->book->fromLastYear($budget, (float) $request->input('uplift', 0));

        return back()->with('success', "{$n} lines filled from last year's actuals.");
    }

    public function cash()
    {
        return view('budgets.cash', ['pagetitle' => 'Cash-flow forecast', 'f' => $this->book->cashForecast(), 'today' => DiaryRecorder::today()]);
    }

    public function storeItem(Request $request)
    {
        CashForecastItem::create($request->validate(['expected_on' => ['required', 'date'], 'direction' => ['required', Rule::in(['in', 'out'])], 'amount' => ['required', 'numeric', 'min:1'],
            'description' => ['required', 'string', 'max:255']]) + ['created_by' => $request->user()->id]);

        return back()->with('success', 'Added to the forecast.');
    }

    public function doneItem(CashForecastItem $item)
    {
        $item->update(['done' => true]);

        return back()->with('success', 'Marked as happened (it now shows in the actual cash).');
    }

    public function destroyItem(CashForecastItem $item)
    {
        $item->delete();

        return back()->with('success', 'Removed.');
    }
}
