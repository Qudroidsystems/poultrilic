<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

/** One crop-protection application: what, where, how much against the label, who, and when it is safe to harvest and re-enter. */
class SprayApplication extends Model
{
    use BelongsToFarm;

    public const METHODS = ['knapsack' => 'Knapsack sprayer', 'motorised' => 'Motorised / boom sprayer', 'drip' => 'Through the drip (chemigation)', 'drench' => 'Soil drench', 'spot' => 'Spot treatment'];

    public const PPE = ['gloves' => 'Gloves', 'mask' => 'Mask / respirator', 'goggles' => 'Goggles', 'overall' => 'Overall / long sleeves', 'boots' => 'Boots'];

    public const WIND = ['calm' => 'Calm', 'light' => 'Light breeze', 'strong' => 'Strong / gusty'];

    public const FLAGS = [
        'under_label' => 'Less than half the label rate (may not work, builds resistance)',
        'rain_expected' => 'Rain was expected (may wash off)',
        'missing_ppe' => 'Operator did not wear full protective gear',
        'no_label_rate' => 'No label rate on the product record to check the dose against',
    ];

    protected $fillable = ['farm_id', 'number', 'crop_season_id', 'applied_on', 'start_time', 'end_time', 'store_item_id', 'target', 'method', 'product_quantity',
        'water_litres', 'area_m2', 'rate_per_ha', 'label_rate_per_ha', 'phi_days', 'rei_hours', 'harvest_allowed_from', 'reentry_after', 'operator_name', 'ppe',
        'wind', 'rain_expected', 'temperature_c', 'flags', 'diary_entry_id', 'expense_id', 'notes', 'created_by'];

    protected $casts = ['applied_on' => 'date', 'harvest_allowed_from' => 'date', 'reentry_after' => 'datetime', 'ppe' => 'array', 'flags' => 'array',
        'rain_expected' => 'boolean', 'product_quantity' => 'float', 'water_litres' => 'float', 'area_m2' => 'float', 'rate_per_ha' => 'float',
        'label_rate_per_ha' => 'float', 'temperature_c' => 'float', 'phi_days' => 'integer', 'rei_hours' => 'integer'];

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }

    public function item()
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    public function plots()
    {
        return $this->belongsToMany(CropPlot::class, 'spray_application_plots')->orderBy('block_no')->orderBy('strip_order');
    }

    public function diaryEntry()
    {
        return $this->belongsTo(DiaryEntry::class);
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** True while harvest from its plots is not allowed. */
    public function phiActive($on = null): bool
    {
        return \Carbon\Carbon::parse($on ?? today())->toDateString() < $this->harvest_allowed_from->toDateString();
    }

    public function daysLeft($on = null): int
    {
        return max(0, (int) \Carbon\Carbon::parse($on ?? today())->startOfDay()->diffInDays($this->harvest_allowed_from, false));
    }
}
