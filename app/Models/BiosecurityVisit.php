<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

class BiosecurityVisit extends Model
{
    use BelongsToFarm;

    public const PURPOSES = ['delivery' => 'Delivery (feed, inputs)', 'buyer' => 'Buyer / collection', 'vet' => 'Vet / animal health', 'contractor' => 'Contractor / repairs',
        'official' => 'Government / inspection', 'guest' => 'Guest / family', 'job' => 'Job seeker', 'student' => 'Student / training', 'other' => 'Other'];

    public const FLAGS = ['recent_contact' => 'Touched other poultry recently', 'no_footbath' => 'Entered bird areas without the footbath',
        'no_ppe' => 'Entered bird areas without farm clothing/boots', 'vehicle_not_disinfected' => 'Vehicle came in without disinfection'];

    protected $fillable = ['farm_id', 'visited_on', 'time_in', 'time_out', 'name', 'organisation', 'phone', 'purpose', 'vehicle_reg', 'vehicle_disinfected',
        'entered_bird_areas', 'land_unit_ids', 'other_poultry_contact', 'last_contact_on', 'contact_where', 'footbath', 'ppe', 'allowed', 'override_reason',
        'approved_by', 'flags', 'notes', 'recorded_by'];

    protected $casts = ['visited_on' => 'date', 'last_contact_on' => 'date', 'vehicle_disinfected' => 'boolean', 'entered_bird_areas' => 'boolean',
        'other_poultry_contact' => 'boolean', 'footbath' => 'boolean', 'ppe' => 'boolean', 'allowed' => 'boolean', 'land_unit_ids' => 'array', 'flags' => 'array'];

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function areas()
    {
        return LandUnit::whereIn('id', $this->land_unit_ids ?: [])->orderBy('name')->get();
    }
}
