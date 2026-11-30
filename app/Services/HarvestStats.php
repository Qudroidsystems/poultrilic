<?php

namespace App\Services;

use App\Models\CropSeason;

/**
 * Harvest results by variety and by plot, the yield half of the trial's variety scorecard: kg by grade, marketable
 * kg, Grade A share, crate equivalents, kg per plant and per m², average fruit weight, and kg sold so far.
 */
class HarvestStats
{
    public function forSeason(CropSeason $season): array
    {
        $season->loadMissing('plots.variety', 'harvests', 'crop');
        $grades = $season->crop->gradeList();
        $crateKg = $season->crate_kg ?: $season->crop->crate_kg ?: 25;
        $sold = \App\Models\ProduceMovement::whereHas('lot', fn ($q) => $q->where('crop_season_id', $season->id))->where('type', 'sold')
            ->with('lot:id,crop_plot_id')->get()->groupBy(fn ($m) => $m->lot->crop_plot_id);

        $plotRows = $season->plots->map(function ($plot) use ($season, $grades, $crateKg, $sold) {
            $hs = $season->harvests->where('crop_plot_id', $plot->id);
            $byGrade = [];
            foreach ($grades as $g) {
                $byGrade[$g] = round($hs->sum(fn ($h) => (float) ($h->grade_kg[$g] ?? 0)), 3);
            }
            $soldKg = abs($sold->get($plot->id)?->sum('quantity') ?? 0);
            $revenue = $sold->get($plot->id)?->sum('amount') ?? 0;

            return $this->row($plot->label, [$plot], $hs, $byGrade, $crateKg, $soldKg, $revenue);
        });

        $varietyRows = $season->plots->groupBy('crop_variety_id')->map(function ($plots) use ($season, $grades, $crateKg, $sold) {
            $ids = $plots->pluck('id');
            $hs = $season->harvests->whereIn('crop_plot_id', $ids);
            $byGrade = [];
            foreach ($grades as $g) {
                $byGrade[$g] = round($hs->sum(fn ($h) => (float) ($h->grade_kg[$g] ?? 0)), 3);
            }
            $soldKg = $ids->sum(fn ($id) => abs($sold->get($id)?->sum('quantity') ?? 0));
            $revenue = $ids->sum(fn ($id) => $sold->get($id)?->sum('amount') ?? 0);

            return $this->row($plots->first()->variety?->name ?? '—', $plots->all(), $hs, $byGrade, $crateKg, $soldKg, $revenue);
        })->values();

        $allGrades = [];
        foreach ($grades as $g) {
            $allGrades[$g] = round($season->harvests->sum(fn ($h) => (float) ($h->grade_kg[$g] ?? 0)), 3);
        }
        $total = $this->row('All', $season->plots->all(), $season->harvests, $allGrades, $crateKg,
            abs($sold->flatten()->sum('quantity')), $sold->flatten()->sum('amount'));

        return ['grades' => $grades, 'crate_kg' => $crateKg, 'varieties' => $varietyRows, 'plots' => $plotRows, 'total' => $total,
            'picks' => $season->harvests->pluck('harvest_date')->map->toDateString()->unique()->count()];
    }

    private function row(string $label, array $plots, $harvests, array $byGrade, float $crateKg, float $soldKg, float $revenue): array
    {
        $plants = collect($plots)->sum(fn ($p) => $p->established_stands ?? $p->planted_stands);
        $area = collect($plots)->sum('area_m2');
        $marketable = (float) $harvests->sum('marketable_kg');
        $total = (float) $harvests->sum('total_kg');
        $aKey = collect(array_keys($byGrade))->first(fn ($g) => strtoupper($g) === 'A');
        $fruits = (int) $harvests->sum('sample_fruits');

        return [
            'label' => $label, 'plants' => $plants, 'area_m2' => $area, 'by_grade' => $byGrade,
            'total_kg' => $total, 'marketable_kg' => $marketable, 'reject_kg' => round($total - $marketable, 3),
            'grade_a_share' => $marketable > 0 && $aKey ? round($byGrade[$aKey] / $marketable * 100, 1) : null,
            'crates' => $crateKg > 0 ? round($marketable / $crateKg, 1) : null,
            'kg_per_plant' => $plants > 0 ? round($marketable / $plants, 3) : null,
            'kg_per_m2' => $area > 0 ? round($marketable / $area, 3) : null,
            'avg_fruit_g' => $fruits > 0 ? round($harvests->sum('sample_grams') / $fruits, 1) : null,
            'sold_kg' => round($soldKg, 3), 'revenue' => round($revenue, 2),
            'avg_price' => $soldKg > 0 ? round($revenue / $soldKg, 2) : null,
        ];
    }
}
