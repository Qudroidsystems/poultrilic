<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EquipmentDepreciation extends Model
{
    protected $fillable = ['equipment_id', 'month_end', 'amount'];

    protected $casts = ['month_end' => 'date', 'amount' => 'float'];

    public function equipment()
    {
        return $this->belongsTo(Equipment::class);
    }
}
