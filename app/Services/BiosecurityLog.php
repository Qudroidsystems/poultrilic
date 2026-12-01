<?php

namespace App\Services;

use App\Models\BiosecurityRecord;
use App\Models\BiosecurityStation;
use App\Models\BiosecurityVisit;
use App\Models\Flock;
use App\Models\LandUnit;
use App\Models\StoreItem;
use App\Models\User;
use App\Support\Area;
use App\Support\FarmSettings;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Biosecurity log: the visitor rule (no bird areas soon after contact with other poultry), station refreshing,
 * cleaning and disinfection, rodent and pest control, dead-bird disposal, perimeter checks and breaches, and the farm's status.
 */
class BiosecurityLog
{
    public function __construct(private InputStore $store, private DiaryRecorder $diary)
    {
    }

    public static function contactHours(): int
    {
        return (int) FarmSettings::get('biosecurity_contact_hours');
    }

    /**
     * Log a visitor. Anyone going into bird areas who touched other poultry within the contact window is refused
     * unless a person with "Manage biosecurity" lets them in with a reason. Missing footbath, farm clothing or vehicle disinfection are flagged.
     */
    public function recordVisit(array $d, User $user, ?BiosecurityVisit $visit = null): BiosecurityVisit
    {
        $flags = [];
        $birds = ! empty($d['entered_bird_areas']);
        $contact = ! empty($d['other_poultry_contact']);
        if ($contact && empty($d['last_contact_on'])) {
            throw ValidationException::withMessages(['last_contact_on' => 'When did they last touch other poultry (another farm, a live-bird market, a hatchery)?']);
        }
        $allowed = true;
        if ($birds && $contact) {
            $hours = Carbon::parse($d['last_contact_on'])->diffInHours(Carbon::parse($d['visited_on'] . ' ' . ($d['time_in'] ?? '12:00')), false);
            if ($hours < self::contactHours()) {
                $flags[] = 'recent_contact';
                if (blank($d['override_reason'] ?? null)) {
                    throw ValidationException::withMessages(['entered_bird_areas' => 'This visitor touched other poultry ' . max(0, (int) $hours) . ' hours ago; the farm rule is ' . self::contactHours()
                        . ' hours. Keep them out of the bird houses, or (farm manager) let them in with a reason, e.g. an emergency vet visit with full farm clothing.']);
                }
                if (! $user->can('Manage biosecurity')) {
                    throw ValidationException::withMessages(['override_reason' => 'Only someone who manages biosecurity can let this visitor into bird areas.']);
                }
            }
        }
        if ($birds && empty($d['footbath'])) {
            $flags[] = 'no_footbath';
        }
        if ($birds && empty($d['ppe'])) {
            $flags[] = 'no_ppe';
        }
        if (filled($d['vehicle_reg'] ?? null) && empty($d['vehicle_disinfected'])) {
            $flags[] = 'vehicle_not_disinfected';
        }

        $visit ??= new BiosecurityVisit(['recorded_by' => $user->id]);
        $visit->fill([
            'visited_on' => $d['visited_on'], 'time_in' => $d['time_in'] ?? null, 'time_out' => $d['time_out'] ?? null, 'name' => $d['name'],
            'organisation' => $d['organisation'] ?? null, 'phone' => $d['phone'] ?? null, 'purpose' => $d['purpose'], 'vehicle_reg' => $d['vehicle_reg'] ?? null,
            'vehicle_disinfected' => ! empty($d['vehicle_disinfected']), 'entered_bird_areas' => $birds, 'land_unit_ids' => array_map('intval', $d['land_unit_ids'] ?? []) ?: null,
            'other_poultry_contact' => $contact, 'last_contact_on' => $contact ? $d['last_contact_on'] : null, 'contact_where' => $contact ? ($d['contact_where'] ?? null) : null,
            'footbath' => ! empty($d['footbath']), 'ppe' => ! empty($d['ppe']), 'allowed' => $allowed,
            'override_reason' => in_array('recent_contact', $flags, true) ? $d['override_reason'] : null,
            'approved_by' => in_array('recent_contact', $flags, true) ? $user->id : null, 'flags' => $flags ?: null, 'notes' => $d['notes'] ?? null,
        ])->save();

        return $visit;
    }

    /**
     * Record a biosecurity job. A product taken from the store is issued (cost to poultry, or to the item's enterprise);
     * jobs on land carry the area (farm rule); most jobs also go into the daily diary.
     */
    public function record(array $d, User $user): BiosecurityRecord
    {
        $kind = $d['kind'];
        $station = ! empty($d['biosecurity_station_id']) ? BiosecurityStation::find($d['biosecurity_station_id']) : null;
        if ($kind === 'station_change' && ! $station) {
            throw ValidationException::withMessages(['biosecurity_station_id' => 'Choose the footbath or station.']);
        }
        $landId = $d['land_unit_id'] ?? $station?->land_unit_id;
        $land = $landId ? LandUnit::find($landId) : null;
        if ($kind === 'cleaning' && ! $land) {
            throw ValidationException::withMessages(['land_unit_id' => 'Choose the house, store or area cleaned.']);
        }
        $area = null;
        if (! in_array($kind, ['cleaning', 'pest_control'], true)) {
            // area only for work spread over land or a building
        } elseif (isset($d['area_value']) && $d['area_value'] !== '' && (float) $d['area_value'] > 0) {
            $area = ['value' => (float) $d['area_value'], 'unit' => $d['area_unit'] ?? 'm2', 'm2' => Area::toM2((float) $d['area_value'], $d['area_unit'] ?? 'm2')];
        } elseif ($land?->area_m2) {
            $area = ['value' => $land->area_value, 'unit' => $land->area_unit, 'm2' => $land->area_m2];
        }
        if (in_array($kind, ['cleaning', 'pest_control'], true) && ! $area && $land) {
            throw ValidationException::withMessages(['area_value' => "Enter the area treated: {$land->name} has no size in the land register."]);
        }
        $flock = ! empty($d['flock_id']) ? Flock::find($d['flock_id']) : null;
        if ($kind === 'disposal' && (! $flock || empty($d['count']))) {
            throw ValidationException::withMessages(['count' => 'Choose the flock and how many dead birds were disposed of.']);
        }
        if ($kind === 'incident' && blank($d['details'] ?? null)) {
            throw ValidationException::withMessages(['details' => 'Say what happened.']);
        }
        $outcome = $kind === 'incident' ? 'problem' : ($d['outcome'] ?? 'ok');
        if ($outcome === 'problem' && $kind !== 'incident' && blank($d['details'] ?? null)) {
            throw ValidationException::withMessages(['details' => 'Describe the problem found.']);
        }
        $item = ! empty($d['store_item_id']) ? StoreItem::find($d['store_item_id']) : null;
        $date = $d['done_on'];
        if ($date < DiaryRecorder::today() && blank($d['late_reason'] ?? null) && isset(BiosecurityRecord::DIARY_TYPES[$kind])) {
            throw ValidationException::withMessages(['late_reason' => 'This is being recorded after the day. Say why.']);
        }

        return DB::transaction(function () use ($d, $kind, $station, $land, $area, $flock, $item, $outcome, $date, $user) {
            $expense = null;
            if ($item && ! empty($d['quantity'])) {
                $poultry = $flock || $station || in_array($land?->kind, ['poultry_house', 'pen'], true) || in_array($kind, ['station_change', 'disposal'], true);
                $expense = $this->store->issue($item, (float) $d['quantity'], $date, ['enterprise' => $poultry ? 'poultry' : $item->enterprise,
                    'flock_id' => $flock?->id, 'land_unit_id' => $land?->id, 'area_m2' => $area['m2'] ?? null,
                    'issued_to' => $d['operator_name'] ?? null, 'reason' => BiosecurityRecord::KINDS[$kind] . ($station ? ' – ' . $station->name : ($land ? ' – ' . $land->name : ''))], $user);
            }
            $product = $item?->name ?? ($d['product'] ?? null) ?: $station?->product;
            $rec = BiosecurityRecord::create([
                'done_on' => $date, 'kind' => $kind, 'biosecurity_station_id' => $station?->id, 'land_unit_id' => $land?->id,
                'area_value' => $area['value'] ?? null, 'area_unit' => $area['unit'] ?? null, 'area_m2' => $area['m2'] ?? null, 'flock_id' => $flock?->id,
                'cleaning_type' => $kind === 'cleaning' ? ($d['cleaning_type'] ?? 'routine') : null, 'store_item_id' => $item?->id, 'product' => $product,
                'quantity' => $d['quantity'] ?? null, 'unit' => $item?->unit ?? ($d['unit'] ?? null), 'count' => $d['count'] ?? null, 'method' => $d['method'] ?? null,
                'outcome' => $outcome, 'details' => $d['details'] ?? null, 'action_taken' => $d['action_taken'] ?? null, 'operator_name' => $d['operator_name'] ?? null,
                'expense_id' => $expense?->id, 'recorded_by' => $user->id,
            ]);
            if (isset(BiosecurityRecord::DIARY_TYPES[$kind])) {
                $where = $station?->name ?? $land?->name ?? $flock?->display_name;
                $entry = $this->diary->save([
                    'entry_date' => $date, 'activity_type' => BiosecurityRecord::DIARY_TYPES[$kind], 'land_unit_id' => $land?->id, 'flock_id' => $flock?->id,
                    'title' => $rec->kindLabel() . ($where ? ' – ' . $where : '') . ($rec->cleaning_type && $rec->cleaning_type !== 'routine' ? ' (' . strtolower(BiosecurityRecord::CLEANING_TYPES[$rec->cleaning_type]) . ')' : ''),
                    'area_value' => $area['value'] ?? null, 'area_unit' => $area['unit'] ?? null,
                    'quantity' => $kind === 'disposal' ? $rec->count : ($d['quantity'] ?? null), 'quantity_unit' => $kind === 'disposal' ? 'birds' : $rec->unit,
                    'notes' => trim(($rec->methodLabel() ? $rec->methodLabel() . '. ' : '') . ($outcome === 'problem' ? 'Problem: ' . $rec->details . ' ' : ($rec->details ? $rec->details . ' ' : '')) . ($rec->action_taken ?? '')),
                    'workers' => filled($d['operator_name'] ?? null) ? [['name' => $d['operator_name']]] : [],
                    'inputs' => $product ? [['item' => $product, 'quantity' => $d['quantity'] ?? null, 'unit' => $rec->unit]] : [],
                    'late_reason' => $d['late_reason'] ?? null,
                ], null, $user);
                $rec->update(['diary_entry_id' => $entry->id]);
            }

            return $rec;
        });
    }

    public function resolve(BiosecurityRecord $rec, string $note, string $date): void
    {
        $rec->update(['resolved_on' => $date, 'resolved_note' => $note]);
    }

    /** Each active station with its last change, days since, and whether it is overdue. */
    public function stations(): Collection
    {
        $today = Carbon::parse(DiaryRecorder::today());

        return BiosecurityStation::with('lastChange', 'land')->where('active', true)->orderBy('name')->get()->map(function ($s) use ($today) {
            $last = $s->lastChange?->done_on;
            $since = $last ? (int) $last->diffInDays($today) : null;

            return ['station' => $s, 'last' => $last, 'since' => $since, 'overdue' => $since === null || $since > $s->change_every_days,
                'due_on' => $last ? $last->copy()->addDays($s->change_every_days) : null];
        });
    }

    /** Last cleaning (any) and last full clean-out for each poultry house or pen. */
    public function houses(): Collection
    {
        $today = Carbon::parse(DiaryRecorder::today());
        $cleans = BiosecurityRecord::where('kind', 'cleaning')->whereNotNull('land_unit_id')->orderByDesc('done_on')->get()->groupBy('land_unit_id');
        $ids = LandUnit::whereIn('kind', ['poultry_house', 'pen'])->pluck('id')->merge($cleans->keys())->unique();

        return LandUnit::whereIn('id', $ids)->orderBy('name')->get()->map(function ($l) use ($cleans, $today) {
            $c = $cleans[$l->id] ?? collect();
            $last = $c->first();
            $terminal = $c->firstWhere('cleaning_type', 'terminal');

            return ['land' => $l, 'last' => $last, 'days' => $last ? (int) $last->done_on->diffInDays($today) : null,
                'terminal' => $terminal, 'terminal_days' => $terminal ? (int) $terminal->done_on->diffInDays($today) : null];
        });
    }

    /** Status for the overview: things needing attention and 30-day counts. */
    public function status(): array
    {
        $today = Carbon::parse(DiaryRecorder::today());
        $from = $today->copy()->subDays(29)->toDateString();
        $stations = $this->stations();
        $open = BiosecurityRecord::with('land', 'station', 'flock')->where('outcome', 'problem')->whereNull('resolved_on')->orderBy('done_on')->get();
        $visits = BiosecurityVisit::whereDate('visited_on', '>=', $from)->get();
        $pest = BiosecurityRecord::where('kind', 'pest_control')->latest('done_on')->first();
        $perimeter = BiosecurityRecord::where('kind', 'perimeter')->latest('done_on')->first();

        $attention = [];
        foreach ($stations->where('overdue', true) as $s) {
            $attention[] = ['warning', $s['station']->name . ($s['last'] ? ' last refreshed ' . $s['since'] . ' days ago (every ' . $s['station']->change_every_days . ' days).' : ' has never been refreshed in the log.')];
        }
        foreach ($open as $r) {
            $attention[] = ['danger', $r->kindLabel() . ' on ' . $r->done_on->format('j M') . ($r->land ? ' at ' . $r->land->name : '') . ': ' . str($r->details)->limit(90) . ' – still open.'];
        }
        if (! $pest || $pest->done_on->lt($today->copy()->subDays(14))) {
            $attention[] = ['warning', 'No rodent or pest control recorded ' . ($pest ? 'since ' . $pest->done_on->format('j M') : 'yet') . '. Check bait stations at least every two weeks.'];
        }
        if (! $perimeter || $perimeter->done_on->lt($today->copy()->subDays(7))) {
            $attention[] = ['info', 'No fence and perimeter check recorded ' . ($perimeter ? 'since ' . $perimeter->done_on->format('j M') : 'yet') . '.'];
        }

        return [
            'stations' => $stations, 'open' => $open, 'attention' => $attention, 'houses' => $this->houses(),
            'visits_30' => $visits->count(), 'bird_area_visits' => $visits->where('entered_bird_areas', true)->count(),
            'flagged_visits' => $visits->filter(fn ($v) => ! empty($v->flags))->count(),
            'on_time' => $stations->isEmpty() ? null : round($stations->where('overdue', false)->count() / $stations->count() * 100),
            'disposed_30' => (int) BiosecurityRecord::where('kind', 'disposal')->whereDate('done_on', '>=', $from)->sum('count'),
            'sightings_30' => BiosecurityRecord::where('kind', 'pest_control')->where('outcome', 'problem')->whereDate('done_on', '>=', $from)->count(),
        ];
    }
}
