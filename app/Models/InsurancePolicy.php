<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class InsurancePolicy extends Model
{
    use BelongsToFarm;

    public const COVERS = ['livestock' => 'Livestock / birds', 'crop' => 'Crops', 'property' => 'Fire and property', 'equipment' => 'Equipment / machinery', 'vehicle' => 'Vehicles',
        'liability' => 'Public / product liability', 'staff' => 'Staff (group life, accident)', 'other' => 'Other'];

    protected $fillable = ['farm_id', 'insurer', 'policy_number', 'cover', 'covers', 'sum_insured', 'premium', 'premium_paid_on', 'premium_expense_id', 'starts_on', 'ends_on',
        'broker', 'contact', 'document_path', 'notes'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'premium_paid_on' => 'date', 'sum_insured' => 'float', 'premium' => 'float'];

    public function claims()
    {
        return $this->hasMany(InsuranceClaim::class);
    }

    public function label(): string
    {
        return $this->insurer . ' · ' . (self::COVERS[$this->cover] ?? $this->cover) . ($this->policy_number ? ' · ' . $this->policy_number : '');
    }
}
