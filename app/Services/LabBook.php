<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\LabParameter;
use App\Models\LabResult;
use App\Models\LabSample;
use App\Models\LabTestType;
use App\Models\LandUnit;
use App\Models\User;
use App\Support\Sequence;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Soil, water and lab tests: starter test types, samples, results flagged against ranges, trends and what needs attention. */
class LabBook
{
    /**
     * Starter test types: typical guideline ranges, to be checked against the lab's own report and an agronomist or vet.
     * Each parameter: [name, unit, min ok, max ok, text?, note].
     */
    public const TEMPLATES = [
        ['Soil fertility (vegetables)', 'soil', 'Typical ranges for tomato and other vegetables; the lab and your agronomist give the fertiliser advice.', [
            ['pH (water)', null, 6.0, 6.8, false, 'Tomato does best at 6.0–6.8'], ['Organic carbon', '%', 1.0, null, false, null], ['Total nitrogen', '%', 0.15, null, false, null],
            ['Available phosphorus (Bray-1)', 'mg/kg', 15, 50, false, null], ['Exchangeable potassium', 'cmol/kg', 0.3, 0.8, false, null], ['Exchangeable calcium', 'cmol/kg', 2.0, null, false, null],
            ['Exchangeable magnesium', 'cmol/kg', 0.5, null, false, null], ['Electrical conductivity (salts)', 'dS/m', null, 2.0, false, null], ['CEC', 'cmol/kg', 6, null, false, null],
            ['Texture', null, null, null, true, 'e.g. sandy loam'],
        ]],
        ['Drinking water (birds and people)', 'water', 'Nigerian Standard for Drinking Water Quality and common poultry water guidelines.', [
            ['pH', null, 6.5, 8.5, false, null], ['Total dissolved solids', 'mg/L', null, 500, false, 'Birds tolerate up to about 1,000'], ['Total hardness', 'mg/L', null, 180, false, null],
            ['Nitrate', 'mg/L', null, 50, false, null], ['Iron', 'mg/L', null, 0.3, false, null], ['Sodium', 'mg/L', null, 50, false, 'Poultry guideline'],
            ['Total coliforms', 'cfu/100 ml', null, 10, false, null], ['E. coli', 'cfu/100 ml', null, 0, false, 'Must be none'],
        ]],
        ['Irrigation water', 'water', 'FAO guidelines: values above these need care with crops and drip lines.', [
            ['pH', null, 6.5, 8.4, false, null], ['Electrical conductivity', 'dS/m', null, 0.75, false, null], ['Sodium adsorption ratio (SAR)', null, null, 3, false, null],
            ['Chloride', 'mg/L', null, 140, false, null], ['Boron', 'mg/L', null, 0.7, false, null], ['Bicarbonate', 'mg/L', null, 90, false, 'Blocks drippers'],
        ]],
        ['Feed or ingredient analysis', 'feed', 'Compare with the feed\'s targets on the Feed page; aflatoxin limit for poultry feed.', [
            ['Moisture', '%', null, 13, false, 'Wetter feed and maize grow mould'], ['Crude protein', '%', null, null, false, null], ['Metabolisable energy', 'kcal/kg', null, null, false, null],
            ['Crude fibre', '%', null, 7, false, null], ['Calcium', '%', null, null, false, null], ['Available phosphorus', '%', null, null, false, null], ['Aflatoxin', 'µg/kg', null, 20, false, null],
        ]],
        ['Bird blood test (antibodies)', 'blood', 'Checks that vaccinations worked; your vet reads the results.', [
            ['Newcastle (HI titre)', 'log2', 5, null, false, 'Mean of the birds tested'], ['Newcastle uniformity (CV)', '%', null, 35, false, null],
            ['Gumboro (ELISA titre)', null, null, null, false, null], ['Mycoplasma', null, null, null, true, 'positive / negative'],
        ]],
        ['Post-mortem / disease investigation', 'post_mortem', 'Laboratory findings on dead or sick birds.', [
            ['Birds submitted', 'birds', null, null, false, null], ['Findings', null, null, null, true, null], ['Diagnosis', null, null, null, true, null],
            ['Organism found', null, null, null, true, null], ['Drugs that work (sensitivity)', null, null, null, true, null],
        ]],
    ];

    public function seedTemplates(): int
    {
        $n = 0;
        foreach (self::TEMPLATES as [$name, $kind, $notes, $params]) {
            if (LabTestType::where('name', $name)->exists()) {
                continue;
            }
            $t = LabTestType::create(['name' => $name, 'sample_kind' => $kind, 'notes' => $notes]);
            foreach ($params as $i => [$p, $unit, $min, $max, $text, $note]) {
                $t->parameters()->create(['name' => $p, 'unit' => $unit, 'min_ok' => $min, 'max_ok' => $max, 'is_text' => $text, 'sort' => $i, 'notes' => $note]);
            }
            $n++;
        }

        return $n;
    }

    public function createSample(array $d, User $user): LabSample
    {
        return DB::transaction(function () use ($d, $user) {
            $land = ! empty($d['land_unit_id']) ? LandUnit::find($d['land_unit_id']) : null;
            $s = LabSample::create($d + ['number' => Sequence::next('lab_samples', 'number', 'LAB', (int) substr($d['sampled_on'], 0, 4)),
                'area_m2' => $d['area_m2'] ?? $land?->area_m2, 'recorded_by' => $user->id]);
            $this->syncCost($s, $user);

            return $s;
        });
    }

    public function updateSample(LabSample $s, array $d, User $user): void
    {
        DB::transaction(function () use ($s, $d, $user) {
            $s->update($d);
            $this->syncCost($s->fresh(), $user);
        });
    }

    /** The lab fee as an expense (crops for land/season samples, poultry for flock/feed, general for water). */
    private function syncCost(LabSample $s, User $user): void
    {
        if ((float) $s->cost <= 0) {
            if ($s->expense_id) {
                $e = Expense::find($s->expense_id);
                $s->update(['expense_id' => null]);
                $e?->delete();
            }

            return;
        }
        $ent = $s->crop_season_id || $s->land_unit_id && $s->type->sample_kind === 'soil' ? 'crops' : ($s->flock_id || $s->feed_type_id ? 'poultry' : 'general');
        $e = Expense::find($s->expense_id) ?? new Expense(['created_by' => $user->id]);
        $e->fill(['enterprise' => $ent, 'crop_season_id' => $s->crop_season_id, 'flock_id' => $s->flock_id, 'expense_date' => ($s->sent_on ?? $s->sampled_on)->toDateString(),
            'category' => 'other', 'description' => 'Lab test ' . $s->number . ' – ' . $s->type->name, 'vendor' => $s->lab_name, 'amount' => $s->cost])->save();
        if ($s->expense_id !== $e->id) {
            $s->update(['expense_id' => $e->id]);
        }
    }

    /** Save results (parameter id => value), flag each against its range, store the lab's report file. */
    public function saveResults(LabSample $s, array $values, ?string $resultsOn, ?string $interpretation, ?UploadedFile $report): LabSample
    {
        return DB::transaction(function () use ($s, $values, $resultsOn, $interpretation, $report) {
            foreach ($s->type->parameters as $p) {
                $raw = $values[$p->id] ?? null;
                if ($raw === null || $raw === '') {
                    LabResult::where('lab_sample_id', $s->id)->where('lab_parameter_id', $p->id)->delete();
                    continue;
                }
                $num = ! $p->is_text && is_numeric($raw) ? (float) $raw : null;
                LabResult::updateOrCreate(['lab_sample_id' => $s->id, 'lab_parameter_id' => $p->id],
                    ['value' => $num, 'text_value' => $num === null ? (string) $raw : null, 'flag' => $p->flag($num)]);
            }
            $upd = ['results_on' => $resultsOn ?: ($s->results_on?->toDateString() ?? DiaryRecorder::today()), 'interpretation' => $interpretation];
            if ($report) {
                $upd['report_path'] = $report->store('lab-reports', 'local');
            }
            $s->update($upd);

            return $s->fresh('results.parameter');
        });
    }

    /** Earlier results of the same test for the same field/source/flock/feed, for trends. */
    public function history(LabSample $s): Collection
    {
        return LabSample::with('results')->where('lab_test_type_id', $s->lab_test_type_id)->whereNotNull('results_on')->where('id', '!=', $s->id)
            ->when($s->land_unit_id, fn ($q) => $q->where('land_unit_id', $s->land_unit_id))
            ->when($s->water_source_id, fn ($q) => $q->where('water_source_id', $s->water_source_id))
            ->when($s->flock_id, fn ($q) => $q->where('flock_id', $s->flock_id))
            ->when($s->feed_type_id, fn ($q) => $q->where('feed_type_id', $s->feed_type_id))
            ->orderByDesc('sampled_on')->limit(5)->get();
    }

    public function summary(): array
    {
        $today = Carbon::parse(DiaryRecorder::today());
        $waiting = LabSample::with('type')->whereNull('results_on')->orderBy('sampled_on')->get();
        // Latest result per test type and subject, with anything out of range
        $latest = LabSample::with('type', 'results.parameter', 'land', 'source', 'flock', 'feedType', 'season')->whereNotNull('results_on')->orderByDesc('sampled_on')->get()
            ->unique(fn ($s) => $s->lab_test_type_id . '|' . $s->land_unit_id . '|' . $s->water_source_id . '|' . $s->flock_id . '|' . $s->feed_type_id)->values();

        return [
            'waiting' => $waiting, 'late' => $waiting->filter(fn ($s) => ($s->sent_on ?? $s->sampled_on)->lt($today->copy()->subDays(14)))->values(),
            'latest' => $latest, 'out_of_range' => $latest->filter(fn ($s) => $s->results->whereIn('flag', ['low', 'high'])->isNotEmpty())->values(),
            'water_due' => \App\Models\WaterSource::where('active', true)->get()->filter(function ($src) use ($today) {
                $last = LabSample::where('water_source_id', $src->id)->max('sampled_on');

                return ! $last || Carbon::parse($last)->lt($today->copy()->subMonths(6));
            })->values(),
        ];
    }
}
