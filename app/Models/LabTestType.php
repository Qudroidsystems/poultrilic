<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class LabTestType extends Model
{
    use BelongsToFarm;

    public const KINDS = ['soil' => 'Soil', 'water' => 'Water', 'feed' => 'Feed / ingredient', 'leaf' => 'Plant tissue / leaf', 'blood' => 'Bird blood (antibodies)',
        'post_mortem' => 'Post-mortem / disease', 'produce' => 'Produce (residues, quality)', 'other' => 'Other'];

    protected $fillable = ['farm_id', 'name', 'sample_kind', 'notes', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function parameters()
    {
        return $this->hasMany(LabParameter::class)->orderBy('sort')->orderBy('id');
    }

    public function samples()
    {
        return $this->hasMany(LabSample::class);
    }
}
