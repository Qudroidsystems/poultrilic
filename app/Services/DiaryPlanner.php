<?php

namespace App\Services;

use App\Models\CropActivityTemplate;
use App\Models\CropSeason;
use App\Models\DiaryEntry;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * The day's planned work: for every running crop season, the profile's activities due in its current week, and how
 * many times each has been recorded in the diary that week (2 of 2 scouting rounds done, weekly fertigation not yet...).
 */
class DiaryPlanner
{
    public function __construct(private CropCalendar $calendar)
    {
    }

    /** How many times an activity is expected in one week. */
    public static function required(CropActivityTemplate $a): int
    {
        return match ($a->frequency) {
            'daily' => 7,
            'times_week' => max(1, (int) ($a->times_per_week ?: 2)),
            default => 1,
        };
    }

    /** [from, to] of the season's week containing $on. */
    public function weekRange(CropSeason $season, int $week, CarbonInterface $on): array
    {
        [$ref] = $this->calendar->referenceDate($season);
        if ($week === 0 || ! $ref) {
            return [($season->sowing_date ?? $on)->copy()->startOfDay(), $ref ? Carbon::parse($ref)->subDay() : $on->copy()];
        }
        $from = $this->calendar->weekStart($ref, $week);

        return [$from, $from->copy()->addDays(6)];
    }

    /** @return array<int, array{season:CropSeason, status:array, items:array}> */
    public function forDay($date): array
    {
        $on = Carbon::parse($date)->startOfDay();
        $out = [];
        foreach (CropSeason::with(['crop.stages', 'crop.activities', 'observations', 'plots'])->where('closed', false)->get() as $season) {
            $plan = $this->forSeason($season, $on);
            if ($plan['items']) {
                $out[] = $plan;
            }
        }

        return $out;
    }

    public function forSeason(CropSeason $season, CarbonInterface $on): array
    {
        $status = $this->calendar->status($season, $on);
        if ($status['week'] === null || $season->closed) {
            return ['season' => $season, 'status' => $status, 'items' => []];
        }
        [$from, $to] = $this->weekRange($season, $status['week'], $on);
        $entries = DiaryEntry::where('crop_season_id', $season->id)->whereNotNull('crop_activity_template_id')
            ->whereDate('entry_date', '>=', $from->toDateString())->whereDate('entry_date', '<=', $to->toDateString())->get(['id', 'entry_date', 'crop_activity_template_id']);

        $items = [];
        foreach ($status['due'] as $a) {
            $mine = $entries->where('crop_activity_template_id', $a->id);
            $dates = $mine->map(fn ($e) => $e->entry_date->toDateString())->unique();
            $required = self::required($a);
            $items[] = ['activity' => $a, 'required' => $required, 'done' => $dates->count(),
                'done_today' => $dates->contains($on->toDateString()), 'complete' => $dates->count() >= $required];
        }

        return ['season' => $season, 'status' => $status, 'items' => $items, 'from' => $from, 'to' => $to];
    }
}
