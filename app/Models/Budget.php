<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'name', 'year', 'status', 'notes', 'approved_by'];

    public function lines()
    {
        return $this->hasMany(BudgetLine::class);
    }
}
