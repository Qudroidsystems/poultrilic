<?php

namespace App\Support;

use App\Models\VaccinationProgramme;

/**
 * Starter vaccination programmes, as commonly used in Nigeria. They are a starting point only: vaccines, strains,
 * routes and timing depend on the hatchery's advice, local disease pressure and the vet. Edit them before use.
 */
class VaccinationTemplates
{
    public const PROGRAMMES = [
        'layer' => [
            'name' => 'Layers – starter programme (check with your vet)',
            'flock_type' => 'layer',
            'notes' => 'A common Nigerian layer schedule to start from. Confirm every vaccine, strain and age with your vet and the hatchery; adjust for local outbreaks.',
            'items' => [
                [1, "Marek's disease", 'injection', null, 'Usually given at the hatchery – record it from the chick certificate'],
                [7, 'Newcastle disease (Lasota or HB1)', 'eye', null, null],
                [12, 'Gumboro (IBD), intermediate strain', 'water', null, null],
                [21, 'Newcastle disease (Lasota) booster', 'water', null, null],
                [26, 'Gumboro (IBD) booster', 'water', null, null],
                [42, 'Fowl pox', 'wing_web', null, 'Check for a "take" (small scab) 7–10 days later'],
                [56, 'Newcastle disease (Komarov / Lasota)', 'injection', null, null],
                [70, 'Fowl typhoid', 'injection', null, 'Where advised by the vet'],
                [112, 'Newcastle disease (Komarov) before lay', 'injection', null, null],
                [119, 'Egg drop syndrome (EDS)', 'injection', null, 'Before the first egg'],
                [140, 'Newcastle disease (Lasota) in lay', 'water', 56, 'Repeat about every 8 weeks while in lay'],
            ],
        ],
        'broiler' => [
            'name' => 'Broilers – starter programme (check with your vet)',
            'flock_type' => 'broiler',
            'notes' => 'A common broiler schedule to start from. Confirm with your vet and the hatchery.',
            'items' => [
                [1, "Marek's disease", 'injection', null, 'Usually at the hatchery'],
                [7, 'Newcastle disease (Lasota or HB1)', 'eye', null, null],
                [12, 'Gumboro (IBD), intermediate strain', 'water', null, null],
                [21, 'Newcastle disease (Lasota) booster', 'water', null, null],
                [24, 'Gumboro (IBD) booster', 'water', null, null],
            ],
        ],
    ];

    public static function create(string $key): VaccinationProgramme
    {
        $t = self::PROGRAMMES[$key];
        $p = VaccinationProgramme::create(['name' => $t['name'], 'flock_type' => $t['flock_type'], 'notes' => $t['notes']]);
        foreach ($t['items'] as [$age, $vaccine, $route, $repeat, $notes]) {
            $p->items()->create(['age_days' => $age, 'vaccine' => $vaccine, 'route' => $route, 'repeat_every_days' => $repeat, 'notes' => $notes]);
        }

        return $p;
    }
}
