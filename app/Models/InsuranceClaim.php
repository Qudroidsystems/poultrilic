<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class InsuranceClaim extends Model
{
    use BelongsToFarm;

    public const STATUSES = ['draft' => 'Being prepared', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected', 'paid' => 'Paid'];

    protected $fillable = ['farm_id', 'number', 'insurance_policy_id', 'incident_on', 'loss_event_id', 'flock_id', 'crop_season_id', 'description', 'amount_claimed', 'submitted_on',
        'status', 'amount_paid', 'paid_on', 'paid_into_account_id', 'reference', 'notes', 'created_by'];

    protected $casts = ['incident_on' => 'date', 'submitted_on' => 'date', 'paid_on' => 'date', 'amount_claimed' => 'float', 'amount_paid' => 'float'];

    public function policy()
    {
        return $this->belongsTo(InsurancePolicy::class, 'insurance_policy_id');
    }

    public function loss()
    {
        return $this->belongsTo(LossEvent::class, 'loss_event_id');
    }

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function season()
    {
        return $this->belongsTo(CropSeason::class, 'crop_season_id');
    }
}
