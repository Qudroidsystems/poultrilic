<?php

namespace App\Services;

use App\Models\CropActivityTemplate;
use App\Models\CropPlot;
use App\Models\CropSeason;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Where a crop season stands on a given day: week number, growth stage, expected harvest, activities due and the
 * planned-vs-actual stage timeline. Week 1 is the first seven days after the reference date (transplanting or
 * sowing, per crop profile); week 0 is the nursery before transplanting.
 */
class CropCalendar
{
    public function referenceDate(CropSeason $season): array
    {
        $crop = $season->crop;
        if ($crop->reference === 'sowing') {
            return [$season->sowing_date, false];
        }
        if ($season->transplant_date) {
            return [$season->transplant_date, false];
        }
        if ($season->sowing_date && ($crop->nursery_days_min || $crop->nursery_days_max)) {
            $days = (int) round((($crop->nursery_days_min ?: $crop->nursery_days_max) + ($crop->nursery_days_max ?: $crop->nursery_days_min)) / 2);

            return [$season->sowing_date->copy()->addDays($days), true];   // expected transplant date
        }

        return [null, false];
    }

    /** Week number on a date (0 = nursery, null = not started), given the reference date. */
    public function weekOn(?CarbonInterface $ref, ?CarbonInterface $sowing, CarbonInterface $on): ?int
    {
        if (! $ref) {
            return $sowing && $on->gte($sowing) ? 0 : null;
        }
        $days = (int) $ref->copy()->startOfDay()->diffInDays($on->copy()->startOfDay(), false);
        if ($days >= 0) {
            return intdiv($days, 7) + 1;
        }

        return $sowing && $on->gte($sowing) ? 0 : null;
    }

    public function firstHarvestWeek(CropSeason $season, ?CropPlot $plot = null): ?int
    {
        $variety = $plot?->variety;
        if ($variety) {
            if ($variety->first_harvest_week) {
                return $variety->first_harvest_week;
            }
        }

        return $season->crop->first_harvest_week;
    }

    public function weekStart(CarbonInterface $ref, int $week): Carbon
    {
        return Carbon::parse($ref)->addDays(max(0, $week - 1) * 7);
    }

    public function status(CropSeason $season, ?\DateTimeInterface $on = null): array
    {
        $season->loadMissing('crop.stages', 'crop.activities', 'observations.stage');
        $crop = $season->crop;
        $on = Carbon::parse($on ?? now())->startOfDay();
        [$ref, $estimated] = $this->referenceDate($season);
        $week = $this->weekOn($ref, $season->sowing_date, $on);
        $cycle = max(1, (int) $crop->cycle_weeks, (int) $crop->stages->max('end_week'));
        $fhw = $this->firstHarvestWeek($season);

        $expectedHarvest = $ref && $fhw ? $this->weekStart($ref, $fhw) : null;
        $harvestFrom = $ref && $crop->first_harvest_week_min ? $this->weekStart($ref, $crop->first_harvest_week_min) : $expectedHarvest;
        $harvestTo = $ref && $crop->first_harvest_week_max ? $this->weekStart($ref, $crop->first_harvest_week_max)->addDays(6) : $expectedHarvest?->copy()->addDays(6);

        $stage = $week === null ? null : $crop->stages->first(fn ($s) => $week >= $s->start_week && $week <= $s->end_week)
            ?? ($week === 0 ? $crop->stages->first(fn ($s) => $s->start_week <= 0) : null);
        $next = $week === null ? $crop->stages->first() : $crop->stages->first(fn ($s) => $s->start_week > $week);

        $phase = match (true) {
            $season->closed => 'closed',
            $week === null => 'planned',
            $week === 0 => 'nursery',
            $season->actual_first_harvest !== null || ($fhw && $week >= $fhw) => 'harvesting',
            default => 'growing',
        };

        $observed = $season->observations->groupBy('crop_stage_id')->map(fn ($g) => $g->min('observed_on'));
        $timeline = $crop->stages->map(function ($s) use ($ref, $season, $week, $observed) {
            $from = $s->start_week <= 0 ? $season->sowing_date : ($ref ? $this->weekStart($ref, $s->start_week) : null);
            $to = $s->end_week <= 0 ? ($ref ? Carbon::parse($ref)->subDay() : null) : ($ref ? $this->weekStart($ref, $s->end_week)->addDays(6) : null);
            $state = $week === null ? 'upcoming' : ($week > $s->end_week ? 'done' : ($week >= $s->start_week ? 'current' : 'upcoming'));

            return ['stage' => $s, 'from' => $from, 'to' => $to, 'state' => $state, 'observed' => $observed[$s->id] ?? null];
        })->all();

        return [
            'reference' => $ref, 'reference_estimated' => $estimated, 'reference_label' => $crop->referenceLabel(),
            'week' => $week, 'cycle_weeks' => $cycle,
            'progress' => $week === null ? 0 : (int) min(100, round(max(0, $week) / $cycle * 100)),
            'stage' => $stage, 'next_stage' => $next,
            'next_stage_on' => $next && $ref ? $this->weekStart($ref, max(1, $next->start_week)) : null,
            'phase' => $phase,
            'first_harvest_week' => $fhw,
            'expected_harvest' => $expectedHarvest, 'harvest_from' => $harvestFrom, 'harvest_to' => $harvestTo,
            'days_to_harvest' => $expectedHarvest && $phase !== 'harvesting' && $phase !== 'closed' ? max(0, (int) $on->diffInDays($expectedHarvest, false)) : null,
            'due' => $week === null || $season->closed ? collect() : $this->activitiesFor($crop->activities, $week),
            'timeline' => $timeline,
            'starts_in_days' => $week === null && ($season->sowing_date ?? $ref) ? max(0, (int) $on->diffInDays($season->sowing_date ?? $ref, false)) : null,
        ];
    }

    /** Activity templates that apply in a week. */
    public function activitiesFor($activities, int $week)
    {
        return collect($activities)->filter(fn (CropActivityTemplate $a) => $week >= $a->start_week && $week <= $a->end_week)->values();
    }

    /** "Week 5 of 12 · Flowering and fruit set" */
    public function headline(array $status): string
    {
        return match (true) {
            $status['phase'] === 'closed' => 'Closed',
            $status['week'] === null => 'Not started' . ($status['starts_in_days'] !== null ? ' · starts in ' . $status['starts_in_days'] . ' days' : ''),
            $status['week'] === 0 => 'Nursery' . ($status['stage'] ? ' · ' . $status['stage']->name : ''),
            default => 'Week ' . $status['week'] . ' of ' . $status['cycle_weeks'] . ($status['stage'] ? ' · ' . $status['stage']->name : ' · beyond the profile'),
        };
    }
}
