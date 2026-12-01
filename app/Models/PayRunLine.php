<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayRunLine extends Model
{
    protected $fillable = ['pay_run_id', 'worker_id', 'days_worked', 'salary', 'day_pay', 'ticket_pay', 'bonus', 'bonus_note', 'gross', 'advances', 'paye', 'pension',
        'other_deductions', 'net', 'split', 'advance_ids', 'method', 'reference', 'paid', 'paid_on', 'signed', 'expense_ids'];

    protected $casts = ['split' => 'array', 'advance_ids' => 'array', 'expense_ids' => 'array', 'paid' => 'boolean', 'signed' => 'boolean', 'paid_on' => 'date',
        'days_worked' => 'float', 'salary' => 'float', 'day_pay' => 'float', 'ticket_pay' => 'float', 'bonus' => 'float', 'gross' => 'float', 'advances' => 'float',
        'paye' => 'float', 'pension' => 'float', 'other_deductions' => 'float', 'net' => 'float'];

    public function run()
    {
        return $this->belongsTo(PayRun::class, 'pay_run_id');
    }

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }
}
