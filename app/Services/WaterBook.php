<?php

namespace App\Services;

use App\Models\CropSeason;
use App\Models\DailyEntry;
use App\Models\DiaryEntry;
use App\Models\Expense;
use App\Models\Flock;
use App\Models\LandUnit;
use App\Models\User;
use App\Models\WaterDraw;
use App\Models\WaterSource;
use App\Models\WaterTank;
use App\Models\WaterTankLevel;
use App\Models\WaterUse;
use App\Support\Area;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Water use register: water drawn from each source, water used by purpose (with the flock, crop season and land area),
 * tank levels, the daily balance, intake per bird and per crop, cost, and days of water left.
 */
class WaterBook
{
    /** A day's use below this share of what was drawn is flagged (leaks, overflow, or use not recorded). */
    public const GAP_SHARE = 0.15;

    /** A fall in birds' drinking larger than this (last 3 days vs the 7 days before) is flagged. */
    public const INTAKE_DROP = 0.15;

    /**
     * Record water drawn from a source. Litres come from the meter (difference from the last reading), pump minutes × the pump's flow,
     * or are typed (tanker delivery, estimate). A tanker delivery with a cost becomes a utilities expense.
     */
    public function recordDraw(WaterSource $source, array $d, User $user, ?WaterDraw $draw = null): WaterDraw
    {
        $method = $d['method'] ?? $source->measured_by;
        $row = ['water_source_id' => $source->id, 'drawn_on' => $d['drawn_on'], 'method' => $method, 'meter_reading' => null, 'meter_baseline' => false,
            'pump_minutes' => null, 'supplier' => $d['supplier'] ?? null, 'reference' => $d['reference'] ?? null, 'notes' => $d['notes'] ?? null];

        if ($method === 'meter') {
            if (! isset($d['meter_reading']) || $d['meter_reading'] === '') {
                throw ValidationException::withMessages(['meter_reading' => 'Enter the meter reading.']);
            }
            $reading = (float) $d['meter_reading'];
            $last = $source->lastMeterReading($draw?->id);
            $row['meter_reading'] = $reading;
            if (! $last || ! empty($d['meter_reset'])) {
                $row['meter_baseline'] = true;
                $row['litres'] = 0;
            } else {
                if ($last->drawn_on->toDateString() > $d['drawn_on']) {
                    throw ValidationException::withMessages(['drawn_on' => 'There is already a later meter reading (' . $last->drawn_on->format('j M') . '). Enter readings in date order.']);
                }
                if ($reading < $last->meter_reading) {
                    throw ValidationException::withMessages(['meter_reading' => 'The reading is lower than the last one (' . rtrim(rtrim(number_format($last->meter_reading, 3), '0'), '.') . '). If the meter was replaced, tick "new meter".']);
                }
                $row['litres'] = round(($reading - $last->meter_reading) * ($source->meter_unit === 'm3' ? 1000 : 1), 2);
            }
        } elseif ($method === 'pump_minutes') {
            if (! $source->pump_flow_lph) {
                throw ValidationException::withMessages(['pump_minutes' => "Set the pump flow (litres per hour) for {$source->name} first: time a 1,000-litre tank filling, or read the pump plate."]);
            }
            $row['pump_minutes'] = (float) ($d['pump_minutes'] ?? 0);
            if ($row['pump_minutes'] <= 0) {
                throw ValidationException::withMessages(['pump_minutes' => 'Enter how many minutes the pump ran.']);
            }
            $row['litres'] = round($row['pump_minutes'] * $source->pump_flow_lph / 60, 2);
        } else {
            $row['litres'] = (float) ($d['litres'] ?? 0);
            if ($row['litres'] <= 0) {
                throw ValidationException::withMessages(['litres' => 'Enter the litres.']);
            }
        }

        $paid = isset($d['cost']) && $d['cost'] !== '' && (float) $d['cost'] > 0 ? (float) $d['cost'] : null;
        $row['cost'] = $paid ?? ($source->cost_per_1000l ? round($row['litres'] / 1000 * $source->cost_per_1000l, 2) : null);

        return DB::transaction(function () use ($row, $paid, $method, $source, $user, $draw) {
            $draw ??= new WaterDraw(['recorded_by' => $user->id]);
            $draw->fill($row)->save();
            // Water bought (tanker or paid supply) is a farm expense
            if ($paid && in_array($method, ['delivery', 'estimate'], true)) {
                $exp = $draw->expense ?? new Expense(['created_by' => $user->id]);
                $exp->fill(['enterprise' => 'general', 'expense_date' => $draw->drawn_on->toDateString(), 'category' => 'utilities',
                    'description' => 'Water: ' . number_format($draw->litres) . ' L for ' . $source->name . ($draw->reference ? ' (' . $draw->reference . ')' : ''),
                    'vendor' => $draw->supplier, 'quantity' => $draw->litres, 'unit' => 'litres', 'unit_cost' => round($paid / max($draw->litres, 1), 4), 'amount' => $paid])->save();
                $draw->update(['expense_id' => $exp->id]);
            } elseif ($draw->expense) {
                $old = $draw->expense;
                $draw->update(['expense_id' => null]);
                $old->delete();
            }

            return $draw->fresh('source');
        });
    }

    public function deleteDraw(WaterDraw $draw): void
    {
        DB::transaction(function () use ($draw) {
            $exp = $draw->expense;
            $draw->delete();
            $exp?->delete();
        });
    }

    /** Record water used. The area is required for water put on land; litres can come from pump minutes. */
    public function recordUse(array $d, User $user, ?WaterUse $use = null): WaterUse
    {
        $source = ! empty($d['water_source_id']) ? WaterSource::find($d['water_source_id']) : null;
        $litres = (float) ($d['litres'] ?? 0);
        if (($d['method'] ?? '') === 'pump_minutes') {
            if (! $source?->pump_flow_lph) {
                throw ValidationException::withMessages(['pump_minutes' => 'Choose a source whose pump flow is set, or enter litres.']);
            }
            $litres = round((float) ($d['pump_minutes'] ?? 0) * $source->pump_flow_lph / 60, 2);
        } elseif (($d['method'] ?? '') === 'containers') {
            $litres = round((float) ($d['containers'] ?? 0) * (float) ($d['container_litres'] ?? 0), 2);
        }
        if ($litres <= 0) {
            throw ValidationException::withMessages(['litres' => 'Enter the litres used (or pump minutes / containers).']);
        }

        $area = $this->area($d);
        if (in_array($d['purpose'], WaterUse::AREA_PURPOSES, true) && ! $area) {
            throw ValidationException::withMessages(['area_value' => 'Enter the area watered, or choose the land or crop season it went on.']);
        }

        $flock = ! empty($d['flock_id']) ? Flock::find($d['flock_id']) : null;
        if ($d['purpose'] === 'poultry_drinking' && ! $flock) {
            throw ValidationException::withMessages(['flock_id' => 'Choose the flock that drank it.']);
        }
        $birds = $flock ? (int) ($d['birds'] ?? 0) ?: $this->birdsOn($flock, $d['used_on']) : null;

        $use ??= new WaterUse(['recorded_by' => $user->id]);
        $use->fill(['used_on' => $d['used_on'], 'purpose' => $d['purpose'], 'litres' => $litres, 'method' => $d['method'] ?? 'estimate',
            'pump_minutes' => ($d['method'] ?? '') === 'pump_minutes' ? (float) $d['pump_minutes'] : null, 'water_source_id' => $source?->id,
            'flock_id' => $flock?->id, 'birds' => $birds, 'crop_season_id' => $d['crop_season_id'] ?? null, 'land_unit_id' => $d['land_unit_id'] ?? null,
            'area_value' => $area['value'] ?? null, 'area_unit' => $area['unit'] ?? null, 'area_m2' => $area['m2'] ?? null, 'notes' => $d['notes'] ?? null])->save();

        return $use;
    }

    /** Area typed, else the land unit's size, else the crop season's plots. */
    private function area(array $d): ?array
    {
        if (isset($d['area_value']) && $d['area_value'] !== '' && (float) $d['area_value'] > 0) {
            $unit = $d['area_unit'] ?? 'm2';

            return ['value' => (float) $d['area_value'], 'unit' => $unit, 'm2' => Area::toM2((float) $d['area_value'], $unit)];
        }
        if (! empty($d['land_unit_id']) && ($l = LandUnit::find($d['land_unit_id'])) && $l->area_m2) {
            return ['value' => $l->area_value, 'unit' => $l->area_unit, 'm2' => $l->area_m2];
        }
        if (! empty($d['crop_season_id']) && ($s = CropSeason::with('plots')->find($d['crop_season_id'])) && $s->areaM2() > 0) {
            return ['value' => round($s->areaM2(), 2), 'unit' => 'm2', 'm2' => $s->areaM2()];
        }

        return null;
    }

    /** Birds in the flock that day: the daily record, else the flock's current count. */
    public function birdsOn(Flock $flock, string $date): int
    {
        return (int) (DailyEntry::where('flock_id', $flock->id)->whereDate('entry_date', '<=', $date)->orderByDesc('entry_date')->value('current_birds')
            ?? $flock->current_bird_count);
    }

    /** Diary entries with litres become water uses automatically (one per entry); removing the litres removes the use. */
    public function syncFromDiary(DiaryEntry $e): void
    {
        $use = WaterUse::where('diary_entry_id', $e->id)->first();
        if (! $e->water_litres || $e->water_litres <= 0) {
            $use?->delete();

            return;
        }
        $purpose = WaterUse::DIARY_PURPOSES[$e->activity_type] ?? ($e->flock_id ? 'poultry_drinking' : ($e->livestock_unit_id ? 'livestock_drinking' : 'other'));
        $area = $e->area_m2 ? ['value' => $e->area_value, 'unit' => $e->area_unit, 'm2' => $e->area_m2] : $this->area(['land_unit_id' => $e->land_unit_id, 'crop_season_id' => $e->crop_season_id]);
        $flock = $e->flock_id ? Flock::find($e->flock_id) : null;
        $use ??= new WaterUse(['diary_entry_id' => $e->id, 'recorded_by' => $e->recorded_by]);
        $use->fill(['used_on' => $e->entry_date->toDateString(), 'purpose' => $purpose, 'litres' => $e->water_litres, 'method' => 'diary',
            'flock_id' => $flock?->id, 'birds' => $flock ? $this->birdsOn($flock, $e->entry_date->toDateString()) : null,
            'crop_season_id' => $e->crop_season_id, 'land_unit_id' => $e->land_unit_id,
            'area_value' => $area['value'] ?? null, 'area_unit' => $area['unit'] ?? null, 'area_m2' => $area['m2'] ?? null,
            'notes' => trim(($e->title ?: '') . ' (diary)')])->save();
    }

    public function recordLevel(WaterTank $tank, string $date, float $litres, ?string $notes, User $user): WaterTankLevel
    {
        if ($litres < 0 || $litres > $tank->capacity_l * 1.02) {
            throw ValidationException::withMessages(['litres' => "{$tank->name} holds " . number_format($tank->capacity_l) . ' litres; the level must be between 0 and that.']);
        }

        return WaterTankLevel::updateOrCreate(['water_tank_id' => $tank->id, 'read_on' => $date], ['litres' => $litres, 'notes' => $notes, 'recorded_by' => $user->id]);
    }

    /**
     * Day by day: litres drawn, litres used, the gap, and use by purpose.
     *
     * @return Collection<int, array{date: Carbon, drawn: float, used: float, gap: ?float, flag: bool, purposes: array}>
     */
    public function daily(string $from, string $to): Collection
    {
        $drawn = WaterDraw::whereDate('drawn_on', '>=', $from)->whereDate('drawn_on', '<=', $to)->selectRaw('drawn_on as d, sum(litres) as l')->groupBy('drawn_on')->pluck('l', 'd')
            ->mapWithKeys(fn ($l, $d) => [substr($d, 0, 10) => (float) $l]);
        $uses = WaterUse::whereDate('used_on', '>=', $from)->whereDate('used_on', '<=', $to)->get(['used_on', 'purpose', 'litres'])->groupBy(fn ($u) => $u->used_on->toDateString());

        $out = collect();
        for ($d = Carbon::parse($to); $d->gte(Carbon::parse($from)); $d->subDay()) {
            $k = $d->toDateString();
            $dr = $drawn[$k] ?? 0.0;
            $us = (float) ($uses[$k] ?? collect())->sum('litres');
            $gap = $dr > 0 && $us > 0 ? $dr - $us : null;
            $out->push(['date' => $d->copy(), 'drawn' => $dr, 'used' => $us, 'gap' => $gap, 'flag' => $gap !== null && $gap > $dr * self::GAP_SHARE,
                'purposes' => ($uses[$k] ?? collect())->groupBy('purpose')->map(fn ($g) => (float) $g->sum('litres'))->all()]);
        }

        return $out;
    }

    /**
     * Birds' drinking for one flock, day by day: litres, birds, ml per bird, feed kg that day, water : feed ratio, eggs, litres per 1,000 eggs.
     * Alerts when drinking falls (last 3 days against the 7 days before), often the first sign of disease or blocked drinkers.
     */
    public function flockIntake(Flock $flock, int $days = 21): array
    {
        $to = Carbon::parse(DiaryRecorder::today());
        $from = $to->copy()->subDays($days - 1);
        $uses = WaterUse::where('flock_id', $flock->id)->where('purpose', 'poultry_drinking')->whereDate('used_on', '>=', $from->toDateString())->whereDate('used_on', '<=', $to->toDateString())->get()
            ->groupBy(fn ($u) => $u->used_on->toDateString());
        $entries = DailyEntry::where('flock_id', $flock->id)->whereDate('entry_date', '>=', $from->toDateString())->whereDate('entry_date', '<=', $to->toDateString())->get()
            ->keyBy(fn ($e) => Carbon::parse($e->entry_date)->toDateString());
        $bagKg = FeedBook::bagKg();

        $rows = collect();
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $k = $d->toDateString();
            $l = isset($uses[$k]) ? (float) $uses[$k]->sum('litres') : null;
            $e = $entries[$k] ?? null;
            $birds = $e?->current_birds ?: ($uses[$k] ?? collect())->max('birds') ?: null;
            $feedKg = $e ? round((float) $e->daily_feeds * $bagKg, 1) : null;
            $eggs = $e ? (int) $e->eggs_produced : null;
            $rows->push(['date' => $d->copy(), 'litres' => $l, 'birds' => $birds, 'ml_bird' => $l !== null && $birds ? round($l * 1000 / $birds) : null,
                'feed_kg' => $feedKg, 'ratio' => $l !== null && $feedKg ? round($l / $feedKg, 2) : null, 'eggs' => $eggs,
                'l_per_1000_eggs' => $l !== null && $eggs ? round($l * 1000 / $eggs, 1) : null]);
        }

        $withWater = $rows->whereNotNull('ml_bird')->values();
        $alerts = [];
        $last3 = $withWater->filter(fn ($r) => $r['date']->gte($to->copy()->subDays(2)));
        $prev7 = $withWater->filter(fn ($r) => $r['date']->lt($to->copy()->subDays(2)) && $r['date']->gte($to->copy()->subDays(9)));
        if ($last3->count() >= 2 && $prev7->count() >= 4) {
            $a = $last3->avg('ml_bird');
            $b = $prev7->avg('ml_bird');
            if ($a < $b * (1 - self::INTAKE_DROP)) {
                $alerts[] = ['danger', sprintf('Drinking fell from %d ml to %d ml per bird a day (last 3 days against the week before). Birds drink less before they eat less: check the birds, drinkers and nipples, water pressure and the water itself.', $b, $a)];
            } elseif ($a > $b * (1 + 0.25)) {
                $alerts[] = ['warning', sprintf('Drinking rose from %d ml to %d ml per bird a day. Heat raises drinking; otherwise check for leaking drinkers, salty feed or wet droppings.', $b, $a)];
            }
        }
        $ratio = $withWater->filter(fn ($r) => $r['date']->gte($to->copy()->subDays(6)))->whereNotNull('ratio')->avg('ratio');
        if ($ratio !== null && ($ratio < 1.5 || $ratio > 3.5)) {
            $alerts[] = ['warning', sprintf('Water is %.1f times the feed by weight this week; about 2 is usual, more in hot weather. %s', $ratio,
                $ratio < 1.5 ? 'Low: check that drinkers are working and water is reaching every line.' : 'High: check for leaks and spillage, or heat stress.')];
        }

        return ['rows' => $rows, 'alerts' => $alerts, 'avg_ml' => $withWater->filter(fn ($r) => $r['date']->gte($to->copy()->subDays(6)))->avg('ml_bird'), 'ratio' => $ratio];
    }

    /** Average ml per bird a day over the last 7 days for each active flock with drinking records. */
    public function flockSummary(): Collection
    {
        return Flock::where('status', 'active')->orderBy('name')->get()->map(function (Flock $f) {
            $i = $this->flockIntake($f, 10);

            return ['flock' => $f, 'avg_ml' => $i['avg_ml'], 'ratio' => $i['ratio'], 'alerts' => $i['alerts']];
        })->filter(fn ($r) => $r['avg_ml'] !== null)->values();
    }

    /** Water per running crop season: litres, per plant, per m², and per kg harvested. */
    public function seasonSummary(string $from): Collection
    {
        $uses = WaterUse::whereNotNull('crop_season_id')->where('used_on', '>=', $from)->get()->groupBy('crop_season_id');

        return CropSeason::with('plots')->whereIn('id', $uses->keys())->get()->map(function (CropSeason $s) use ($uses) {
            $l = (float) $uses[$s->id]->sum('litres');
            $plants = (int) $s->plots->sum('planted_stands');
            $m2 = $s->areaM2();
            $kg = (float) $s->harvests()->sum('marketable_kg');

            return ['season' => $s, 'litres' => $l, 'plants' => $plants, 'per_plant' => $plants ? round($l / $plants, 1) : null,
                'm2' => $m2, 'per_m2' => $m2 ? round($l / $m2, 1) : null, 'kg' => $kg, 'per_kg' => $kg ? round($l / $kg, 1) : null];
        })->sortByDesc('litres')->values();
    }

    /** Water in the tanks (latest level per tank, read in the last 3 days), average daily use, and days left. */
    public function daysLeft(): array
    {
        $today = Carbon::parse(DiaryRecorder::today());
        $tanks = WaterTank::where('active', true)->with('latestLevel')->orderBy('name')->get();
        $fresh = $tanks->filter(fn ($t) => $t->latestLevel && $t->latestLevel->read_on->gte($today->copy()->subDays(2)));
        $stored = (float) $fresh->sum(fn ($t) => $t->latestLevel->litres);
        $from = $today->copy()->subDays(6)->toDateString();
        $used = (float) WaterUse::whereDate('used_on', '>=', $from)->whereDate('used_on', '<=', $today->toDateString())->sum('litres');
        $days = WaterUse::whereDate('used_on', '>=', $from)->whereDate('used_on', '<=', $today->toDateString())->distinct()->count('used_on');
        $perDay = $days ? $used / $days : null;

        return ['tanks' => $tanks, 'stored' => $stored, 'capacity' => (float) $tanks->sum('capacity_l'), 'read' => $fresh->count(),
            'per_day' => $perDay, 'days_left' => $perDay && $fresh->isNotEmpty() ? round($stored / $perDay, 1) : null];
    }
}
