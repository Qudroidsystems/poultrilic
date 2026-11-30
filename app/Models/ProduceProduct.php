<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Something the farm produces and sells: tomatoes, eggs, birds, fish, manure… */
class ProduceProduct extends Model
{
    use BelongsToFarm;

    public const CATEGORIES = ['crop' => 'Crop', 'eggs' => 'Eggs', 'livestock' => 'Livestock', 'fish' => 'Fish', 'byproduct' => 'By-product', 'processed' => 'Processed'];

    public const UNITS = ['kg' => 'kg', 'pieces' => 'pieces', 'crates' => 'crates', 'birds' => 'birds', 'head' => 'head', 'bags' => 'bags', 'litres' => 'litres'];

    protected $fillable = ['farm_id', 'name', 'code', 'category', 'unit', 'grades', 'crop_id', 'shelf_life_days', 'default_price', 'active'];

    protected $casts = ['grades' => 'array', 'active' => 'boolean', 'default_price' => 'float', 'shelf_life_days' => 'integer'];

    public function lots()
    {
        return $this->hasMany(ProduceLot::class);
    }

    public function crop()
    {
        return $this->belongsTo(Crop::class);
    }

    public function gradeList(): array
    {
        return $this->grades ?: [];
    }

    /** The product a crop's harvests go into; created the first time that crop is harvested. */
    public static function forCrop(Crop $crop): self
    {
        return static::firstOrCreate(['crop_id' => $crop->id], [
            'name' => Str::plural($crop->name), 'code' => strtoupper(Str::substr(preg_replace('/[^A-Za-z]/', '', $crop->name), 0, 3)) ?: 'CRP',
            'category' => 'crop', 'unit' => 'kg', 'grades' => $crop->gradeList(), 'active' => true,
        ]);
    }
}
