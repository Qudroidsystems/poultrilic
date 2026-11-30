<?php

namespace App\Support;

use App\Models\FeedFormula;
use App\Models\FeedIngredient;
use App\Models\FeedType;

/**
 * Starting points for feed management: the usual feed types with typical nutrient targets, common Nigerian feed
 * ingredients with typical nutrient values, and one example layer formula. All are typical book values, not
 * analyses of the farm's own ingredients: check them with a feed nutritionist and change them to match.
 */
class FeedStarter
{
    // name, stage, CP min, CP max, ME min, ME max, Ca min, Ca max, avP min, g/bird/day
    public const TYPES = [
        ['Chick mash', 'chick', 18, 20, 2800, 2900, 0.9, 1.1, 0.45, null],
        ['Grower mash', 'grower', 15, 16, 2600, 2750, 0.9, 1.1, 0.40, null],
        ['Layer mash', 'layer', 16, 17.5, 2600, 2750, 3.5, 4.2, 0.35, 115],
        ['Broiler starter', 'broiler_starter', 22, 23, 2950, 3100, 0.9, 1.05, 0.45, null],
        ['Broiler finisher', 'broiler_finisher', 19, 20, 3100, 3200, 0.8, 0.95, 0.40, null],
    ];

    // name, CP %, ME kcal/kg, Ca %, avP %, lysine %, methionine %, usual max %
    public const INGREDIENTS = [
        ['Maize', 9.0, 3300, 0.02, 0.08, 0.26, 0.18, 65],
        ['Soybean meal (44%)', 44.0, 2230, 0.29, 0.27, 2.69, 0.62, 30],
        ['Groundnut cake', 45.0, 2640, 0.15, 0.20, 1.50, 0.50, 15],
        ['Wheat offal', 15.0, 1800, 0.12, 0.30, 0.60, 0.20, 25],
        ['Palm kernel cake', 18.0, 1800, 0.30, 0.20, 0.60, 0.30, 15],
        ['Brewers dried grains', 25.0, 2000, 0.30, 0.40, 0.90, 0.40, 15],
        ['Fish meal (65%)', 65.0, 2800, 5.00, 3.00, 4.90, 1.80, 5],
        ['Bone meal', 0, 0, 30.00, 13.00, 0, 0, 3],
        ['Limestone / oyster shell', 0, 0, 38.00, 0, 0, 0, 10],
        ['Salt', 0, 0, 0, 0, 0, 0, 0.4],
        ['Vitamin-mineral premix', 0, 0, 0, 0, 0, 0, 0.5],
        ['L-Lysine', 0, 0, 0, 0, 78.00, 0, 0.5],
        ['DL-Methionine', 0, 0, 0, 0, 0, 99.00, 0.5],
    ];

    /** Example layer mash, kg per tonne (about 16% protein, 2,600 kcal, 4% calcium with typical values). */
    public const LAYER_FORMULA = [
        'Maize' => 591.5, 'Soybean meal (44%)' => 120, 'Groundnut cake' => 60, 'Wheat offal' => 60, 'Palm kernel cake' => 30, 'Fish meal (65%)' => 20,
        'Bone meal' => 20, 'Limestone / oyster shell' => 90, 'Salt' => 3, 'Vitamin-mineral premix' => 2.5, 'L-Lysine' => 1.5, 'DL-Methionine' => 1.5,
    ];

    public static function seed(): array
    {
        $made = ['types' => 0, 'ingredients' => 0, 'formula' => false];
        foreach (self::TYPES as [$name, $stage, $cp1, $cp2, $me1, $me2, $ca1, $ca2, $p, $g]) {
            if (! FeedType::where('name', $name)->exists()) {
                FeedType::create(['name' => $name, 'stage' => $stage, 'target_cp_min' => $cp1, 'target_cp_max' => $cp2, 'target_me_min' => $me1, 'target_me_max' => $me2,
                    'target_ca_min' => $ca1, 'target_ca_max' => $ca2, 'target_avp_min' => $p, 'target_g_bird_day' => $g, 'notes' => 'Typical targets – check with your nutritionist and breed guide']);
                $made['types']++;
            }
        }
        foreach (self::INGREDIENTS as [$name, $cp, $me, $ca, $avp, $lys, $met, $max]) {
            if (! FeedIngredient::where('name', $name)->exists()) {
                FeedIngredient::create(['name' => $name, 'cp_pct' => $cp, 'me_kcal' => $me, 'ca_pct' => $ca, 'avp_pct' => $avp, 'lys_pct' => $lys, 'met_pct' => $met, 'max_pct' => $max,
                    'notes' => 'Typical book values – a lab analysis of your own supply is better']);
                $made['ingredients']++;
            }
        }
        $layer = FeedType::where('stage', 'layer')->first();
        if ($layer && ! FeedFormula::where('name', 'Layer mash – example')->exists()) {
            $f = FeedFormula::create(['name' => 'Layer mash – example', 'feed_type_id' => $layer->id, 'notes' => 'An example to start from; adjust to your ingredients, prices and nutritionist\'s advice.']);
            foreach (self::LAYER_FORMULA as $ing => $kg) {
                $f->lines()->create(['feed_ingredient_id' => FeedIngredient::where('name', $ing)->value('id'), 'kg_per_tonne' => $kg]);
            }
            $made['formula'] = true;
        }

        return $made;
    }
}
