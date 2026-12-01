<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class Worker extends Model
{
    use BelongsToFarm;

    public const KINDS = ['permanent' => 'Permanent staff', 'casual' => 'Casual (daily)', 'contract' => 'Contract / gang', 'student' => 'Student / trainee'];

    protected $guarded = ['id'];

    protected $casts = ['started_on' => 'date', 'left_on' => 'date', 'active' => 'boolean'];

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
