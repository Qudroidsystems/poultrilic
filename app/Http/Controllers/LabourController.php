<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\DiaryEntry;
use App\Models\PayRun;
use App\Models\PayRunLine;
use App\Models\TaskRate;
use App\Models\Worker;
use App\Models\WorkerAdvance;
use App\Models\WorkTicket;
use App\Services\DiaryRecorder;
use App\Services\Payroll;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Labour and payroll: attendance, work tickets, task rates, advances, pay runs, payslips, labour costs. */
class LabourController extends Controller
{
    public function __construct(private Payroll $pay)
    {
        $this->middleware('permission:View labour', ['only' => ['index', 'attendance', 'tickets']]);
        $this->middleware('permission:Record attendance', ['only' => ['saveRollCall', 'scan', 'cards']]);
        $this->middleware('permission:Approve work', ['only' => ['makeTickets', 'storeTicket', 'decideTickets']]);
        $this->middleware('permission:Manage pay rates', ['only' => ['rates', 'storeRate', 'updateRate']]);
        $this->middleware('permission:Run payroll', ['only' => ['runs', 'storeRun', 'run', 'updateLine', 'refreshRun', 'approveRun', 'destroyRun', 'payLine', 'remit', 'payslip', 'paySheet', 'advances', 'storeAdvance']]);
    }

    public function index(Request $request)
    {
        $today = DiaryRecorder::today();
        $from = $request->query('from', Carbon::parse($today)->startOfMonth()->toDateString());
        $to = $request->query('to', $today);

        return view('labour.index', ['pagetitle' => 'Labour', 'today' => $today, 'from' => $from, 'to' => $to, 'costs' => $this->pay->costs($from, $to),
            'present' => Attendance::whereDate('day', $today)->whereIn('status', ['present', 'half'])->count(), 'staff' => Worker::where('active', true)->count(),
            'pending' => WorkTicket::where('status', 'pending')->count(), 'pendingValue' => (float) WorkTicket::where('status', 'pending')->sum('amount'),
            'advances' => (float) WorkerAdvance::selectRaw('sum(amount - deducted) as o')->value('o'),
            'runs' => PayRun::withSum('lines', 'net')->latest('period_to')->limit(6)->get()]);
    }

    // ---------------------------------------------------------------- attendance

    public function attendance(Request $request)
    {
        $date = $request->query('date', DiaryRecorder::today());
        $from = Carbon::parse($date)->subDays(6);

        return view('labour.attendance', ['pagetitle' => 'Attendance', 'date' => $date, 'today' => DiaryRecorder::today(),
            'workers' => Worker::where('active', true)->orderBy('name')->get(),
            'marks' => Attendance::whereDate('day', $date)->get()->keyBy('worker_id'),
            'week' => Attendance::whereDate('day', '>=', $from->toDateString())->whereDate('day', '<=', $date)->get()->groupBy('worker_id'),
            'days' => collect(range(6, 0))->map(fn ($i) => Carbon::parse($date)->subDays($i))]);
    }

    public function saveRollCall(Request $request)
    {
        $d = $request->validate(['date' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'rows' => ['required', 'array'],
            'rows.*.status' => ['nullable', Rule::in(array_keys(Attendance::STATUSES))], 'rows.*.clock_in' => ['nullable', 'date_format:H:i'], 'rows.*.clock_out' => ['nullable', 'date_format:H:i'],
            'rows.*.notes' => ['nullable', 'string', 'max:255']]);
        $n = $this->pay->rollCall($d['date'], $d['rows'], $request->user());

        return back()->with('success', "Attendance saved for {$n} people.");
    }

    /** Opened by scanning a staff card's QR code on a supervisor's phone. */
    public function scan(Request $request, string $token)
    {
        $w = Worker::where('card_token', $token)->where('active', true)->firstOrFail();

        return redirect()->route('labour.attendance')->with('success', $this->pay->scan($w, $request->user()));
    }

    public function cards()
    {
        return view('labour.cards', ['pagetitle' => 'Staff cards', 'workers' => Worker::where('active', true)->orderBy('name')->get()]);
    }

    // ---------------------------------------------------------------- tickets and rates

    public function tickets(Request $request)
    {
        $status = $request->query('status', 'pending');

        return view('labour.tickets', ['pagetitle' => 'Work tickets', 'status' => $status, 'today' => DiaryRecorder::today(),
            'tickets' => WorkTicket::with('worker', 'entry', 'season')->when($status !== 'all', fn ($q) => $q->where('status', $status))->latest('worked_on')->paginate(50)->withQueryString(),
            'workers' => Worker::where('active', true)->where('pay_type', 'piece')->orderBy('name')->get(), 'rates' => TaskRate::where('active', true)->orderBy('name')->get()]);
    }

    public function makeTickets(Request $request)
    {
        $d = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
        [$made, $skipped] = $this->pay->makeTickets($d['from'], $d['to']);

        return back()->with($skipped ? 'warning' : 'success', $made . ' ticket(s) made from the diary.' . ($skipped ? ' Not made: ' . implode('; ', array_slice($skipped, 0, 8)) . (count($skipped) > 8 ? '…' : '') : ''));
    }

    public function storeTicket(Request $request)
    {
        $d = $request->validate(['worker_id' => ['required', 'exists:workers,id'], 'task_rate_id' => ['required', 'exists:task_rates,id'], 'worked_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()],
            'quantity' => ['required', 'numeric', 'min:0.01'], 'description' => ['nullable', 'string', 'max:255'], 'enterprise' => ['required', Rule::in(array_keys(\App\Models\Expense::ENTERPRISES))]]);
        $r = TaskRate::find($d['task_rate_id']);
        WorkTicket::create($d + ['description' => $d['description'] ?: $r->name, 'unit' => $r->unit, 'rate' => $r->rate, 'amount' => round($d['quantity'] * $r->rate, 2)]);

        return back()->with('success', 'Ticket added (waiting for approval).');
    }

    public function decideTickets(Request $request)
    {
        $d = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer'], 'decision' => ['required', Rule::in(['approved', 'rejected'])]]);
        $n = WorkTicket::whereIn('id', $d['ids'])->where('status', 'pending')->update(['status' => $d['decision'], 'approved_by' => $request->user()->id, 'approved_at' => now()]);

        return back()->with('success', "{$n} ticket(s) " . $d['decision'] . '.');
    }

    public function rates()
    {
        return view('labour.rates', ['pagetitle' => 'Task rates', 'rates' => TaskRate::orderBy('name')->get()]);
    }

    private function rateData(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:120'], 'activity_type' => ['nullable', Rule::in(array_keys(DiaryEntry::TYPES))],
            'unit' => ['required', Rule::in(array_keys(TaskRate::UNITS))], 'rate' => ['required', 'numeric', 'min:0']]) + ['active' => $request->boolean('active', true)];
    }

    public function storeRate(Request $request)
    {
        TaskRate::create($this->rateData($request));

        return back()->with('success', 'Task rate added.');
    }

    public function updateRate(Request $request, TaskRate $rate)
    {
        $rate->update($this->rateData($request));

        return back()->with('success', 'Saved. New tickets use the new rate.');
    }

    // ---------------------------------------------------------------- advances

    public function advances()
    {
        return view('labour.advances', ['pagetitle' => 'Pay advances', 'today' => DiaryRecorder::today(), 'workers' => Worker::where('active', true)->orderBy('name')->get(),
            'advances' => WorkerAdvance::with('worker')->latest('given_on')->limit(60)->get()]);
    }

    public function storeAdvance(Request $request)
    {
        $d = $request->validate(['worker_id' => ['required', 'exists:workers,id'], 'given_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()],
            'amount' => ['required', 'numeric', 'min:1'], 'method' => ['required', Rule::in(array_keys(Worker::PAY_METHODS))], 'reference' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:255']]);
        $a = $this->pay->giveAdvance(Worker::find($d['worker_id']), $d, $request->user());

        return back()->with('success', '₦' . number_format($a->amount) . ' advance to ' . $a->worker->name . ' recorded; it comes off the next pay.');
    }

    // ---------------------------------------------------------------- pay runs

    public function runs()
    {
        $t = Carbon::parse(DiaryRecorder::today());

        return view('labour.runs', ['pagetitle' => 'Pay runs', 'runs' => PayRun::withSum('lines', 'net')->withSum('lines', 'gross')->latest('period_to')->get(),
            'suggestFrom' => $t->copy()->startOfMonth()->toDateString(), 'suggestTo' => $t->copy()->endOfMonth()->toDateString()]);
    }

    public function storeRun(Request $request)
    {
        $d = $request->validate(['period_from' => ['required', 'date'], 'period_to' => ['required', 'date']]);
        $run = $this->pay->buildRun($d['period_from'], $d['period_to'], $request->user());

        return redirect()->route('labour.run', $run)->with('success', $run->number . ' worked out for ' . $run->lines->count() . ' people. Check it, then approve.');
    }

    public function run(PayRun $run)
    {
        return view('labour.run', ['pagetitle' => $run->number, 'run' => $run->load('lines.worker', 'approver'), 'today' => DiaryRecorder::today()]);
    }

    public function refreshRun(PayRun $run)
    {
        $this->pay->refresh($run);

        return back()->with('success', 'Worked out again from the latest attendance, tickets and advances.');
    }

    public function updateLine(Request $request, PayRunLine $line)
    {
        $this->pay->updateLine($line, $request->validate(['bonus' => ['nullable', 'numeric', 'min:0'], 'bonus_note' => ['nullable', 'string', 'max:120'], 'method' => ['required', Rule::in(array_keys(Worker::PAY_METHODS))]]));

        return back()->with('success', 'Updated.');
    }

    public function approveRun(Request $request, PayRun $run)
    {
        $this->pay->approve($run, $request->user());

        return back()->with('success', $run->number . ' approved. Pay each person and record it.');
    }

    public function destroyRun(PayRun $run)
    {
        abort_unless($run->status === 'draft', 403);
        $run->delete();

        return redirect()->route('labour.runs')->with('success', 'Draft pay run deleted.');
    }

    public function payLine(Request $request, PayRunLine $line)
    {
        $d = $request->validate(['method' => ['required', Rule::in(array_keys(Worker::PAY_METHODS))], 'paid_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()],
            'reference' => ['nullable', 'string', 'max:60'], 'signed' => ['nullable', 'boolean']]);
        $this->pay->pay($line, $d, $request->user());

        return back()->with('success', $line->worker->name . ' paid ₦' . number_format($line->net) . '.');
    }

    public function remit(Request $request, PayRun $run)
    {
        $this->pay->remit($run, $request->validate(['paid_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'method' => ['required', Rule::in(['cash', 'transfer'])]]), $request->user());

        return back()->with('success', 'Deductions paid over and added to labour costs.');
    }

    public function payslip(PayRunLine $line)
    {
        return view('labour.payslip', ['pagetitle' => 'Payslip', 'line' => $line->load('worker', 'run'),
            'tickets' => WorkTicket::where('pay_run_id', $line->pay_run_id)->where('worker_id', $line->worker_id)->orderBy('worked_on')->get()]);
    }

    public function paySheet(PayRun $run)
    {
        return view('labour.paysheet', ['pagetitle' => $run->number . ' pay sheet', 'run' => $run->load('lines.worker')]);
    }
}
