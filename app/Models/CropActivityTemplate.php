<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CropActivityTemplate extends Model
{
    public const TYPES = [
        'scouting' => 'Scouting', 'fertigation' => 'Fertigation', 'irrigation' => 'Irrigation', 'spraying' => 'Spraying',
        'weeding' => 'Weeding', 'gap_fill' => 'Gap-filling', 'staking' => 'Staking', 'pruning' => 'Pruning',
        'nursery' => 'Nursery work', 'transplanting' => 'Transplanting', 'harvest' => 'Harvest', 'other' => 'Other',
    ];

    public const FREQUENCIES = ['once' => 'Once', 'daily' => 'Daily', 'weekly' => 'Weekly', 'times_week' => 'Times a week'];

    protected $fillable = ['crop_id', 'name', 'activity_type', 'start_week', 'end_week', 'frequency', 'times_per_week', 'who', 'notes', 'sort'];

    protected $casts = ['start_week' => 'integer', 'end_week' => 'integer', 'times_per_week' => 'integer'];

    public function frequencyLabel(): string
    {
        return match ($this->frequency) {
            'once' => 'once',
            'daily' => 'daily',
            'times_week' => ($this->times_per_week ?: 2) . '× a week',
            default => 'weekly',
        };
    }
}
