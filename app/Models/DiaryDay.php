<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

/** A diary day approved by the supervisor. Approved days are locked. */
class DiaryDay extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'day', 'approved_by', 'approved_at', 'notes'];

    protected $casts = ['day' => 'date', 'approved_at' => 'datetime'];

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public static function isLocked($date): bool
    {
        return static::where('farm_id', Farm::currentId())->whereDate('day', \Carbon\Carbon::parse($date)->toDateString())->whereNotNull('approved_at')->exists();
    }
}
