<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VaccinationProgrammeItem extends Model
{
    public const ROUTES = ['water' => 'Drinking water', 'eye' => 'Eye / nose drop', 'injection' => 'Injection', 'wing_web' => 'Wing web', 'spray' => 'Spray', 'beak' => 'Beak dip', 'feed' => 'In feed', 'oral' => 'Oral'];

    protected $fillable = ['vaccination_programme_id', 'age_days', 'vaccine', 'store_item_id', 'route', 'repeat_every_days', 'notes'];

    protected $casts = ['age_days' => 'integer', 'repeat_every_days' => 'integer'];

    public function programme()
    {
        return $this->belongsTo(VaccinationProgramme::class, 'vaccination_programme_id');
    }

    public function item()
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    public function ageLabel(): string
    {
        return $this->age_days >= 21 && $this->age_days % 7 === 0 ? 'week ' . intdiv($this->age_days, 7) : 'day ' . $this->age_days;
    }
}
