<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class Sop extends Model
{
    use BelongsToFarm;

    public const CATEGORIES = ['poultry' => 'Poultry', 'crops' => 'Crops', 'biosecurity' => 'Biosecurity', 'safety' => 'Safety', 'equipment' => 'Equipment', 'produce' => 'Produce & sales', 'other' => 'Other'];

    public const LANGUAGES = ['yo' => 'Yoruba', 'pcm' => 'Pidgin', 'ig' => 'Igbo', 'ha' => 'Hausa'];

    protected $fillable = ['farm_id', 'code', 'title', 'category', 'activity_types', 'high_risk', 'refresh_months', 'active'];

    protected $casts = ['activity_types' => 'array', 'high_risk' => 'boolean', 'active' => 'boolean', 'refresh_months' => 'integer'];

    public function versions()
    {
        return $this->hasMany(SopVersion::class)->orderByDesc('version');
    }

    /** The approved version in force (highest approved number). */
    public function current(): ?SopVersion
    {
        return $this->versions()->where('status', 'approved')->first();
    }

    public function training()
    {
        return $this->hasMany(TrainingRecord::class);
    }
}
