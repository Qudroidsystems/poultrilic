<?php

namespace App\Http\Controllers;

use App\Models\DiaryEntry;
use App\Models\Sop;
use App\Models\SopTranslation;
use App\Models\SopVersion;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Models\Worker;
use App\Services\DiaryRecorder;
use App\Services\SopBook;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** SOP library, staff list and training records. */
class SopController extends Controller
{
    public function __construct(private SopBook $book)
    {
        $this->middleware('permission:View SOPs', ['only' => ['index', 'show', 'matrix', 'staff']]);
        $this->middleware('permission:Manage SOPs', ['only' => ['starter', 'store', 'update', 'newVersion', 'translate']]);
        $this->middleware('permission:Approve SOPs', ['only' => ['approve']]);
        $this->middleware('permission:Record training', ['only' => ['train']]);
        $this->middleware('permission:Manage staff list', ['only' => ['storeWorker', 'updateWorker']]);
    }

    public function index()
    {
        $today = Carbon::parse(DiaryRecorder::today());

        return view('sops.index', ['pagetitle' => 'Procedures (SOPs)', 'sops' => Sop::with(['versions' => fn ($q) => $q->select('id', 'sop_id', 'version', 'status', 'approved_on')])->orderBy('code')->get(),
            'refresh' => TrainingRecord::with('worker', 'sop')->where('passed', true)->whereNotNull('valid_until')->whereDate('valid_until', '<=', $today->copy()->addDays(30)->toDateString())
                ->whereHas('worker', fn ($q) => $q->where('active', true))->orderBy('valid_until')->get()
                ->filter(fn ($r) => TrainingRecord::where('worker_id', $r->worker_id)->where('sop_id', $r->sop_id)->where('trained_on', '>', $r->trained_on)->doesntExist())->values(),
            'rule' => SopBook::rule()]);
    }

    public function starter(Request $request)
    {
        $n = $this->book->seedStarters($request->user());

        return back()->with('success', $n ? $n . ' draft SOP(s) added. Read, change and approve each before use.' : 'The starter SOPs are already there.');
    }

    private function sopData(Request $request): array
    {
        $d = $request->validate(['code' => ['required', 'string', 'max:20'], 'title' => ['required', 'string', 'max:150'], 'category' => ['required', Rule::in(array_keys(Sop::CATEGORIES))],
            'activity_types' => ['nullable', 'array'], 'activity_types.*' => [Rule::in(array_keys(DiaryEntry::TYPES))], 'high_risk' => ['nullable', 'boolean'],
            'refresh_months' => ['required', 'integer', 'min:0', 'max:60']]);
        $d['high_risk'] = $request->boolean('high_risk');
        $d['activity_types'] = $d['activity_types'] ?? [];

        return $d;
    }

    public function store(Request $request)
    {
        $d = $request->validate(['body' => ['required', 'string', 'max:20000']]) + $this->sopData($request);
        $sop = Sop::create(collect($d)->except('body')->all());
        $sop->versions()->create(['version' => 1, 'body' => $d['body'], 'status' => 'draft', 'created_by' => $request->user()->id]);

        return redirect()->route('sops.show', $sop)->with('success', 'SOP saved as a draft. It needs approval before use.');
    }

    public function update(Request $request, Sop $sop)
    {
        $sop->update($this->sopData($request) + ['active' => $request->boolean('active', true)]);

        return back()->with('success', 'Saved.');
    }

    public function show(Sop $sop)
    {
        $sop->load('versions.translations', 'versions.approver');
        $workers = Worker::where('active', true)->orderBy('name')->get();

        return view('sops.show', ['pagetitle' => $sop->code . ' ' . $sop->title, 'sop' => $sop, 'current' => $sop->current(), 'today' => DiaryRecorder::today(),
            'draft' => $sop->versions->firstWhere('status', 'draft'), 'workers' => $workers,
            'statuses' => $workers->mapWithKeys(fn ($w) => [$w->id => $this->book->status($w->id, $sop->id)]),
            'records' => $sop->training()->with('worker', 'version')->orderByDesc('trained_on')->limit(30)->get()]);
    }

    public function newVersion(Request $request, Sop $sop)
    {
        $d = $request->validate(['body' => ['required', 'string', 'max:20000'], 'changes' => ['nullable', 'string', 'max:255']]);
        $draft = $sop->versions()->where('status', 'draft')->first();
        if ($draft) {
            $draft->update($d);
        } else {
            $this->book->newVersion($sop, $d['body'], $d['changes'] ?? null, $request->user());
        }

        return back()->with('success', 'Draft saved. Approve it to put it in force.');
    }

    public function approve(Request $request, SopVersion $version)
    {
        $this->book->approve($version, $request->user());

        return back()->with('success', 'Version ' . $version->version . ' approved and in force.');
    }

    public function translate(Request $request, SopVersion $version)
    {
        $d = $request->validate(['language' => ['required', Rule::in(array_keys(Sop::LANGUAGES))], 'body' => ['required', 'string', 'max:20000'],
            'translated_by' => ['nullable', 'string', 'max:120'], 'checked_by' => ['nullable', 'string', 'max:120']]);
        SopTranslation::updateOrCreate(['sop_version_id' => $version->id, 'language' => $d['language']],
            $d + ['checked_on' => filled($d['checked_by'] ?? null) ? DiaryRecorder::today() : null]);

        return back()->with('success', Sop::LANGUAGES[$d['language']] . ' translation saved' . (filled($d['checked_by'] ?? null) ? '' : ' (not yet checked by a native speaker)') . '.');
    }

    public function train(Request $request)
    {
        $d = $request->validate(['worker_ids' => ['required', 'array', 'min:1'], 'worker_ids.*' => ['exists:workers,id'], 'sop_id' => ['required', 'exists:sops,id'],
            'trained_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'trainer' => ['nullable', 'string', 'max:120'],
            'method' => ['required', Rule::in(array_keys(TrainingRecord::METHODS))], 'passed' => ['nullable', 'boolean'], 'notes' => ['nullable', 'string', 'max:255']]);
        foreach ($d['worker_ids'] as $id) {
            $this->book->train(['worker_id' => $id, 'passed' => $request->boolean('passed', true)] + $d, $request->user());
        }

        return back()->with('success', 'Training recorded for ' . count($d['worker_ids']) . ' person(s).');
    }

    public function matrix()
    {
        return view('sops.matrix', ['pagetitle' => 'Training matrix', 'm' => $this->book->matrix()]);
    }

    public function staff()
    {
        return view('sops.staff', ['pagetitle' => 'Staff list', 'workers' => Worker::with('user')->orderByDesc('active')->orderBy('name')->get(),
            'users' => User::orderBy('name')->get(['id', 'name'])]);
    }

    private function workerData(Request $request): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'], 'job_title' => ['nullable', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(Worker::KINDS))], 'user_id' => ['nullable', 'exists:users,id'], 'started_on' => ['nullable', 'date'], 'left_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000']]);
        $d['active'] = empty($d['left_on']) && $request->boolean('active', true);
        if ($request->user()->can('Run payroll') && $request->has('pay_type')) {
            $d += $request->validate(['pay_type' => ['required', Rule::in(array_keys(Worker::PAY_TYPES))], 'monthly_salary' => ['nullable', 'numeric', 'min:0'],
                'daily_rate' => ['nullable', 'numeric', 'min:0'], 'enterprise' => ['required', Rule::in(array_keys(\App\Models\Expense::ENTERPRISES))],
                'pay_method' => ['required', Rule::in(array_keys(Worker::PAY_METHODS))], 'bank_name' => ['nullable', 'string', 'max:120'], 'account_name' => ['nullable', 'string', 'max:120'],
                'account_number' => ['nullable', 'string', 'max:30'], 'paye_monthly' => ['nullable', 'numeric', 'min:0'], 'pension_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
                'other_deduction' => ['nullable', 'numeric', 'min:0'], 'other_deduction_label' => ['nullable', 'string', 'max:120']]);
            foreach (['paye_monthly', 'pension_pct', 'other_deduction'] as $k) {
                $d[$k] = (float) ($d[$k] ?? 0);
            }
        }

        return $d;
    }

    public function storeWorker(Request $request)
    {
        Worker::create($this->workerData($request));

        return back()->with('success', 'Added to the staff list.');
    }

    public function updateWorker(Request $request, Worker $worker)
    {
        $worker->update($this->workerData($request));

        return back()->with('success', 'Saved.');
    }
}
