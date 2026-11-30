<?php

namespace App\Services;

use App\Models\CropPlot;
use App\Models\CropSeason;
use App\Models\CropVariety;
use Illuminate\Support\Facades\DB;

/**
 * Creates the plots of a season: each variety's plants split evenly across the replicate blocks
 * (Diva F1 350 over 4 blocks = 88, 87, 88, 87), labelled C26-B1 … P-B4, with the variety strip order
 * randomised inside each block and each plot's area worked out from the spacing.
 */
class CropSeasonBuilder
{
    /** @param array<int, array{variety_id:int, plants:int}> $allocations */
    public function build(CropSeason $season, array $allocations, int $blocks, bool $randomise = true, ?int $seed = null): void
    {
        $blocks = max(1, $blocks);
        $varieties = CropVariety::whereIn('id', array_column($allocations, 'variety_id'))->get()->keyBy('id');
        $perPlant = ($season->row_spacing_m ?: 0) * ($season->plant_spacing_m ?: 0);

        DB::transaction(function () use ($season, $allocations, $blocks, $randomise, $seed, $varieties, $perPlant) {
            $season->update(['blocks' => $blocks]);
            mt_srand($seed ?? random_int(1, PHP_INT_MAX));
            for ($b = 1; $b <= $blocks; $b++) {
                $order = array_keys($allocations);
                if ($randomise && count($order) > 1) {
                    shuffle($order);
                }
                foreach ($order as $position => $i) {
                    $alloc = $allocations[$i];
                    $v = $varieties[$alloc['variety_id']] ?? null;
                    if (! $v) {
                        continue;
                    }
                    $plants = self::split((int) $alloc['plants'], $blocks)[$b - 1];
                    CropPlot::create([
                        'crop_season_id' => $season->id, 'crop_variety_id' => $v->id, 'block_no' => $b, 'strip_order' => $position + 1,
                        'label' => $v->labelCode() . '-B' . $b, 'planted_stands' => $plants,
                        'area_value' => round($plants * $perPlant, 2), 'area_unit' => 'm2',
                    ]);
                }
            }
            mt_srand();
        });
    }

    /** Split a count across blocks as evenly as possible, extra plants going to blocks 1, 3, … first. */
    public static function split(int $total, int $blocks): array
    {
        $base = intdiv($total, $blocks);
        $extra = $total - $base * $blocks;
        $out = array_fill(0, $blocks, $base);
        $order = array_merge(range(0, $blocks - 1, 2), $blocks > 1 ? range(1, $blocks - 1, 2) : []);
        foreach (array_slice($order, 0, $extra) as $i) {
            $out[$i]++;
        }

        return $out;
    }
}
