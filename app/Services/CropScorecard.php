<?php

namespace App\Services;

use App\Models\CropPlotCount;
use App\Models\CropSeason;
use App\Models\ProduceMovement;
use App\Support\FarmSettings;

/**
 * The variety scorecard of the trial plan: yield, quality, pest and disease pressure, revenue, cost and profit for each
 * variety, ranked by net profit per established plant and per m², with checks that one block or one sale is not
 * deciding the winner.
 */
class CropScorecard
{
    public function __construct(private HarvestStats $harvest, private CropCosts $costs)
    {
    }

    public function forSeason(CropSeason $season): array
    {
        $season->loadMissing('plots.variety', 'crop');
        $h = $this->harvest->forSeason($season);
        $c = $this->costs->forSeason($season);
        $counts = CropPlotCount::where('crop_season_id', $season->id)->get();
        $sales = ProduceMovement::with('lot:id,crop_plot_id')->where('type', 'sold')
            ->whereHas('lot', fn ($q) => $q->where('crop_season_id', $season->id))->get();
        $blockPct = (float) FarmSettings::get('scorecard_block_share');
        $salePct = (float) FarmSettings::get('scorecard_sale_share');

        $rows = [];
        foreach ($season->plots->groupBy('crop_variety_id') as $vid => $plots) {
            $variety = $plots->first()->variety;
            $hv = $h['varieties']->firstWhere('label', $variety?->name ?? '—');
            $established = $plots->every(fn ($p) => $p->established_stands !== null) ? (int) $plots->sum('established_stands') : null;
            $plants = $established ?? (int) $plots->sum('planted_stands');
            $area = (float) $plots->sum('area_m2');
            $cost = $c['varieties'][$vid]['total'] ?? 0.0;
            $revenue = (float) ($hv['revenue'] ?? 0);
            $profit = $revenue - $cost;
            $marketable = (float) ($hv['marketable_kg'] ?? 0);

            $vc = $counts->whereIn('crop_plot_id', $plots->pluck('id'));
            $assessed = (int) $vc->sum('assessed');

            $flags = [];
            if ($marketable > 0 && $plots->count() > 1) {
                $top = $h['plots']->whereIn('label', $plots->pluck('label'))->sortByDesc('marketable_kg')->first();
                $share = $top ? $top['marketable_kg'] / $marketable * 100 : 0;
                if ($share > $blockPct) {
                    $flags[] = "{$top['label']} gives " . round($share) . "% of {$variety?->name}'s marketable kg";
                }
            }
            $vSales = $sales->filter(fn ($m) => $plots->pluck('id')->contains($m->lot?->crop_plot_id));
            if ($revenue > 0 && $vSales->count() > 1) {
                $biggest = (float) $vSales->max('amount');
                if ($biggest / $revenue * 100 > $salePct) {
                    $flags[] = 'one sale of ₦' . number_format($biggest) . ' is ' . round($biggest / $revenue * 100) . '% of its revenue';
                }
            }

            $rows[] = [
                'variety' => $variety, 'name' => $variety?->name ?? '—', 'plants' => $plants, 'established_entered' => $established !== null,
                'area_m2' => $area, 'harvest' => $hv,
                'revenue' => round($revenue, 2), 'cost' => round($cost, 2), 'direct' => $c['varieties'][$vid]['direct'] ?? 0, 'shared' => $c['varieties'][$vid]['shared'] ?? 0,
                'profit' => round($profit, 2),
                'profit_per_plant' => $plants > 0 ? round($profit / $plants, 2) : null,
                'profit_per_m2' => $area > 0 ? round($profit / $area, 2) : null,
                'cost_per_kg' => $marketable > 0 ? round($cost / $marketable, 2) : null,
                'break_even' => $marketable > 0 ? round($cost / $marketable, 2) : null,
                'disease_pct' => $assessed > 0 ? round($vc->sum('diseased') / $assessed * 100, 1) : null,
                'pest_pct' => $assessed > 0 ? round($vc->sum('pest_affected') / $assessed * 100, 1) : null,
                'flags' => $flags,
            ];
        }

        $ranked = collect($rows)->filter(fn ($r) => $r['profit_per_plant'] !== null && ($r['revenue'] > 0 || $r['cost'] > 0))->sortByDesc('profit_per_plant')->values();
        $byM2 = collect($rows)->filter(fn ($r) => $r['profit_per_m2'] !== null && ($r['revenue'] > 0 || $r['cost'] > 0))->sortByDesc('profit_per_m2')->values();

        return [
            'rows' => collect($rows)->sortByDesc(fn ($r) => $r['profit_per_plant'] ?? -INF)->values(),
            'leader_per_plant' => $ranked->first()['name'] ?? null,
            'leader_per_m2' => $byM2->first()['name'] ?? null,
            'costs' => $c, 'harvest' => $h,
            'totals' => ['revenue' => round(collect($rows)->sum('revenue'), 2), 'cost' => $c['total'], 'profit' => round(collect($rows)->sum('revenue') - $c['total'], 2)],
            'missing' => array_values(array_filter([
                collect($rows)->contains(fn ($r) => ! $r['established_entered']) ? 'Established stands are not entered for every plot, so per-plant figures use planted stands.' : null,
                $c['manual_missing'] ? 'The season splits shared costs by manual percentages, but none are set; plant count is used for now.' : null,
                $c['total'] == 0 ? 'No costs recorded yet, so profit equals revenue.' : null,
            ])),
        ];
    }
}
