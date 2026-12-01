<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class ComplianceDocument extends Model
{
    use BelongsToFarm;

    public const KINDS = ['permit' => 'Permit', 'licence' => 'Licence', 'certificate' => 'Certificate', 'registration' => 'Registration (CAC, tax)', 'contract' => 'Contract / agreement',
        'land' => 'Land document', 'other' => 'Other'];

    protected $fillable = ['farm_id', 'name', 'kind', 'issuer', 'number', 'issued_on', 'expires_on', 'file_path', 'restricted', 'notes', 'uploaded_by'];

    protected $casts = ['issued_on' => 'date', 'expires_on' => 'date', 'restricted' => 'boolean'];
}
