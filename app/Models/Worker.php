<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class Worker extends Model
{
    use BelongsToFarm;

    public const KINDS = ['permanent' => 'Permanent staff', 'casual' => 'Casual (daily)', 'contract' => 'Contract / gang', 'student' => 'Student / trainee'];

    public const PAY_TYPES = ['monthly' => 'Monthly salary', 'daily' => 'Daily rate (by attendance)', 'piece' => 'By the task (work tickets)', 'none' => 'Not paid through payroll'];

    public const PAY_METHODS = ['cash' => 'Cash', 'transfer' => 'Bank transfer', 'mobile_money' => 'Mobile money'];

    protected $guarded = ['id'];

    protected $casts = ['started_on' => 'date', 'left_on' => 'date', 'active' => 'boolean', 'monthly_salary' => 'float', 'daily_rate' => 'float',
        'paye_monthly' => 'float', 'pension_pct' => 'float', 'other_deduction' => 'float'];

    protected static function booted(): void
    {
        static::creating(fn (Worker $w) => $w->card_token ??= \Illuminate\Support\Str::random(24));
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function tickets()
    {
        return $this->hasMany(WorkTicket::class);
    }

    public function advances()
    {
        return $this->hasMany(WorkerAdvance::class);
    }

    public function outstandingAdvances(): float
    {
        return round((float) $this->advances()->selectRaw('sum(amount - deducted) as o')->value('o'), 2);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function training()
    {
        return $this->hasMany(TrainingRecord::class)->orderByDesc('trained_on');
    }

    /** Find a worker by the name written on a record (case and spacing ignored). */
    public static function byName(?string $name): ?self
    {
        $n = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $name)));

        return $n === '' ? null : static::all()->first(fn ($w) => mb_strtolower(trim(preg_replace('/\s+/', ' ', $w->name))) === $n);
    }
}
