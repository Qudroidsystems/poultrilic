<?php

namespace App\Services;

use App\Models\Crop;
use App\Models\CropProfileChange;
use App\Models\CropSeason;
use App\Models\CropStage;
use App\Models\CropVariety;

/**
 * Suggested crop-profile timings, from seed-packet days to maturity and from the farm's own seasons
 * (actual first harvest and the stages staff confirmed in the field). Nothing changes until the admin accepts.
 */
class CropProfileSuggester
{
    public function __construct(private CropCalendar $calendar)
    {
    }

    /** @return array<int, array{key:string,label:string,current:mixed,suggested:int,reason:string}> */
    public function suggestions(Crop $crop): array
    {
        $crop->loadMissing('stages', 'varieties');
        $out = [];

        foreach ($crop->varieties as $v) {
            if ($v->days_to_maturity && ! $v->first_harvest_week) {
                $week = intdiv($v->days_to_maturity, 7) + 1;
                $out[] = ['key' => "variety.{$v->id}.first_harvest_week", 'label' => "{$v->name}: first harvest week", 'current' => $crop->first_harvest_week,
                    'suggested' => $week, 'reason' => "From the seed packet's {$v->days_to_maturity} days to maturity (counted from {$crop->referenceLabel()})."];
            }
        }

        $seasons = CropSeason::with('crop', 'observations')->where('crop_id', $crop->id)->get();

        $weeks = $seasons->map(function (CropSeason $s) {
            [$ref] = $this->calendar->referenceDate($s);

            return $ref && $s->actual_first_harvest ? $this->calendar->weekOn($ref, $s->sowing_date, $s->actual_first_harvest) : null;
        })->filter()->values();
        if ($weeks->isNotEmpty()) {
            $avg = (int) round($weeks->avg());
            if ($avg !== $crop->first_harvest_week) {
                $out[] = ['key' => 'crop.first_harvest_week', 'label' => 'First harvest week', 'current' => $crop->first_harvest_week, 'suggested' => $avg,
                    'reason' => 'Average actual first harvest on this farm: ' . $this->seasonsText($weeks->count()) . '.'];
            }
        }

        foreach ($crop->stages as $stage) {
            if ($stage->start_week <= 0) {
                continue;
            }
            $obs = $seasons->flatMap(function (CropSeason $s) use ($stage) {
                [$ref] = $this->calendar->referenceDate($s);
                $first = $s->observations->where('crop_stage_id', $stage->id)->min('observed_on');

                return $ref && $first ? [$this->calendar->weekOn($ref, $s->sowing_date, \Carbon\Carbon::parse($first))] : [];
            })->filter();
            if ($obs->isNotEmpty()) {
                $avg = (int) round($obs->avg());
                if ($avg !== $stage->start_week) {
                    $out[] = ['key' => "stage.{$stage->id}.start_week", 'label' => "{$stage->name}: starts in week", 'current' => $stage->start_week, 'suggested' => $avg,
                        'reason' => 'When staff confirmed this stage in the field: ' . $this->seasonsText($obs->count()) . '.'];
                }
            }
        }

        return $out;
    }

    private function seasonsText(int $n): string
    {
        return $n === 1 ? 'based on 1 season only, so treat it with care' : "based on {$n} seasons";
    }

    public function accept(Crop $crop, string $key, ?int $userId): ?string
    {
        $s = collect($this->suggestions($crop))->firstWhere('key', $key);
        if (! $s) {
            return null;
        }
        $parts = explode('.', $key);
        if ($parts[0] === 'crop') {
            $crop->update(['first_harvest_week' => $s['suggested']]);
        } elseif ($parts[0] === 'variety') {
            CropVariety::where('crop_id', $crop->id)->findOrFail($parts[1])->update(['first_harvest_week' => $s['suggested']]);
        } elseif ($parts[0] === 'stage') {
            $stage = CropStage::where('crop_id', $crop->id)->findOrFail($parts[1]);
            $length = $stage->end_week - $stage->start_week;
            $stage->update(['start_week' => $s['suggested'], 'end_week' => $s['suggested'] + $length]);
        }
        $summary = "Accepted suggestion: {$s['label']} " . ($s['current'] ?? '—') . " → {$s['suggested']}. {$s['reason']}";
        CropProfileChange::create(['crop_id' => $crop->id, 'user_id' => $userId, 'source' => 'suggestion', 'summary' => $summary]);

        return $summary;
    }
}
