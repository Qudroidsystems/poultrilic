<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class PayRun extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'number', 'period_from', 'period_to', 'status', 'approved_by', 'approved_at', 'deductions_remitted_on', 'remittance_expense_id', 'notes', 'created_by'];

    protected $casts = ['period_from' => 'date', 'period_to' => 'date', 'approved_at' => 'datetime', 'deductions_remitted_on' => 'date'];

    public function lines()
    {
        return $this->hasMany(PayRunLine::class)->with('worker');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
