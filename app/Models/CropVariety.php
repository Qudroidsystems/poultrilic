<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CropVariety extends Model
{
    protected $fillable = ['crop_id', 'name', 'code', 'seed_company', 'days_to_maturity', 'first_harvest_week', 'cycle_weeks', 'resistance', 'notes'];

    protected $casts = ['days_to_maturity' => 'integer', 'first_harvest_week' => 'integer', 'cycle_weeks' => 'integer'];

    public function crop()
    {
        return $this->belongsTo(Crop::class);
    }

    /** Short code for plot labels: the saved code, or the initials of the name (Cobra 26 F1 -> C26). */
    public function labelCode(): string
    {
        if ($this->code) {
            return $this->code;
        }
        $parts = preg_split('/\s+/', trim(preg_replace('/\bF1\b/i', '', $this->name)));
        $code = '';
        foreach ($parts as $p) {
            $code .= ctype_digit($p) ? $p : mb_strtoupper(mb_substr($p, 0, 1));
        }

        return $code ?: 'V' . $this->id;
    }
}
