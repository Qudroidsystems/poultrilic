<?php

namespace App\Services;

use App\Models\ComplianceDocument;
use App\Models\DailyEntry;
use App\Models\Expense;
use App\Models\HealthEvent;
use App\Models\InsuranceClaim;
use App\Models\InsurancePolicy;
use App\Models\LabSample;
use App\Models\LedgerAccount;
use App\Models\Risk;
use App\Models\User;
use App\Support\Sequence;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Insurance policies and claims (with the evidence pack), the risk register and compliance documents. */
class RiskBook
{
    public function savePolicy(array $d, User $user, ?InsurancePolicy $p = null): InsurancePolicy
    {
        return DB::transaction(function () use ($d, $user, $p) {
            $p ??= new InsurancePolicy();
            $p->fill($d)->save();
            // The premium is an expense when it is paid
            if ($p->premium && $p->premium_paid_on) {
                $e = Expense::find($p->premium_expense_id) ?? new Expense(['created_by' => $user->id]);
                $e->fill(['enterprise' => in_array($p->cover, ['livestock'], true) ? 'poultry' : ($p->cover === 'crop' ? 'crops' : 'general'), 'expense_date' => $p->premium_paid_on->toDateString(),
                    'category' => 'insurance', 'description' => 'Insurance premium – ' . $p->label(), 'vendor' => $p->insurer, 'amount' => $p->premium])->save();
                $p->updateQuietly(['premium_expense_id' => $e->id]);
            }

            return $p;
        });
    }

    public function saveClaim(array $d, User $user, ?InsuranceClaim $c = null): InsuranceClaim
    {
        if (($d['status'] ?? 'draft') === 'paid') {
            if (empty($d['amount_paid']) || empty($d['paid_on'])) {
                throw ValidationException::withMessages(['amount_paid' => 'Enter the amount paid and the date.']);
            }
            $d['paid_into_account_id'] ??= LedgerAccount::key('bank')->id;
        }
        if (! $c) {
            $d['number'] = Sequence::next('insurance_claims', 'number', 'CLM', (int) substr($d['incident_on'], 0, 4));
            $d['created_by'] = $user->id;
        }
        $c ??= new InsuranceClaim();
        $c->fill($d)->save();

        return $c;
    }

    /** Records around the incident that support a claim. */
    public function evidence(InsuranceClaim $c): array
    {
        $from = $c->incident_on->copy()->subDays(7)->toDateString();
        $to = $c->incident_on->copy()->addDays(3)->toDateString();
        $flockId = $c->flock_id ?? $c->loss?->flock_id;

        return [
            'daily' => $flockId ? DailyEntry::where('flock_id', $flockId)->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)->orderBy('entry_date')->get() : collect(),
            'health' => $flockId ? HealthEvent::where('flock_id', $flockId)->whereDate('event_date', '>=', $c->incident_on->copy()->subDays(60)->toDateString())->orderBy('event_date')->get() : collect(),
            'lab' => LabSample::with('type', 'results.parameter')->when($flockId, fn ($q) => $q->where('flock_id', $flockId))->when(! $flockId && $c->crop_season_id, fn ($q) => $q->where('crop_season_id', $c->crop_season_id))
                ->when(! $flockId && ! $c->crop_season_id, fn ($q) => $q->whereRaw('1 = 0'))->whereDate('sampled_on', '>=', $c->incident_on->copy()->subDays(30)->toDateString())->get(),
            'diary' => \App\Models\DiaryEntry::with('photos')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)
                ->when($flockId, fn ($q) => $q->where('flock_id', $flockId))->when(! $flockId && $c->crop_season_id, fn ($q) => $q->where('crop_season_id', $c->crop_season_id))->orderBy('entry_date')->get(),
            'bio' => \App\Models\BiosecurityRecord::whereDate('done_on', '>=', $from)->whereDate('done_on', '<=', $to)->orderBy('done_on')->get(),
        ];
    }

    public function heatmap(): array
    {
        $grid = [];
        foreach (Risk::where('status', '!=', 'closed')->get() as $r) {
            $grid[$r->likelihood][$r->impact][] = $r;
        }

        return $grid;
    }

    public function seedRisks(): int
    {
        $n = 0;
        foreach (Risk::STARTERS as [$t, $cat, $l, $i, $controls, $actions]) {
            if (! Risk::where('title', $t)->exists()) {
                Risk::create(['title' => $t, 'category' => $cat, 'likelihood' => $l, 'impact' => $i, 'controls' => $controls, 'actions' => $actions,
                    'review_on' => Carbon::parse(DiaryRecorder::today())->addMonths(3)->toDateString()]);
                $n++;
            }
        }

        return $n;
    }

    public function alerts(): iterable
    {
        $t = Carbon::parse(DiaryRecorder::today());
        foreach (InsurancePolicy::whereDate('ends_on', '<=', $t->copy()->addDays(30)->toDateString())->whereDate('ends_on', '>=', $t->copy()->subDays(60)->toDateString())->get() as $p) {
            if (InsurancePolicy::where('cover', $p->cover)->where('insurer', $p->insurer)->whereDate('starts_on', '>', $p->starts_on->toDateString())->exists()) {
                continue;   // renewed
            }
            yield ['key' => 'ins:' . $p->id, 'module' => 'risk', 'level' => $p->ends_on->lt($t) ? 'danger' : 'warning', 'title' => ($p->ends_on->lt($t) ? 'Insurance lapsed: ' : 'Insurance ends soon: ') . $p->label(),
                'message' => 'Ends ' . $p->ends_on->format('j M Y') . '. Renew it.', 'url' => route('risk.index'), 'permission' => 'View risk and insurance'];
        }
        foreach (ComplianceDocument::whereNotNull('expires_on')->whereDate('expires_on', '<=', $t->copy()->addDays(45)->toDateString())->get() as $d) {
            yield ['key' => 'doc:' . $d->id . ':' . $d->expires_on->format('Ymd'), 'module' => 'risk', 'level' => $d->expires_on->lt($t) ? 'danger' : 'warning',
                'title' => ($d->expires_on->lt($t) ? 'Expired: ' : 'Expires soon: ') . $d->name, 'message' => ($d->issuer ? $d->issuer . ' · ' : '') . $d->expires_on->format('j M Y'),
                'url' => route('risk.documents'), 'permission' => $d->restricted ? 'View document vault' : 'View risk and insurance'];
        }
        foreach (Risk::where('status', '!=', 'closed')->get() as $r) {
            if ($r->review_on && $r->review_on->lt($t)) {
                yield ['key' => 'risk:review:' . $r->id . ':' . $r->review_on->format('Ymd'), 'module' => 'risk', 'level' => 'info', 'title' => 'Risk review due: ' . $r->title,
                    'message' => 'Review was due ' . $r->review_on->format('j M') . '.', 'url' => route('risk.index'), 'permission' => 'View risk and insurance'];
            } elseif ($r->band() === 'high' && blank($r->actions)) {
                yield ['key' => 'risk:noaction:' . $r->id, 'module' => 'risk', 'level' => 'warning', 'title' => 'High risk with no actions: ' . $r->title,
                    'message' => 'Score ' . $r->score() . ' of 25.', 'url' => route('risk.index'), 'permission' => 'View risk and insurance'];
            }
        }
        foreach (InsuranceClaim::where('status', 'submitted')->whereDate('submitted_on', '<', $t->copy()->subDays(30)->toDateString())->get() as $c) {
            yield ['key' => 'claim:' . $c->id, 'module' => 'risk', 'level' => 'info', 'title' => 'Claim waiting: ' . $c->number, 'message' => 'Submitted ' . $c->submitted_on->format('j M') . '; follow up with the insurer.',
                'url' => route('risk.claim', $c), 'permission' => 'View risk and insurance'];
        }
    }
}
