<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LabParameter extends Model
{
    protected $fillable = ['lab_test_type_id', 'name', 'unit', 'min_ok', 'max_ok', 'is_text', 'sort', 'notes'];

    protected $casts = ['min_ok' => 'float', 'max_ok' => 'float', 'is_text' => 'boolean'];

    public function range(): string
    {
        $f = fn ($v) => rtrim(rtrim(number_format($v, 4), '0'), '.');
        if ($this->min_ok !== null && $this->max_ok !== null) {
            return $f($this->min_ok) . '–' . $f($this->max_ok);
        }

        return $this->min_ok !== null ? '≥ ' . $f($this->min_ok) : ($this->max_ok !== null ? '≤ ' . $f($this->max_ok) : '');
    }

    public function flag(?float $v): ?string
    {
        if ($v === null || $this->is_text) {
            return null;
        }
        if ($this->min_ok !== null && $v < $this->min_ok) {
            return 'low';
        }
        if ($this->max_ok !== null && $v > $this->max_ok) {
            return 'high';
        }

        return $this->min_ok === null && $this->max_ok === null ? null : 'ok';
    }
}
