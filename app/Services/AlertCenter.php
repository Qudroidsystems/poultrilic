<?php

namespace App\Services;

use App\Models\AlertState;
use App\Models\Flock;
use App\Models\LossEvent;
use App\Models\Order;
use App\Models\ProduceLot;
use App\Models\StoreItem;
use App\Models\TrainingRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * One list of everything that needs attention, gathered from every module. Each alert has a stable key (so a person can
 * dismiss or snooze it), a level, the permission needed to see it, and a link. Lists are cached for a few minutes.
 */
class AlertCenter
{
    public const LEVELS = ['danger' => 3, 'warning' => 2, 'info' => 1];

    public const MODULES = ['health' => 'Health', 'feed' => 'Feed', 'water' => 'Water', 'biosecurity' => 'Biosecurity', 'losses' => 'Losses', 'equipment' => 'Equipment',
        'energy' => 'Energy', 'lab' => 'Lab tests', 'training' => 'Training', 'store' => 'Store', 'orders' => 'Orders', 'produce' => 'Produce', 'crops' => 'Crops', 'diary' => 'Diary',
        'accounts' => 'Accounts', 'people' => 'People', 'money' => 'Money', 'weather' => 'Weather', 'risk' => 'Risk'];

    /** Extra sources registered by later modules: fn (): iterable<array>. */
    private static array $sources = [];

    public static function register(callable $source): void
    {
        self::$sources[] = $source;
    }

    /** All alerts on the farm right now (not filtered by person), cached 5 minutes. */
    public function all(bool $fresh = false): Collection
    {
        if ($fresh) {
            Cache::forget('alert_center');
        }

        return Cache::remember('alert_center', 300, fn () => $this->build());
    }

    /** Alerts this person may see, without the ones they dismissed or snoozed. */
    public function forUser(User $user, bool $includeHidden = false): Collection
    {
        $states = AlertState::where('user_id', $user->id)->get()->keyBy('alert_key');
        $now = now();

        return $this->all()->filter(fn ($a) => ! $a['permission'] || $user->can($a['permission']))
            ->map(function ($a) use ($states, $now) {
                $s = $states[$a['key']] ?? null;
                $a['hidden'] = $s && ($s->state === 'dismissed' || ($s->state === 'snoozed' && $s->until && $s->until->gt($now)));
                $a['state'] = $s;

                return $a;
            })
            ->when(! $includeHidden, fn ($c) => $c->reject(fn ($a) => $a['hidden']))
            ->sortByDesc(fn ($a) => self::LEVELS[$a['level']] * 10 + ($a['module'] === 'health' ? 1 : 0))->values();
    }

    public function countFor(User $user): array
    {
        $list = $this->forUser($user);

        return ['total' => $list->count(), 'danger' => $list->where('level', 'danger')->count()];
    }

    public function dismiss(User $user, string $key, ?int $snoozeDays = null): void
    {
        AlertState::updateOrCreate(['user_id' => $user->id, 'alert_key' => $key],
            ['state' => $snoozeDays ? 'snoozed' : 'dismissed', 'until' => $snoozeDays ? now()->addDays($snoozeDays) : null]);
    }

    public function restore(User $user, string $key): void
    {
        AlertState::where('user_id', $user->id)->where('alert_key', $key)->delete();
    }

    private function a(string $key, string $module, string $level, string $title, string $message, ?string $url, ?string $permission): array
    {
        return compact('key', 'module', 'level', 'title', 'message', 'url', 'permission');
    }

    private function build(): Collection
    {
        $out = collect();
        $today = DiaryRecorder::today();
        $t = Carbon::parse($today);
        $try = function (callable $fn) use (&$out) {
            try {
                foreach ($fn() as $a) {
                    $out->push($a);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        };

        // Health: withdrawal periods, vaccinations due/overdue
        $try(function () use ($today) {
            $h = app(FlockHealth::class);
            foreach ($h->withheldFlocks($today) as $e) {
                yield $this->a('withdrawal:' . $e->id, 'health', 'danger', 'Eggs withheld: ' . $e->flock?->display_name, $h->withdrawalMessage($e), route('health.flock', $e->flock_id), 'View health');
            }
            foreach ($h->dueAcrossFlocks() as $r) {
                $key = 'vacc:' . $r['flock']->id . ':' . ($r['item']->id ?? '') . ':' . $r['due']->format('Ymd');
                yield $this->a($key, 'health', $r['status'] === 'overdue' ? 'danger' : 'warning', ($r['status'] === 'overdue' ? 'Vaccination overdue: ' : 'Vaccination due: ') . ($r['item']->vaccine ?? ''),
                    $r['flock']->display_name . ' · ' . $r['due']->format('D j M'), route('health.flock', $r['flock']), 'View health');
            }
        });

        // Feed and water per flock
        $try(function () {
            foreach (Flock::where('status', 'active')->get() as $f) {
                foreach (app(FeedBook::class)->efficiency($f, 3)['alerts'] as $i => [$tone, $msg]) {
                    yield $this->a('feed:' . $f->id . ':' . $i . ':' . md5($msg), 'feed', $tone === 'danger' ? 'danger' : 'warning', 'Feed: ' . $f->display_name, $msg, route('feed.efficiency', $f), 'View feed');
                }
            }
            $snap = app(FeedStockService::class)->snapshot();
            if ($snap['tracking'] && $snap['needs_reorder']) {
                yield $this->a('feed:reorder:' . ($snap['run_out_date'] ?? ''), 'feed', 'warning', 'Feed running low',
                    'About ' . ($snap['days_remaining'] ?? '?') . ' days of feed left' . ($snap['run_out_date'] ? ' (runs out ' . Carbon::parse($snap['run_out_date'])->format('j M') . ')' : '') . '. Order feed.', route('feed.index'), 'View feed');
            }
        });
        $try(function () use ($today) {
            $w = app(WaterBook::class);
            foreach ($w->flockSummary() as $r) {
                foreach ($r['alerts'] as $i => [$tone, $msg]) {
                    yield $this->a('water:' . $r['flock']->id . ':' . $i . ':' . $today, 'water', $tone === 'danger' ? 'danger' : 'warning', 'Water: ' . $r['flock']->display_name, $msg, route('water.flock', $r['flock']), 'View water');
                }
            }
            $left = $w->daysLeft();
            if ($left['days_left'] !== null && $left['days_left'] < 2) {
                yield $this->a('water:tanks:' . $today, 'water', 'danger', 'Water running out', 'About ' . $left['days_left'] . ' day(s) of water in the tanks.', route('water.index'), 'View water');
            }
        });

        // Biosecurity, losses
        $try(function () {
            foreach (app(BiosecurityLog::class)->status()['attention'] as $i => [$tone, $msg]) {
                yield $this->a('bio:' . md5($msg), 'biosecurity', $tone, 'Biosecurity', $msg, route('biosecurity.index'), 'View biosecurity');
            }
            foreach (LossEvent::where('status', 'open')->get() as $l) {
                yield $this->a('loss:' . $l->id, 'losses', 'warning', 'Open loss case ' . $l->number, $l->label() . ' · ₦' . number_format($l->netValue()), route('losses.show', $l), 'View losses');
            }
        });

        // Equipment and energy
        $try(function () {
            $s = app(EquipmentBook::class)->summary();
            foreach ($s['broken'] as $e) {
                yield $this->a('equip:broken:' . $e->id, 'equipment', 'danger', 'Broken down: ' . $e->label(), 'Status: ' . strtolower(\App\Models\Equipment::STATUSES[$e->status]) . '.', route('equipment.show', $e), 'View equipment');
            }
            foreach ($s['overdue'] as $r) {
                yield $this->a('equip:svc:' . $r['schedule']->id . ':' . ($r['schedule']->last_done_on?->format('Ymd') ?? ''), 'equipment', 'warning', 'Service overdue: ' . $r['equipment']->label(), $r['schedule']->task, route('equipment.show', $r['equipment']), 'View equipment');
            }
            foreach (app(EnergyBook::class)->fuelStock() as $type => $f) {
                if ($f['days_left'] !== null && $f['days_left'] < 3) {
                    yield $this->a('fuel:' . $type, 'energy', 'warning', 'Fuel running low', 'About ' . $f['days_left'] . ' days of ' . $type . ' left (' . number_format($f['on_hand']) . ' L).', route('energy.index'), 'View equipment');
                }
            }
        });

        // Lab tests, training
        $try(function () {
            $lab = app(LabBook::class)->summary();
            foreach ($lab['out_of_range'] as $s) {
                yield $this->a('lab:' . $s->id, 'lab', 'warning', 'Lab result out of range: ' . $s->type->name, ($s->subject() ?: $s->number) . ' · ' . $s->results->whereIn('flag', ['low', 'high'])->map(fn ($r) => $r->parameter->name . ' ' . $r->flag)->implode(', '), route('lab.show', $s), 'View lab tests');
            }
            foreach ($lab['late'] as $s) {
                yield $this->a('lab:late:' . $s->id, 'lab', 'info', 'Waiting for lab results', $s->number . ' · ' . $s->type->name, route('lab.show', $s), 'View lab tests');
            }
        });
        $try(function () use ($t) {
            $recs = TrainingRecord::with('worker', 'sop')->where('passed', true)->whereNotNull('valid_until')->whereDate('valid_until', '<=', $t->copy()->addDays(30)->toDateString())
                ->whereHas('worker', fn ($q) => $q->where('active', true))->get()
                ->filter(fn ($r) => TrainingRecord::where('worker_id', $r->worker_id)->where('sop_id', $r->sop_id)->where('trained_on', '>', $r->trained_on)->doesntExist());
            foreach ($recs as $r) {
                yield $this->a('train:' . $r->id, 'training', $r->valid_until->lt($t) ? 'warning' : 'info', 'Refresher training due', $r->worker->name . ' · ' . $r->sop->code . ' ' . $r->sop->title . ' · ' . $r->valid_until->format('j M Y'), route('sops.show', $r->sop), 'View SOPs');
            }
        });

        // Store, produce, orders
        $try(function () use ($t, $today) {
            foreach (StoreItem::where('is_feed', false)->where('active', true)->whereNotNull('reorder_level')->get()->filter->isLow() as $i) {
                yield $this->a('store:low:' . $i->id, 'store', 'warning', 'Store running low: ' . $i->name, rtrim(rtrim(number_format($i->onHand(), 2), '0'), '.') . ' ' . $i->unit . ' left (reorder at ' . rtrim(rtrim(number_format($i->reorder_level, 2), '0'), '.') . ').', route('store.show', $i), 'View store');
            }
            foreach (\App\Models\StoreBatch::with('item')->where('remaining', '>', 0)->whereNotNull('expires_on')->whereDate('expires_on', '<=', $t->copy()->addDays(30)->toDateString())->get() as $b) {
                yield $this->a('store:exp:' . $b->id, 'store', $b->expires_on->lt($t) ? 'danger' : 'info', ($b->expires_on->lt($t) ? 'Expired in the store: ' : 'Expiring soon: ') . $b->item->name, rtrim(rtrim(number_format($b->remaining, 2), '0'), '.') . ' ' . $b->item->unit . ' · ' . $b->expires_on->format('j M Y'), route('store.show', $b->item), 'View store');
            }
            foreach (ProduceLot::with('product')->where('on_hand', '>', 0)->whereNotNull('best_before')->whereDate('best_before', '<=', $t->copy()->addDays(2)->toDateString())->get() as $l) {
                yield $this->a('lot:bb:' . $l->id, 'produce', $l->best_before->lt($t) ? 'warning' : 'info', ($l->best_before->lt($t) ? 'Past best-before: ' : 'Best-before soon: ') . $l->lot_code, $l->product->name . ' · ' . rtrim(rtrim(number_format($l->on_hand, 2), '0'), '.') . ' ' . $l->product->unit . ' left', route('produce.show', $l), 'View produce');
            }
            foreach (Order::with('customer')->whereIn('status', ['confirmed', 'packed'])->whereNotNull('wanted_on')->whereDate('wanted_on', '<=', $today)->get() as $o) {
                yield $this->a('order:due:' . $o->id, 'orders', $o->wanted_on->lt($t) ? 'danger' : 'warning', ($o->wanted_on->lt($t) ? 'Order late: ' : 'Order due today: ') . $o->order_number, ($o->customer?->name ?? '') . ' · wanted ' . $o->wanted_on->format('j M'), route('orders.show', $o), 'View orders');
            }
            foreach (Order::with('customer')->whereNotNull('invoice_number')->whereNotNull('payment_due_on')->whereDate('payment_due_on', '<', $today)->where('status', '!=', 'cancelled')->get()->filter(fn ($o) => $o->balance > 0.5) as $o) {
                yield $this->a('order:owed:' . $o->id, 'orders', 'warning', 'Payment overdue: ' . $o->invoice_number, ($o->customer?->name ?? '') . ' owes ₦' . number_format($o->balance) . ' (due ' . $o->payment_due_on->format('j M') . ')', route('orders.show', $o), 'View orders');
            }
        });

        // Crops: work due this week not yet done
        $try(function () use ($today) {
            $t = Carbon::parse($today);
            foreach (app(DiaryPlanner::class)->forDay($today) as $plan) {
                if (empty($plan['to']) || $plan['to']->gt($t->copy()->addDay())) {
                    continue;   // only warn in the last two days of the crop week
                }
                foreach ($plan['items'] as $it) {
                    if (! $it['complete']) {
                        yield $this->a('crop:' . $plan['season']->id . ':' . $it['activity']->id . ':' . $plan['from']->format('Ymd'), 'crops', 'warning', 'Crop work behind: ' . $plan['season']->name,
                            $it['activity']->name . ' · done ' . $it['done'] . ' of ' . $it['required'] . ' this week', route('crops.seasons.show', $plan['season']), 'View crops');
                    }
                }
            }
        });

        // Diary days not yet approved (yesterday and before, last 7 days)
        $try(function () use ($t) {
            for ($i = 1; $i <= 7; $i++) {
                $d = $t->copy()->subDays($i)->toDateString();
                if (\App\Models\DiaryEntry::whereDate('entry_date', $d)->exists() && ! \App\Models\DiaryDay::isLocked($d)) {
                    yield $this->a('diary:approve:' . $d, 'diary', 'info', 'Diary not approved: ' . Carbon::parse($d)->format('D j M'), 'Check and approve the day\'s entries.', route('diary.index', ['date' => $d]), 'Approve diary');
                }
            }
        });

        foreach (self::$sources as $src) {
            $try($src);
        }

        return $out->unique('key')->values();
    }
}
