<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SopVersion extends Model
{
    protected $fillable = ['sop_id', 'version', 'body', 'changes', 'status', 'approved_by', 'approved_on', 'created_by'];

    protected $casts = ['approved_on' => 'date', 'version' => 'integer'];

    public function sop()
    {
        return $this->belongsTo(Sop::class);
    }

    public function translations()
    {
        return $this->hasMany(SopTranslation::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
