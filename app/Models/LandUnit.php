<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use App\Support\Area;
use Illuminate\Database\Eloquent\Model;

/** A piece of land or a farm unit with its size: field, block, plot, greenhouse, poultry house, pen, pond, store... */
class LandUnit extends Model
{
    use BelongsToFarm;

    public const KINDS = [
        'field' => 'Field', 'block' => 'Block', 'plot' => 'Plot', 'greenhouse' => 'Greenhouse', 'nursery' => 'Nursery',
        'poultry_house' => 'Poultry house', 'pen' => 'Pen / paddock', 'pond' => 'Fish pond', 'store' => 'Store / building',
        'academy' => 'Academy plot', 'other' => 'Other',
    ];

    public const TENURES = ['owned' => 'Owned', 'leased' => 'Leased', 'shared' => 'Shared', 'other' => 'Other'];

    protected $fillable = ['farm_id', 'parent_id', 'name', 'code', 'kind', 'area_value', 'area_unit', 'area_m2', 'tenure', 'lease_ends',
        'status', 'location', 'latitude', 'longitude', 'notes'];

    protected $casts = ['area_value' => 'float', 'area_m2' => 'float', 'lease_ends' => 'date'];

    protected static function booted()
    {
        static::saving(fn (LandUnit $u) => $u->area_m2 = Area::toM2((float) $u->area_value, $u->area_unit));
    }

    public function parent()
    {
        return $this->belongsTo(LandUnit::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(LandUnit::class, 'parent_id')->orderBy('name');
    }

    public function seasons()
    {
        return $this->hasMany(CropSeason::class)->orderByDesc('transplant_date')->orderByDesc('sowing_date');
    }

    public function activeSeason(): ?CropSeason
    {
        return $this->seasons->firstWhere('closed', false);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }

    public function sizeLabel(): string
    {
        return Area::label((float) $this->area_value, $this->area_unit);
    }
}
