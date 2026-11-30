<?php

namespace App\Services;

use App\Models\CropPlot;
use App\Models\CropSeason;
use App\Models\ProduceLot;
use App\Models\SprayApplication;
use App\Models\StoreItem;
use App\Models\User;
use App\Support\Sequence;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crop-protection records. A spray is checked against the product label (dose per hectare, applications per
 * season), taken out of the input store (and charged to the season), written into the daily diary, and sets the
 * date harvest may start again (PHI) and when people may go back in (REI).
 */
class SprayRegister
{
    /** Measuring tolerance on the label rate (knapsack calibration is rarely better than this). */
    public const OVER_TOLERANCE = 0.10;

    public function __construct(private InputStore $store, private DiaryRecorder $diary)
    {
    }

    /**
     * @param array $data applied_on, start_time, end_time, store_item_id, plot_ids[], target, method, product_quantity, water_litres,
     *                    operator_name, ppe[], wind, rain_expected, temperature_c, notes, late_reason
     */
    public function record(CropSeason $season, array $data, User $user): SprayApplication
    {
        $item = StoreItem::findOrFail($data['store_item_id']);
        $plots = CropPlot::where('crop_season_id', $season->id)->whereIn('id', (array) ($data['plot_ids'] ?? []))->get();
        if ($plots->isEmpty()) {
            throw ValidationException::withMessages(['plot_ids' => 'Tick the plots that were sprayed.']);
        }
        $date = Carbon::parse($data['applied_on'])->toDateString();
        $qty = round((float) $data['product_quantity'], 3);
        $area = round($plots->sum('area_m2'), 2);
        if ($area <= 0) {
            throw ValidationException::withMessages(['plot_ids' => 'The plots ticked have no area recorded. Enter plot sizes on the season first.']);
        }
        $ha = $area / 10000;
        $rate = round($qty / $ha, 3);
        $flags = [];

        // The label is the law: no more than the label rate, no more applications than allowed.
        if ($item->label_rate_per_ha) {
            if ($rate > $item->label_rate_per_ha * (1 + self::OVER_TOLERANCE)) {
                $max = $item->label_rate_per_ha * $ha;
                throw ValidationException::withMessages(['product_quantity' => sprintf(
                    'That is %s %s per hectare; the label allows %s. For %s the most is %s %s. Spraying above the label rate is not allowed.',
                    $this->q($rate), $item->unit, $this->q($item->label_rate_per_ha), \App\Support\Area::summary($area), $this->q($max), $item->unit)]);
            }
            if ($rate < $item->label_rate_per_ha * 0.5) {
                $flags[] = 'under_label';
            }
        } else {
            $flags[] = 'no_label_rate';
        }
        if ($item->max_applications) {
            $done = SprayApplication::where('crop_season_id', $season->id)->where('store_item_id', $item->id)->count();
            if ($done >= $item->max_applications) {
                throw ValidationException::withMessages(['store_item_id' => "{$item->name} has already been used {$done} times this season; the label allows {$item->max_applications}. Use a product with a different active ingredient."]);
            }
        }
        if (($data['wind'] ?? null) === 'strong') {
            throw ValidationException::withMessages(['wind' => 'Do not spray in strong or gusty wind: the spray drifts onto people, water and other crops. Wait for a calm time (early morning or evening).']);
        }
        if (! empty($data['rain_expected'])) {
            $flags[] = 'rain_expected';
        }
        $ppe = array_values(array_intersect((array) ($data['ppe'] ?? []), array_keys(SprayApplication::PPE)));
        if (array_diff(['gloves', 'mask', 'boots', 'overall'], $ppe)) {
            $flags[] = 'missing_ppe';
        }

        return DB::transaction(function () use ($season, $data, $user, $item, $plots, $date, $qty, $area, $rate, $flags, $ppe) {
            $number = Sequence::next('spray_applications', 'number', 'SPR', (int) substr($date, 0, 4));
            $expense = $this->store->issue($item, $qty, $date, ['enterprise' => 'crops', 'crop_season_id' => $season->id, 'area_m2' => $area,
                'issued_to' => $data['operator_name'], 'reason' => 'Spray ' . $number . ($data['target'] ?? null ? ' for ' . $data['target'] : '')], $user);
            $phi = (int) ($item->withdrawal_days ?? 0);
            $end = $data['end_time'] ?? $data['start_time'] ?? '18:00';
            $spray = SprayApplication::create([
                'number' => $number, 'crop_season_id' => $season->id, 'applied_on' => $date, 'start_time' => $data['start_time'] ?? null, 'end_time' => $data['end_time'] ?? null,
                'store_item_id' => $item->id, 'target' => $data['target'] ?? null, 'method' => $data['method'] ?? 'knapsack', 'product_quantity' => $qty,
                'water_litres' => $data['water_litres'] ?? null, 'area_m2' => $area, 'rate_per_ha' => $rate, 'label_rate_per_ha' => $item->label_rate_per_ha,
                'phi_days' => $phi, 'rei_hours' => $item->rei_hours, 'harvest_allowed_from' => Carbon::parse($date)->addDays($phi)->toDateString(),
                'reentry_after' => $item->rei_hours ? Carbon::parse($date . ' ' . $end, config('poultrilic.timezone', 'Africa/Lagos'))->addHours($item->rei_hours)->setTimezone(config('app.timezone')) : null,
                'operator_name' => $data['operator_name'], 'ppe' => $ppe, 'wind' => $data['wind'] ?? null, 'rain_expected' => ! empty($data['rain_expected']),
                'temperature_c' => $data['temperature_c'] ?? null, 'flags' => $flags ?: null, 'expense_id' => $expense->id, 'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            $spray->plots()->sync($plots->pluck('id'));
            $batch = \App\Models\StoreMovement::where('expense_id', $expense->id)->with('batch')->get()->pluck('batch.batch_no')->filter()->unique()->implode(', ');
            $entry = $this->diary->save([
                'entry_date' => $date, 'start_time' => $data['start_time'] ?? null, 'end_time' => $data['end_time'] ?? null, 'activity_type' => 'spraying',
                'title' => 'Sprayed ' . $item->name . ($data['target'] ?? null ? ' for ' . $data['target'] : '') . ' (' . $number . ')',
                'crop_season_id' => $season->id, 'plot_ids' => $plots->pluck('id')->all(), 'water_litres' => $data['water_litres'] ?? null,
                'quantity' => $qty, 'quantity_unit' => $item->unit,
                'notes' => trim(($phi ? "No harvest before {$spray->harvest_allowed_from->format('j M')} (PHI {$phi} days). " : '') . ($spray->reentry_after ? 'Keep out until ' . $spray->reentry_after->timezone(config('poultrilic.timezone'))->format('j M H:i') . '. ' : '') . ($data['notes'] ?? '')),
                'workers' => [['name' => $data['operator_name']]], 'inputs' => [['item' => $item->name, 'quantity' => $qty, 'unit' => $item->unit, 'batch' => $batch ?: null]],
                'late_reason' => $data['late_reason'] ?? null,
            ], null, $user);
            $spray->update(['diary_entry_id' => $entry->id]);

            return $spray->fresh(['plots', 'item']);
        });
    }

    /**
     * Sprays whose waiting period stops harvest from these plots on a date.
     *
     * @return Collection<int, array{spray: SprayApplication, allowed_from: string}> keyed by plot id (the latest-ending spray per plot)
     */
    public function blocks(CropSeason $season, array $plotIds, string $date): Collection
    {
        $out = collect();
        $sprays = SprayApplication::with('item', 'plots')->where('crop_season_id', $season->id)
            ->whereDate('applied_on', '<=', $date)->whereDate('harvest_allowed_from', '>', $date)->get();
        foreach ($sprays as $s) {
            foreach ($s->plots as $p) {
                if (in_array($p->id, $plotIds) && (! $out->has($p->id) || $out[$p->id]['allowed_from'] < $s->harvest_allowed_from->toDateString())) {
                    $out[$p->id] = ['spray' => $s, 'allowed_from' => $s->harvest_allowed_from->toDateString()];
                }
            }
        }

        return $out;
    }

    /** Per plot of a season: harvest allowed from, and re-entry time, for sprays still in force. */
    public function status(CropSeason $season, ?string $today = null): Collection
    {
        $today = $today ?? DiaryRecorder::today();
        $now = now();

        return $season->plots->mapWithKeys(function ($p) use ($season, $today, $now) {
            $sprays = SprayApplication::with('item')->where('crop_season_id', $season->id)
                ->whereHas('plots', fn ($q) => $q->where('crop_plots.id', $p->id))
                ->where(fn ($q) => $q->whereDate('harvest_allowed_from', '>', $today)->orWhere('reentry_after', '>', $now))->get();

            return [$p->id => [
                'plot' => $p,
                'phi' => $sprays->filter(fn ($s) => $s->phiActive($today))->sortByDesc('harvest_allowed_from')->first(),
                'rei' => $sprays->filter(fn ($s) => $s->reentry_after && $s->reentry_after->gt($now))->sortByDesc('reentry_after')->first(),
            ]];
        })->filter(fn ($r) => $r['phi'] || $r['rei']);
    }

    /** Release a held lot (e.g. a residue test passed), or keep it held. */
    public function release(ProduceLot $lot, string $note, User $user): void
    {
        if (! $lot->on_hold) {
            throw ValidationException::withMessages(['release_note' => 'This lot is not on hold.']);
        }
        $lot->update(['on_hold' => false, 'hold_released_by' => $user->id, 'hold_released_at' => now(), 'release_note' => $note]);
    }

    private function q($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    }
}
