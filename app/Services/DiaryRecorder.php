<?php

namespace App\Services;

use App\Models\CropPlot;
use App\Models\CropSeason;
use App\Models\DiaryChange;
use App\Models\DiaryEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Saves diary entries: fills the area from the plots or season when it is left blank, marks late entries,
 * flags entries that need the supervisor's review, replaces workers and inputs, stores photos, and keeps an
 * audit trail of every change to an entry after it was first saved.
 */
class DiaryRecorder
{
    public const AUDITED = ['entry_date', 'start_time', 'end_time', 'activity_type', 'title', 'crop_season_id', 'plot_ids', 'crop_activity_template_id',
        'land_unit_id', 'flock_id', 'livestock_unit_id', 'area_value', 'area_unit', 'quantity', 'quantity_unit', 'water_litres', 'notes', 'late_reason'];

    public static function today(): string
    {
        return now(config('poultrilic.timezone', 'Africa/Lagos'))->toDateString();
    }

    /**
     * @param array $data entry fields plus 'workers' => [[name, hours, units, user_id]], 'inputs' => [[item, quantity, unit, batch]]
     * @param UploadedFile[] $photos
     */
    public function save(array $data, ?DiaryEntry $entry, ?User $user, ?string $reason = null, array $photos = []): DiaryEntry
    {
        $workers = collect($data['workers'] ?? [])->filter(fn ($w) => filled($w['name'] ?? null))->values();
        $inputs = collect($data['inputs'] ?? [])->filter(fn ($i) => filled($i['item'] ?? null))->values();
        $fields = collect($data)->only((new DiaryEntry)->getFillable())->all();
        $fields['plot_ids'] = array_values(array_map('intval', $fields['plot_ids'] ?? [])) ?: null;

        // Work on a crop season: the season's land, and the plots' (or the whole season's) area if none was entered
        if (! empty($fields['crop_season_id'])) {
            $season = CropSeason::with('plots')->find($fields['crop_season_id']);
            $fields['land_unit_id'] = $fields['land_unit_id'] ?? $season?->land_unit_id;
            if (($fields['area_value'] ?? null) === null && $season) {
                $plots = $fields['plot_ids'] ? CropPlot::where('crop_season_id', $season->id)->whereIn('id', $fields['plot_ids'])->get() : $season->plots;
                if ($plots->sum('area_m2') > 0) {
                    $fields['area_value'] = round($plots->sum('area_m2'), 2);
                    $fields['area_unit'] = 'm2';
                }
            }
        }

        $today = self::today();
        $date = Carbon::parse($fields['entry_date'])->toDateString();
        $fields['is_late'] = $entry && $entry->entry_date->toDateString() === $date ? $entry->is_late : $date < $today;

        $flags = [];
        if (in_array($fields['activity_type'], DiaryEntry::AREA_TYPES, true) && empty($fields['area_value'])) {
            $flags[] = 'no_area';
        }
        if ($workers->isEmpty()) {
            $flags[] = 'no_workers';
        }
        if ($fields['is_late']) {
            $flags[] = 'late';
        }
        // Competency rule: high-risk work (spraying, vaccinating, treating) only by staff trained on the SOP
        if ($problems = app(SopBook::class)->competencyProblems($fields['activity_type'], $workers->pluck('name'), $date)) {
            if (SopBook::rule() === 2) {
                throw \Illuminate\Validation\ValidationException::withMessages(['workers' => implode(' ', $problems)]);
            }
            $flags[] = 'untrained';
        }
        $fields['review_flags'] = $flags ?: null;

        return DB::transaction(function () use ($fields, $entry, $user, $reason, $workers, $inputs, $photos) {
            if ($entry) {
                $before = $this->snapshot($entry->load('workers', 'inputs'));
                $entry->update($fields);
            } else {
                $entry = DiaryEntry::create($fields + ['recorded_by' => $user?->id]);
                $before = null;
            }

            $entry->workers()->delete();
            foreach ($workers as $w) {
                $entry->workers()->create(['name' => $w['name'], 'hours' => $w['hours'] ?? null, 'units' => $w['units'] ?? null, 'user_id' => $w['user_id'] ?? null,
                    'worker_id' => $w['worker_id'] ?? \App\Models\Worker::byName($w['name'])?->id]);
            }
            $entry->inputs()->delete();
            foreach ($inputs as $i) {
                $entry->inputs()->create(['item' => $i['item'], 'quantity' => $i['quantity'] ?? null, 'unit' => $i['unit'] ?? null, 'batch' => $i['batch'] ?? null]);
            }
            foreach ($photos as $photo) {
                $entry->photos()->create(['path' => $photo->store('diary', 'public')]);
            }

            if ($before !== null) {
                $after = $this->snapshot($entry->fresh(['workers', 'inputs']));
                $changes = [];
                foreach ($after as $k => $v) {
                    if (($before[$k] ?? null) != $v) {
                        $changes[$k] = [$before[$k] ?? null, $v];
                    }
                }
                if ($changes || $photos) {
                    DiaryChange::create(['diary_entry_id' => $entry->id, 'entry_date' => $entry->entry_date, 'user_id' => $user?->id, 'action' => 'updated',
                        'changes' => $changes + ($photos ? ['photos' => [null, count($photos) . ' added']] : []), 'reason' => $reason]);
                }
            }

            return $entry;
        });
    }

    public function delete(DiaryEntry $entry, ?User $user, ?string $reason = null): void
    {
        DiaryChange::create(['diary_entry_id' => $entry->id, 'entry_date' => $entry->entry_date, 'user_id' => $user?->id, 'action' => 'deleted',
            'changes' => $this->snapshot($entry->load('workers', 'inputs')), 'reason' => $reason]);
        $entry->delete();
    }

    private function snapshot(DiaryEntry $e): array
    {
        $out = [];
        foreach (self::AUDITED as $k) {
            $v = $e->{$k};
            $out[$k] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_array($v) ? implode(',', $v) : $v);
        }
        $out['workers'] = $e->workers->map(fn ($w) => trim($w->name . ' ' . ($w->hours !== null ? $w->hours . 'h' : '') . ' ' . ($w->units !== null ? $w->units . ' units' : '')))->implode('; ');
        $out['inputs'] = $e->inputs->map(fn ($i) => trim($i->item . ' ' . $i->quantity . ' ' . $i->unit . ' ' . $i->batch))->implode('; ');

        return $out;
    }
}
