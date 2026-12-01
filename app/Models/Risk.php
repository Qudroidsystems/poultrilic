<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class Risk extends Model
{
    use BelongsToFarm;

    public const CATEGORIES = ['disease' => 'Disease', 'theft' => 'Theft and losses', 'weather' => 'Weather and climate', 'market' => 'Prices and market', 'finance' => 'Money and credit',
        'people' => 'Staff and safety', 'equipment' => 'Equipment and power', 'supply' => 'Feed and supplies', 'compliance' => 'Permits and law', 'other' => 'Other'];

    public const STARTERS = [
        ['Newcastle disease or bird flu outbreak', 'disease', 2, 5, 'Vaccination calendar, visitor rule, footbaths, dead-bird disposal', 'Keep vet on call; review biosecurity monthly'],
        ['Feed price rise or shortage', 'supply', 4, 4, 'Market price tracker; two feed suppliers', 'Buy maize ahead in harvest season; consider own mixing'],
        ['Egg theft by staff or outsiders', 'theft', 3, 3, 'Daily egg-store counts; losses register', 'Lock egg store; count at shift change'],
        ['Long power cuts (water, light, cold store)', 'equipment', 4, 3, 'Generator with service plan; fuel drums', 'Keep 3 days of fuel; solar for water pump'],
        ['Heat stress in birds', 'weather', 3, 4, 'Ventilation, cool water', 'Weather alerts; fogging plan for hot afternoons'],
        ['Buyer does not pay', 'finance', 3, 3, 'Credit limits and payment terms on customers', 'Chase overdue invoices weekly'],
        ['Spray accident or chemical exposure', 'people', 2, 4, 'Competency rule; PPE; spray SOP', 'Refresher training yearly'],
    ];

    protected $fillable = ['farm_id', 'title', 'category', 'likelihood', 'impact', 'owner', 'controls', 'actions', 'review_on', 'status', 'insurance_policy_id'];

    protected $casts = ['review_on' => 'date', 'likelihood' => 'integer', 'impact' => 'integer'];

    public function score(): int
    {
        return $this->likelihood * $this->impact;
    }

    public function band(): string
    {
        $s = $this->score();

        return $s >= 15 ? 'high' : ($s >= 8 ? 'medium' : 'low');
    }

    public function policy()
    {
        return $this->belongsTo(InsurancePolicy::class, 'insurance_policy_id');
    }
}
