<?php

namespace App\Services;

use App\Models\Sop;
use App\Models\SopVersion;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Models\Worker;
use App\Support\FarmSettings;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SOP library and training: versions with approval, translations, training records with refresher dates,
 * the training matrix, and the competency rule (high-risk work only by staff trained on the SOP in force).
 */
class SopBook
{
    /** Draft SOPs to start from. They must be checked and approved by the farm manager (and vet/agronomist where named). */
    public const STARTERS = [
        ['SOP-001', 'Footbath and entering a poultry house', 'biosecurity', ['cleaning'], false, 12, "1. Change into farm boots and coverall at the changing point.\n2. Scrub boots clean of mud first: disinfectant does not work through dirt.\n3. Stand in the footbath for the time on the disinfectant label (usually at least 30 seconds).\n4. Wash or sanitise hands before and after entering.\n5. Visit young birds before older birds, and healthy houses before sick ones.\n6. Refresh the footbath on its schedule, and at once if it is dirty, diluted by rain or dry. Record it on the Biosecurity page."],
        ['SOP-002', 'Spraying crops safely', 'crops', ['spraying'], true, 12, "1. Only trained staff may spray. Check the label: crop, pest, rate per hectare, waiting period before harvest (PHI) and re-entry time.\n2. Wear the PPE on the label: gloves, boots, overall, face shield or goggles, and a mask where stated.\n3. Measure the product and water exactly; mix in the open, away from water sources and food.\n4. Do not spray in strong wind, before rain or in the heat of the day.\n5. Record the spray in the Spray Register before leaving the field: plots, quantity, water, operator, weather.\n6. Mark the field with the re-entry time. No harvesting until the PHI date shown in the register.\n7. Triple-rinse empty containers, puncture them and store for proper disposal. Wash PPE and yourself after spraying."],
        ['SOP-003', 'Vaccinating birds through drinking water', 'poultry', ['vaccination'], true, 12, "1. Only trained staff may vaccinate. Follow the vaccination calendar and your vet's instructions.\n2. Keep vaccine cold (2–8 °C) in a cool box from collection to use; check the expiry date and batch.\n3. Withhold water for 1–2 hours before (less in hot weather) so all birds drink.\n4. Use clean water with no chlorine or disinfectant; add skimmed milk powder or a vaccine stabiliser if the vet advises.\n5. Mix in a clean container and give an amount the birds will drink within about 2 hours.\n6. Make sure every drinker line has vaccine water and enough drinker space for all birds.\n7. Record it on the Health page: vaccine, batch, birds, route, who gave it."],
        ['SOP-004', 'Giving medicines to birds', 'poultry', ['medication'], true, 12, "1. Only give medicines prescribed or approved by the vet, at the dose on the label or prescription.\n2. Record the treatment on the Health page before starting: product, dose, days, birds, reason.\n3. Note the egg and meat withdrawal period. Eggs from treated birds are not sold until the date shown.\n4. Finish the full course; do not stop early.\n5. Store medicines locked, cool and out of sunlight; return unused medicine to the store."],
        ['SOP-005', 'Collecting, grading and storing eggs', 'produce', ['egg_collection'], false, 12, "1. Collect eggs at least 3 times a day with clean hands and clean trays.\n2. Separate cracked, dirty and misshapen eggs at collection.\n3. Do not wash eggs unless the farm's egg-washing procedure is followed.\n4. Store eggs small end down in a cool, shaded, airy room, away from chemicals and fuel.\n5. Count eggs into the store and record the day's production, broken and bad eggs in the daily record.\n6. Sell oldest eggs first."],
        ['SOP-006', 'Dead bird removal and disposal', 'biosecurity', ['mortality'], false, 12, "1. Walk every house at least twice a day and remove dead birds at once.\n2. Wear gloves; put dead birds in a closed bag or bin, never leave them in the house.\n3. Record deaths in the daily record. Unusual numbers of deaths: tell the farm manager and vet the same day.\n4. Dispose in the disposal pit, incinerator or compost as the farm has set up; never throw on open ground or give away.\n5. Record the disposal on the Biosecurity page. Wash and disinfect hands, gloves and the bin."],
    ];

    public static function rule(): int
    {
        return (int) FarmSettings::get('competency_rule');   // 2 refuse, 1 flag for review, 0 off
    }

    public function seedStarters(User $user): int
    {
        $n = 0;
        foreach (self::STARTERS as [$code, $title, $cat, $acts, $risk, $months, $body]) {
            if (Sop::where('code', $code)->exists()) {
                continue;
            }
            $sop = Sop::create(['code' => $code, 'title' => $title, 'category' => $cat, 'activity_types' => $acts, 'high_risk' => $risk, 'refresh_months' => $months]);
            $sop->versions()->create(['version' => 1, 'body' => $body, 'changes' => 'Starter draft – check and approve', 'status' => 'draft', 'created_by' => $user->id]);
            $n++;
        }

        return $n;
    }

    public function newVersion(Sop $sop, string $body, ?string $changes, User $user): SopVersion
    {
        return $sop->versions()->create(['version' => (int) $sop->versions()->max('version') + 1, 'body' => $body, 'changes' => $changes, 'status' => 'draft', 'created_by' => $user->id]);
    }

    /** Approve a draft: it becomes the version in force; the one before is retired. Training on older versions stays valid until refreshed. */
    public function approve(SopVersion $v, User $user): void
    {
        if ($v->status !== 'draft') {
            throw ValidationException::withMessages(['version' => 'Only a draft can be approved.']);
        }
        DB::transaction(function () use ($v, $user) {
            SopVersion::where('sop_id', $v->sop_id)->where('status', 'approved')->update(['status' => 'retired']);
            $v->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_on' => DiaryRecorder::today()]);
        });
    }

    public function train(array $d, User $user): TrainingRecord
    {
        $sop = Sop::findOrFail($d['sop_id']);
        $passed = ! array_key_exists('passed', $d) || (bool) $d['passed'];

        return TrainingRecord::create([
            'worker_id' => $d['worker_id'], 'sop_id' => $sop->id, 'sop_version_id' => $sop->current()?->id, 'trained_on' => $d['trained_on'], 'trainer' => $d['trainer'] ?? null,
            'method' => $d['method'] ?? 'on_the_job', 'passed' => $passed, 'notes' => $d['notes'] ?? null, 'recorded_by' => $user->id,
            'valid_until' => $passed && $sop->refresh_months ? Carbon::parse($d['trained_on'])->addMonths($sop->refresh_months)->toDateString() : null,
        ]);
    }

    /** Training status of a worker on an SOP on a date: valid | expiring (within 30 days) | expired | failed | none. */
    public function status(int $workerId, int $sopId, ?string $date = null): array
    {
        $date ??= DiaryRecorder::today();
        $r = TrainingRecord::where('worker_id', $workerId)->where('sop_id', $sopId)->whereDate('trained_on', '<=', $date)->orderByDesc('trained_on')->orderByDesc('id')->first();
        if (! $r) {
            return ['status' => 'none', 'record' => null];
        }
        if (! $r->passed) {
            return ['status' => 'failed', 'record' => $r];
        }
        if ($r->valid_until && $r->valid_until->toDateString() < $date) {
            return ['status' => 'expired', 'record' => $r];
        }

        return ['status' => $r->valid_until && $r->valid_until->lte(Carbon::parse($date)->addDays(30)) ? 'expiring' : 'valid', 'record' => $r];
    }

    /**
     * People named on work covered by a high-risk SOP who are not trained on it (or not on the staff list) on that date.
     *
     * @return array<string> problems, one sentence each
     */
    public function competencyProblems(string $activity, Collection $names, string $date): array
    {
        if (self::rule() === 0) {
            return [];
        }
        $sops = Sop::where('active', true)->where('high_risk', true)->get()->filter(fn ($s) => in_array($activity, $s->activity_types ?? [], true));
        if ($sops->isEmpty()) {
            return [];
        }
        $out = [];
        foreach ($names->filter()->unique() as $name) {
            $w = Worker::byName($name);
            if (! $w) {
                $out[] = "{$name} is not on the staff list, so their training for this work can't be checked. Add them under Staff & Training.";
                continue;
            }
            foreach ($sops as $sop) {
                $st = $this->status($w->id, $sop->id, $date)['status'];
                if (in_array($st, ['none', 'failed', 'expired'], true)) {
                    $out[] = "{$w->name} is " . ['none' => 'not trained', 'failed' => 'not yet passed', 'expired' => 'due for refresher training'][$st] . " on {$sop->code} {$sop->title}.";
                }
            }
        }

        return $out;
    }

    /** Workers × SOPs with each status, for the training matrix. */
    public function matrix(): array
    {
        $workers = Worker::where('active', true)->orderBy('name')->get();
        $sops = Sop::where('active', true)->orderBy('code')->get();
        $cells = [];
        foreach ($workers as $w) {
            foreach ($sops as $s) {
                $cells[$w->id][$s->id] = $this->status($w->id, $s->id);
            }
        }

        return ['workers' => $workers, 'sops' => $sops, 'cells' => $cells];
    }
}
