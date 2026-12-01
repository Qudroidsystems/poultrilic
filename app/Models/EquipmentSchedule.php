<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EquipmentSchedule extends Model
{
    protected $fillable = ['equipment_id', 'task', 'every_days', 'every_meter', 'last_done_on', 'last_done_meter', 'notes', 'active'];

    protected $casts = ['last_done_on' => 'date', 'every_meter' => 'float', 'last_done_meter' => 'float', 'every_days' => 'integer', 'active' => 'boolean'];

    public function equipment()
    {
        return $this->belongsTo(Equipment::class);
    }
}
