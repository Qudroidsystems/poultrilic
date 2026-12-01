<?php

namespace App\Http\Controllers;

use App\Models\ComplianceDocument;
use App\Models\CropSeason;
use App\Models\Flock;
use App\Models\InsuranceClaim;
use App\Models\InsurancePolicy;
use App\Models\LedgerAccount;
use App\Models\LossEvent;
use App\Models\Risk;
use App\Services\DiaryRecorder;
use App\Services\RiskBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Risk register, insurance policies and claims, compliance documents. */
class RiskController extends Controller
{
    public function __construct(private RiskBook $book)
    {
        $this->middleware('permission:View risk and insurance', ['only' => ['index', 'claim', 'evidence', 'documents', 'download', 'policyDocument']]);
        $this->middleware('permission:Manage risk and insurance', ['only' => ['storeRisk', 'updateRisk', 'starter', 'storePolicy', 'updatePolicy', 'storeClaim', 'updateClaim', 'storeDocument', 'updateDocument']]);
    }

    public function index()
    {
        return view('risk.index', ['pagetitle' => 'Risk and insurance', 'today' => DiaryRecorder::today(), 'grid' => $this->book->heatmap(),
            'risks' => Risk::with('policy')->orderByRaw("case status when 'closed' then 1 else 0 end")->get()->sortByDesc(fn ($r) => $r->status === 'closed' ? -1 : $r->score())->values(),
            'policies' => InsurancePolicy::withCount('claims')->orderByDesc('ends_on')->get(), 'claims' => InsuranceClaim::with('policy')->latest('incident_on')->limit(20)->get(),
            'losses' => LossEvent::latest('found_on')->limit(40)->get(), 'flocks' => Flock::orderBy('name')->get(), 'seasons' => CropSeason::orderByDesc('id')->get(['id', 'name']),
            'money' => LedgerAccount::where('is_money', true)->orderBy('code')->get()]);
    }

    private function riskData(Request $request): array
    {
        return $request->validate(['title' => ['required', 'string', 'max:200'], 'category' => ['required', Rule::in(array_keys(Risk::CATEGORIES))],
            'likelihood' => ['required', 'integer', 'between:1,5'], 'impact' => ['required', 'integer', 'between:1,5'], 'owner' => ['nullable', 'string', 'max:120'],
            'controls' => ['nullable', 'string', 'max:2000'], 'actions' => ['nullable', 'string', 'max:2000'], 'review_on' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(['open', 'managed', 'closed'])], 'insurance_policy_id' => ['nullable', 'exists:insurance_policies,id']]);
    }

    public function storeRisk(Request $request)
    {
        Risk::create($this->riskData($request));

        return back()->with('success', 'Risk added.');
    }

    public function updateRisk(Request $request, Risk $risk)
    {
        $risk->update($this->riskData($request));

        return back()->with('success', 'Saved.');
    }

    public function starter()
    {
        $n = $this->book->seedRisks();

        return back()->with('success', $n ? "{$n} common farm risks added: score them for your farm." : 'Already there.');
    }

    private function policyData(Request $request): array
    {
        $d = $request->validate(['insurer' => ['required', 'string', 'max:150'], 'policy_number' => ['nullable', 'string', 'max:80'], 'cover' => ['required', Rule::in(array_keys(InsurancePolicy::COVERS))],
            'covers' => ['nullable', 'string', 'max:2000'], 'sum_insured' => ['nullable', 'numeric', 'min:0'], 'premium' => ['nullable', 'numeric', 'min:0'], 'premium_paid_on' => ['nullable', 'date'],
            'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after:starts_on'], 'broker' => ['nullable', 'string', 'max:150'], 'contact' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'], 'document' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']]);
        if ($request->hasFile('document')) {
            $d['document_path'] = $request->file('document')->store('insurance', 'local');
        }
        unset($d['document']);

        return $d;
    }

    public function storePolicy(Request $request)
    {
        $this->book->savePolicy($this->policyData($request), $request->user());

        return back()->with('success', 'Policy saved.');
    }

    public function updatePolicy(Request $request, InsurancePolicy $policy)
    {
        $this->book->savePolicy($this->policyData($request), $request->user(), $policy);

        return back()->with('success', 'Policy saved.');
    }

    public function policyDocument(InsurancePolicy $policy)
    {
        abort_unless($policy->document_path && Storage::disk('local')->exists($policy->document_path), 404);

        return Storage::disk('local')->download($policy->document_path);
    }

    private function claimData(Request $request): array
    {
        return $request->validate(['insurance_policy_id' => ['required', 'exists:insurance_policies,id'], 'incident_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()],
            'loss_event_id' => ['nullable', 'exists:loss_events,id'], 'flock_id' => ['nullable', 'exists:flocks,id'], 'crop_season_id' => ['nullable', 'exists:crop_seasons,id'],
            'description' => ['required', 'string', 'max:3000'], 'amount_claimed' => ['required', 'numeric', 'min:0'], 'submitted_on' => ['nullable', 'date'],
            'status' => ['required', Rule::in(array_keys(InsuranceClaim::STATUSES))], 'amount_paid' => ['nullable', 'numeric', 'min:0'], 'paid_on' => ['nullable', 'date'],
            'paid_into_account_id' => ['nullable', 'exists:ledger_accounts,id'], 'reference' => ['nullable', 'string', 'max:80'], 'notes' => ['nullable', 'string', 'max:2000']]);
    }

    public function storeClaim(Request $request)
    {
        $c = $this->book->saveClaim($this->claimData($request), $request->user());

        return redirect()->route('risk.claim', $c)->with('success', $c->number . ' saved.');
    }

    public function updateClaim(Request $request, InsuranceClaim $claim)
    {
        $this->book->saveClaim($this->claimData($request), $request->user(), $claim);

        return back()->with('success', 'Saved.');
    }

    public function claim(InsuranceClaim $claim)
    {
        return view('risk.claim', ['pagetitle' => $claim->number, 'c' => $claim->load('policy', 'loss', 'flock', 'season'), 'today' => DiaryRecorder::today(),
            'policies' => InsurancePolicy::orderByDesc('ends_on')->get(), 'losses' => LossEvent::latest('found_on')->limit(40)->get(), 'flocks' => Flock::orderBy('name')->get(),
            'seasons' => CropSeason::orderByDesc('id')->get(['id', 'name']), 'money' => LedgerAccount::where('is_money', true)->orderBy('code')->get()]);
    }

    public function evidence(InsuranceClaim $claim)
    {
        return view('risk.evidence', ['pagetitle' => $claim->number . ' evidence', 'c' => $claim->load('policy', 'loss', 'flock', 'season'), 'e' => $this->book->evidence($claim)]);
    }

    public function documents(Request $request)
    {
        $vault = $request->user()->can('View document vault');

        return view('risk.documents', ['pagetitle' => 'Permits and documents', 'vault' => $vault, 'today' => DiaryRecorder::today(),
            'docs' => ComplianceDocument::when(! $vault, fn ($q) => $q->where('restricted', false))->orderByRaw('expires_on is null')->orderBy('expires_on')->get()]);
    }

    private function docData(Request $request): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:150'], 'kind' => ['required', Rule::in(array_keys(ComplianceDocument::KINDS))], 'issuer' => ['nullable', 'string', 'max:150'],
            'number' => ['nullable', 'string', 'max:80'], 'issued_on' => ['nullable', 'date'], 'expires_on' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:2000'],
            'file' => ['nullable', 'file', 'max:15360', 'mimes:pdf,jpg,jpeg,png']]);
        $d['restricted'] = $request->boolean('restricted') && $request->user()->can('View document vault');
        if ($request->hasFile('file')) {
            $d['file_path'] = $request->file('file')->store('documents', 'local');
            $d['uploaded_by'] = $request->user()->id;
        }
        unset($d['file']);

        return $d;
    }

    public function storeDocument(Request $request)
    {
        ComplianceDocument::create($this->docData($request));

        return back()->with('success', 'Document saved.');
    }

    public function updateDocument(Request $request, ComplianceDocument $document)
    {
        abort_if($document->restricted && ! $request->user()->can('View document vault'), 403);
        $document->update($this->docData($request));

        return back()->with('success', 'Saved.');
    }

    public function download(Request $request, ComplianceDocument $document)
    {
        abort_if($document->restricted && ! $request->user()->can('View document vault'), 403);
        abort_unless($document->file_path && Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->download($document->file_path, \Illuminate\Support\Str::slug($document->name) . '.' . pathinfo($document->file_path, PATHINFO_EXTENSION));
    }
}
