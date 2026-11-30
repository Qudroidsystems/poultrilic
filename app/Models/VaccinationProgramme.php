<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class VaccinationProgramme extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'name', 'flock_type', 'notes', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function items()
    {
        return $this->hasMany(VaccinationProgrammeItem::class)->orderBy('age_days')->orderBy('id');
    }

    public function flocks()
    {
        return $this->hasMany(Flock::class);
    }
}
