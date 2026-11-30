<?php

namespace App\Services;

use App\Models\Flock;
use App\Models\HealthEvent;
use App\Models\StoreItem;
use App\Models\User;
use App\Models\VaccinationProgrammeItem;
use App\Support\Sequence;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Flock health records. A vaccination or treatment takes its product from the input store (charged to the flock),
 * goes into the daily diary, and — for drugs with a withdrawal period — stops the flock's eggs (and the birds, for
 * meat) from being sold until the period ends. Vaccination programmes give each flock its calendar by age.
 */
class FlockHealth
{
    public function __construct(private InputStore $store, private DiaryRecorder $diary)
    {
    }

    /**
     * @param array $data event_date, kind, vaccination_programme_item_id, due_date, store_item_id, product_name, quantity, unit, route, birds,
     *                    course_days, reason, signs, vet_name, batch_no, egg_withdrawal_days, meat_withdrawal_days, deaths, operator_name, notes, late_reason
     */
    public function record(Flock $flock, array $data, User $user): HealthEvent
    {
        $kind = $data['kind'];
        $item = ! empty($data['store_item_id']) ? StoreItem::find($data['store_item_id']) : null;
        $date = Carbon::parse($data['event_date'])->toDateString();
        $days = max(1, (int) ($data['course_days'] ?? 1));
        if (in_array($kind, ['treatment', 'deworming'], true) && ! $item && blank($data['product_name'] ?? null)) {
            throw ValidationException::withMessages(['store_item_id' => 'Say which drug was given.']);
        }
        if ($kind === 'vaccination' && ! $item && blank($data['product_name'] ?? null) && empty($data['vaccination_programme_item_id'])) {
            throw ValidationException::withMessages(['store_item_id' => 'Say which vaccine was given.']);
        }
        // Withdrawal: at least what the product record says (the label); more if the vet says so.
        $eggWd = max((int) ($data['egg_withdrawal_days'] ?? 0), (int) ($item?->withdrawal_days ?? 0));
        $meatWd = max((int) ($data['meat_withdrawal_days'] ?? 0), (int) ($item?->meat_withdrawal_days ?? 0));
        $lastDose = Carbon::parse($date)->addDays($days - 1);

        return DB::transaction(function () use ($flock, $data, $user, $kind, $item, $date, $days, $eggWd, $meatWd, $lastDose) {
            $number = Sequence::next('health_events', 'number', 'HE', (int) substr($date, 0, 4));
            $programmeItem = ! empty($data['vaccination_programme_item_id']) ? VaccinationProgrammeItem::find($data['vaccination_programme_item_id']) : null;
            $product = $item?->name ?? (($data['product_name'] ?? null) ?: $programmeItem?->vaccine);
            $expense = null;
            if ($item && (float) ($data['quantity'] ?? 0) > 0 && ! $item->is_feed) {
                $expense = $this->store->issue($item, (float) $data['quantity'], $date, ['enterprise' => 'poultry', 'flock_id' => $flock->id,
                    'issued_to' => $data['operator_name'] ?? null, 'reason' => (HealthEvent::KINDS[$kind][0] ?? $kind) . ' ' . $number . ($data['reason'] ?? null ? ' – ' . $data['reason'] : '')], $user);
            }
            $batch = $data['batch_no'] ?? null;
            if (! $batch && $expense) {
                $batch = \App\Models\StoreMovement::where('expense_id', $expense->id)->with('batch')->get()->pluck('batch.batch_no')->filter()->unique()->implode(', ') ?: null;
            }
            $event = HealthEvent::create([
                'number' => $number, 'flock_id' => $flock->id, 'event_date' => $date, 'kind' => $kind,
                'vaccination_programme_item_id' => $programmeItem?->id, 'due_date' => $data['due_date'] ?? null,
                'store_item_id' => $item?->id, 'product_name' => $product, 'quantity' => $data['quantity'] ?? null, 'unit' => $item?->unit ?? ($data['unit'] ?? null),
                'route' => $data['route'] ?? $programmeItem?->route, 'birds' => $data['birds'] ?? $flock->current_bird_count, 'course_days' => $days,
                'reason' => $data['reason'] ?? null, 'signs' => $data['signs'] ?? null, 'vet_name' => $data['vet_name'] ?? null, 'batch_no' => $batch,
                'egg_withdrawal_days' => $eggWd, 'meat_withdrawal_days' => $meatWd,
                'eggs_ok_from' => $eggWd > 0 ? $lastDose->copy()->addDays($eggWd + 1)->toDateString() : null,
                'meat_ok_from' => $meatWd > 0 ? $lastDose->copy()->addDays($meatWd + 1)->toDateString() : null,
                'deaths' => $data['deaths'] ?? null, 'operator_name' => $data['operator_name'] ?? null, 'expense_id' => $expense?->id,
                'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            if ($kind !== 'disease' || ! empty($data['operator_name'])) {
                $entry = $this->diary->save([
                    'entry_date' => $date, 'activity_type' => $kind === 'vaccination' ? 'vaccination' : 'medication', 'flock_id' => $flock->id,
                    'title' => $event->kindLabel() . ($product ? ': ' . $product : '') . ' – ' . $flock->display_name . ' (' . $number . ')',
                    'quantity' => $data['quantity'] ?? null, 'quantity_unit' => $event->unit,
                    'notes' => trim(($data['reason'] ?? '') . ($event->eggs_ok_from ? ' Eggs not for sale until ' . $event->eggs_ok_from->format('j M') . '.' : '')
                        . ($event->meat_ok_from ? ' Birds not for meat until ' . $event->meat_ok_from->format('j M') . '.' : '') . ' ' . ($data['notes'] ?? '')),
                    'workers' => filled($data['operator_name'] ?? null) ? [['name' => $data['operator_name']]] : [],
                    'inputs' => $product ? [['item' => $product, 'quantity' => $data['quantity'] ?? null, 'unit' => $event->unit, 'batch' => $batch]] : [],
                    'late_reason' => $data['late_reason'] ?? null,
                ], null, $user);
                $event->update(['diary_entry_id' => $entry->id]);
            }

            return $event->fresh(['flock', 'item']);
        });
    }

    /** The treatment keeping a flock's eggs off the market on a date (the one ending last), if any. */
    public function eggWithdrawal(int $flockId, string $date): ?HealthEvent
    {
        return HealthEvent::with('item')->where('flock_id', $flockId)->whereNotNull('eggs_ok_from')
            ->whereDate('event_date', '<=', $date)->whereDate('eggs_ok_from', '>', $date)->orderByDesc('eggs_ok_from')->first();
    }

    public function meatWithdrawal(int $flockId, string $date): ?HealthEvent
    {
        return HealthEvent::with('item')->where('flock_id', $flockId)->whereNotNull('meat_ok_from')
            ->whereDate('event_date', '<=', $date)->whereDate('meat_ok_from', '>', $date)->orderByDesc('meat_ok_from')->first();
    }

    /** Active flocks whose eggs cannot be sold on a date. @return Collection<int, HealthEvent> keyed by flock id */
    public function withheldFlocks(string $date): Collection
    {
        return HealthEvent::with('flock', 'item')->whereNotNull('eggs_ok_from')->whereDate('event_date', '<=', $date)->whereDate('eggs_ok_from', '>', $date)
            ->orderByDesc('eggs_ok_from')->get()->unique('flock_id')->keyBy('flock_id')
            ->filter(fn ($e) => $e->flock && in_array($e->flock->status, ['active', null], true));
    }

    public function withdrawalMessage(HealthEvent $e): string
    {
        return sprintf('%s is under a drug withdrawal period (%s, %s) until %s: its eggs must be thrown away, not sold.',
            $e->flock->display_name, $e->productLabel(), $e->number, $e->eggs_ok_from->copy()->subDay()->format('D j M'));
    }

    /**
     * A flock's vaccination calendar: each programme date with what was done.
     *
     * @return Collection<int, array{item: VaccinationProgrammeItem, due: Carbon, event: ?HealthEvent, status: string}> status done | overdue | due | upcoming
     */
    public function calendar(Flock $flock, ?string $until = null): Collection
    {
        $prog = $flock->vaccinationProgramme()->with('items')->first();
        $hatch = $flock->hatchDate();
        if (! $prog || ! $hatch) {
            return collect();
        }
        $today = Carbon::parse(DiaryRecorder::today());
        $end = Carbon::parse($until ?? $today->copy()->addWeeks(12));
        if ($flock->closed_on && $flock->closed_on->lt($end)) {
            $end = $flock->closed_on->copy();
        }
        $done = HealthEvent::where('flock_id', $flock->id)->where('kind', 'vaccination')->whereNotNull('vaccination_programme_item_id')->get();
        $out = collect();
        foreach ($prog->items as $it) {
            $due = $hatch->copy()->addDays($it->age_days);
            $n = 0;
            while ($due->lte($end) && $n++ < 60) {
                $event = $done->first(fn ($e) => $e->vaccination_programme_item_id === $it->id && $e->due_date && $e->due_date->isSameDay($due));
                $status = $event ? 'done' : ($due->lt($today->copy()->subDays(3)) ? 'overdue' : ($due->lte($today->copy()->addDays(7)) ? 'due' : 'upcoming'));
                // Before the farm received the birds: done by the hatchery or the previous owner, not chased.
                if (! $event && $flock->date_of_arrival && $due->lt($flock->date_of_arrival)) {
                    $status = 'before_arrival';
                }
                $out->push(['item' => $it, 'due' => $due->copy(), 'event' => $event, 'status' => $status]);
                if (! $it->repeat_every_days) {
                    break;
                }
                $due->addDays($it->repeat_every_days);
            }
        }

        return $out->sortBy(fn ($r) => $r['due']->format('Ymd') . str_pad((string) $r['item']->id, 6, '0', STR_PAD_LEFT))->values();
    }

    /** Across active flocks: vaccinations overdue and due in the next week. */
    public function dueAcrossFlocks(): Collection
    {
        return Flock::where('status', 'active')->whereNotNull('vaccination_programme_id')->get()
            ->flatMap(fn ($f) => $this->calendar($f, Carbon::parse(DiaryRecorder::today())->addDays(7)->toDateString())
                ->filter(fn ($r) => in_array($r['status'], ['overdue', 'due'], true))->map(fn ($r) => $r + ['flock' => $f]))
            ->sortBy(fn ($r) => $r['due']->format('Ymd'))->values();
    }
}
