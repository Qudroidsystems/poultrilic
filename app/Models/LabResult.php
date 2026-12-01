<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LabResult extends Model
{
    protected $fillable = ['lab_sample_id', 'lab_parameter_id', 'value', 'text_value', 'flag'];

    protected $casts = ['value' => 'float'];

    public function parameter()
    {
        return $this->belongsTo(LabParameter::class, 'lab_parameter_id');
    }

    public function sample()
    {
        return $this->belongsTo(LabSample::class, 'lab_sample_id');
    }
}
