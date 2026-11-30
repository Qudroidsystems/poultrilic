<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class JournalEntry extends Model
{
    use BelongsToFarm;

    protected $fillable = ['farm_id', 'number', 'entry_date', 'description', 'source_key', 'source_url', 'is_adjustment', 'reverses_id', 'created_by'];

    protected $casts = ['entry_date' => 'date', 'is_adjustment' => 'boolean'];

    public function lines()
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reverses()
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    public function isManual(): bool
    {
        return $this->source_key === null || str_starts_with($this->source_key, 'manual');
    }

    public function total(): float
    {
        return round(($this->relationLoaded('lines') ? $this->lines : $this->lines()->get())->sum('debit'), 2);
    }
}
