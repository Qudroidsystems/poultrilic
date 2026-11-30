<?php

namespace App\Support;

use App\Models\Crop;
use App\Models\CropProfileChange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Starter crop profiles the admin installs with one click and then edits freely.
 * Tomato comes from Prime Farm's Tomato Variety Trial plan (Cobra 26 F1, Diva F1, Platinum F1; drip, open field).
 * Weeks count from the reference date; week 0 is the nursery before transplanting.
 * Stage: [name, start_week, end_week, signs, watch_for]
 * Activity: [name, type, start_week, end_week, frequency, times_per_week, notes]
 */
class CropTemplates
{
    public const TEMPLATES = [
        'tomato' => [
            'crop' => ['name' => 'Tomato', 'family' => 'Solanaceae (tomato, pepper, garden egg)', 'icon' => 'ri-plant-line', 'color' => '#e2533d',
                'reference' => 'transplant', 'nursery_days_min' => 25, 'nursery_days_max' => 35, 'cycle_weeks' => 12, 'first_harvest_week' => 10,
                'crate_kg' => 25, 'grades' => ['A', 'B', 'C', 'Reject'],
                'notes' => 'Starter profile from the Tomato Variety Trial plan. Harvest usually continues beyond week 12 while plants keep yielding; extend the harvest stage if so.'],
            'stages' => [
                ['Nursery and hardening', 0, 0, 'Sown in labelled trays; hardened 5–7 days before transplanting', null],
                ['Establishment', 1, 2, 'Transplants standing and putting out new leaves', 'Sudden wilting (bacterial wilt), missing plants to replace'],
                ['Vegetative growth', 3, 3, 'Rapid leaf and stem growth', 'Whiteflies and virus symptoms, leaf mines (Tuta absoluta)'],
                ['Pre-flowering', 4, 4, 'Flower buds visible', 'Whiteflies, leaf spots on the lower canopy'],
                ['Flowering and fruit set', 5, 5, 'First open flowers; small fruits setting', 'Tuta absoluta, whiteflies/virus, early blight, late blight'],
                ['Fruit development', 6, 9, 'Fruits filling and enlarging', 'Fruit entry holes (Tuta), blights, fruit rots and cracking, root-knot galls'],
                ['Harvest', 10, 12, 'First fruits at harvest maturity', 'Fruit rots and cracking; check spray waiting periods (PHI) before every pick'],
            ],
            'activities' => [
                ['Sow nursery trays (25–35 days before transplanting)', 'nursery', 0, 0, 'once', null, 'Separate labelled trays per variety; clean, well-drained medium'],
                ['Harden seedlings (5–7 days)', 'nursery', 0, 0, 'daily', null, 'Gradually expose to field conditions'],
                ['Transplant and irrigate immediately', 'transplanting', 1, 1, 'once', null, 'Late afternoon where practical'],
                ['Gap-fill missing plants (within about 7 days)', 'gap_fill', 1, 1, 'once', null, 'Record replacements separately'],
                ['Drip irrigation', 'irrigation', 1, 12, 'daily', null, 'Same pressure and duration for every variety; record minutes and any leaks'],
                ['Fertigation to the weekly N-P-K target', 'fertigation', 1, 12, 'weekly', null, 'Targets are planning figures; set rates from soil and water tests. Keep calcium and phosphate/sulphate stocks apart'],
                ['Scouting for pests and diseases', 'scouting', 1, 12, 'times_week', 2, 'More often during high pest pressure and harvest; record by plot'],
                ['Weekly stand and flowering counts', 'other', 1, 12, 'weekly', null, 'Living, flowering, disease- and pest-affected plants per plot'],
                ['Harvest, grade and weigh by plot', 'harvest', 10, 12, 'times_week', 3, '2–3 picks a week; grades A, B, C and Reject; kg is the main measure'],
            ],
            'varieties' => [
                ['Cobra 26 F1', 'C26'],
                ['Diva F1', 'D'],
                ['Platinum F1', 'P'],
            ],
        ],
    ];

    public static function install(string $key, ?int $userId = null): Crop
    {
        $t = self::TEMPLATES[$key];

        return DB::transaction(function () use ($t, $userId) {
            $slug = Str::slug($t['crop']['name']);
            $n = 2;
            while (Crop::where('slug', $slug)->exists()) {
                $slug = Str::slug($t['crop']['name']) . '-' . $n++;
            }
            $crop = Crop::create($t['crop'] + ['slug' => $slug]);
            foreach ($t['stages'] as $i => [$name, $start, $end, $signs, $watch]) {
                $crop->stages()->create(['name' => $name, 'start_week' => $start, 'end_week' => $end, 'signs' => $signs, 'watch_for' => $watch, 'sort' => $i]);
            }
            foreach ($t['activities'] as $i => [$name, $type, $start, $end, $freq, $times, $notes]) {
                $crop->activities()->create(['name' => $name, 'activity_type' => $type, 'start_week' => $start, 'end_week' => $end,
                    'frequency' => $freq, 'times_per_week' => $times, 'notes' => $notes, 'sort' => $i]);
            }
            foreach ($t['varieties'] ?? [] as [$name, $code]) {
                $crop->varieties()->create(['name' => $name, 'code' => $code]);
            }
            CropProfileChange::create(['crop_id' => $crop->id, 'user_id' => $userId, 'source' => 'template', 'summary' => 'Created from the starter template.']);

            return $crop;
        });
    }
}
