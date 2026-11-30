<?php

namespace App\Services;

use App\Models\CropHarvest;
use App\Models\CropPlot;
use App\Models\CropSeason;
use App\Models\ProduceProduct;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Records a harvest session: for each plot, kg per grade. Each plot-pick becomes a crop_harvest row and one produce
 * lot per grade; the whole session is one diary entry (with its workers and area), and the season's first harvest
 * date is set if this is the first pick.
 */
class HarvestRecorder
{
    public function __construct(private ProduceLedger $ledger, private DiaryRecorder $diary)
    {
    }

    public static function isReject(string $grade): bool
    {
        return in_array(strtolower(trim($grade)), ['reject', 'rejects', 'rejected', 'cull'], true);
    }

    /**
     * @param array<int, array{plot_id:int, grades:array<string,float>, crates?:float, sample_fruits?:int, sample_grams?:float}> $rows
     * @return CropHarvest[]
     */
    public function record(CropSeason $season, string $date, array $rows, array $workers, ?string $notes, ?User $user, ?int $storageUnitId = null, ?string $lateReason = null, ?string $phiReason = null): array
    {
        $season->loadMissing('crop', 'plots.variety');
        $product = ProduceProduct::forCrop($season->crop);
        $crateKg = $season->crate_kg ?: $season->crop->crate_kg;
        $rows = array_values(array_filter($rows, fn ($r) => array_sum(array_map('floatval', $r['grades'] ?? [])) > 0));
        if (! $rows) {
            return [];
        }

        // Plots still inside a spray's pre-harvest interval: the pick can be recorded (it happened), but only with a reason,
        // and its produce goes on hold so it cannot be sold until a manager releases it or it is destroyed.
        $blocks = app(SprayRegister::class)->blocks($season, array_map(fn ($r) => (int) $r['plot_id'], $rows), $date);
        if ($blocks->isNotEmpty() && blank($phiReason)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['phi_reason' => 'Harvest is not allowed yet on ' . $blocks->map(fn ($b, $pid) => $season->plots->firstWhere('id', $pid)?->label
                . ' (' . $b['spray']->item->name . ' on ' . $b['spray']->applied_on->format('j M') . ', wait until ' . \Carbon\Carbon::parse($b['allowed_from'])->format('j M') . ')')->implode(', ')
                . '. If it was picked anyway, say why; the produce will be held and cannot be sold.']);
        }

        return DB::transaction(function () use ($season, $date, $rows, $workers, $notes, $user, $product, $crateKg, $storageUnitId, $lateReason, $blocks, $phiReason) {
            $plotIds = array_map(fn ($r) => (int) $r['plot_id'], $rows);
            $total = array_sum(array_map(fn ($r) => array_sum(array_map('floatval', $r['grades'])), $rows));
            $template = $season->crop->activities()->where('activity_type', 'harvest')->first();
            $entry = $this->diary->save([
                'entry_date' => $date, 'activity_type' => 'harvest', 'title' => 'Harvest: ' . count($rows) . ' plot' . (count($rows) > 1 ? 's' : ''),
                'crop_season_id' => $season->id, 'plot_ids' => $plotIds, 'crop_activity_template_id' => $template?->id,
                'quantity' => round($total, 3), 'quantity_unit' => 'kg', 'notes' => $notes, 'workers' => $workers, 'late_reason' => $lateReason,
            ], null, $user);

            $harvests = [];
            foreach ($rows as $r) {
                $plot = $season->plots->firstWhere('id', (int) $r['plot_id']) ?? CropPlot::where('crop_season_id', $season->id)->findOrFail($r['plot_id']);
                $grades = array_filter(array_map(fn ($v) => round((float) $v, 3), $r['grades']), fn ($v) => $v > 0);
                $marketable = array_sum(array_filter($grades, fn ($kg, $g) => ! self::isReject($g), ARRAY_FILTER_USE_BOTH));
                $harvest = CropHarvest::create([
                    'crop_season_id' => $season->id, 'crop_plot_id' => $plot->id, 'harvest_date' => $date, 'grade_kg' => $grades,
                    'total_kg' => array_sum($grades), 'marketable_kg' => $marketable,
                    'crates' => isset($r['crates']) && $r['crates'] !== '' ? (float) $r['crates'] : null, 'crate_net_kg' => $crateKg,
                    'sample_fruits' => ($r['sample_fruits'] ?? '') !== '' ? (int) $r['sample_fruits'] : null,
                    'sample_grams' => ($r['sample_grams'] ?? '') !== '' ? (float) $r['sample_grams'] : null,
                    'diary_entry_id' => $entry->id, 'created_by' => $user?->id, 'phi_reason' => $blocks->has($plot->id) ? $phiReason : null,
                ]);
                $hold = $blocks->get($plot->id);
                foreach ($grades as $grade => $kg) {
                    $lot = $this->ledger->createLot($product, ['grade' => $grade, 'produced_on' => $date, 'crop_season_id' => $season->id, 'crop_plot_id' => $plot->id,
                        'crop_harvest_id' => $harvest->id, 'storage_unit_id' => $storageUnitId], $kg, $user?->id, $plot->label);
                    if ($hold) {
                        $days = \Carbon\Carbon::parse($hold['spray']->applied_on)->diffInDays(\Carbon\Carbon::parse($date));
                        $lot->update(['on_hold' => true, 'hold_reason' => sprintf('Picked %d day%s after %s (%s); the label says wait %d days. %s',
                            $days, $days === 1 ? '' : 's', $hold['spray']->item->name, $hold['spray']->number, $hold['spray']->phi_days, $phiReason)]);
                    }
                }
                $harvests[] = $harvest;
            }

            if (! $season->actual_first_harvest || $season->actual_first_harvest->toDateString() > $date) {
                $season->update(['actual_first_harvest' => $date]);
            }

            return $harvests;
        });
    }
}
