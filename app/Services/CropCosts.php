<?php

namespace App\Services;

use App\Models\CropSeason;
use App\Models\Expense;

/**
 * Costs of a crop season by variety: each variety's direct costs plus its share of the shared costs, split by the
 * season's one method (plant count, area, or manual percentages), so every naira lands on exactly one variety.
 */
class CropCosts
{
    public const METHODS = ['plants' => 'Plant count', 'area' => 'Area', 'use' => 'Measured use (manual %)', 'manual' => 'Manual %'];

    /** @return array<int, float> variety_id => fraction of shared costs */
    public function shares(CropSeason $season): array
    {
        $season->loadMissing('plots');
        $byVariety = $season->plots->groupBy('crop_variety_id');
        $method = $season->cost_allocation;
        if (in_array($method, ['manual', 'use'], true) && $season->manual_split) {
            $raw = collect($season->manual_split)->mapWithKeys(fn ($pct, $vid) => [(int) $vid => max(0, (float) $pct)])->only($byVariety->keys()->all());
        } elseif ($method === 'area') {
            $raw = $byVariety->map(fn ($g) => (float) $g->sum('area_m2'));
        } else {
            $raw = $byVariety->map(fn ($g) => (float) $g->sum('planted_stands'));
        }
        $sum = $raw->sum();

        return $sum > 0 ? $raw->map(fn ($v) => $v / $sum)->all() : $byVariety->map(fn () => 1 / max(1, $byVariety->count()))->all();
    }

    public function forSeason(CropSeason $season): array
    {
        $expenses = Expense::where('crop_season_id', $season->id)->get();
        $shared = (float) $expenses->whereNull('crop_variety_id')->sum('amount');
        $shares = $this->shares($season);
        $varieties = [];
        foreach ($shares as $vid => $fraction) {
            $direct = (float) $expenses->where('crop_variety_id', $vid)->sum('amount');
            $varieties[$vid] = ['direct' => round($direct, 2), 'shared' => round($shared * $fraction, 2), 'share_pct' => round($fraction * 100, 1),
                'total' => round($direct + $shared * $fraction, 2)];
        }
        // Rounding remainder goes to the largest share, so the split always adds back to the total
        $diff = round($expenses->sum('amount') - array_sum(array_column($varieties, 'total')), 2);
        if ($diff != 0 && $varieties) {
            $big = array_keys($shares, max($shares))[0];
            $varieties[$big]['shared'] = round($varieties[$big]['shared'] + $diff, 2);
            $varieties[$big]['total'] = round($varieties[$big]['total'] + $diff, 2);
        }

        return [
            'method' => $season->cost_allocation, 'method_label' => self::METHODS[$season->cost_allocation] ?? $season->cost_allocation,
            'manual_missing' => in_array($season->cost_allocation, ['manual', 'use'], true) && ! $season->manual_split,
            'total' => round((float) $expenses->sum('amount'), 2), 'shared' => round($shared, 2), 'varieties' => $varieties,
            'by_category' => $expenses->groupBy('category')->map(fn ($g) => round($g->sum('amount'), 2))->sortDesc()->all(),
        ];
    }
}
