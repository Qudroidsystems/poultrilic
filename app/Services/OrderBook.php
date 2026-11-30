<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\DiaryEntry;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderLine;
use App\Models\ProduceLot;
use App\Models\ProducePrice;
use App\Models\ProduceProduct;
use App\Models\Sale;
use App\Models\StandingOrder;
use App\Models\User;
use App\Support\InvoiceNumbers;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer orders from capture to cash:
 * draft (quote) → confirmed (stock reserved from the oldest usable lots) → packed (lots picked) →
 * dispatched (stock leaves as "sold", invoice issued) → delivered (buyer's accepted quantities; rejects return to stock).
 */
class OrderBook
{
    public function __construct(private ProduceLedger $ledger)
    {
    }

    /**
     * Create or update a draft order.
     *
     * @param array $data order fields plus 'lines' => [[produce_product_id, grade, quantity, unit_price|null, notes]]
     */
    public function save(array $data, ?Order $order, ?User $user): Order
    {
        if ($order && $order->status !== 'draft') {
            throw ValidationException::withMessages(['order' => 'Only a draft can be edited. Reopen the order first.']);
        }
        $customer = Customer::findOrFail($data['customer_id']);
        $lines = collect($data['lines'] ?? [])->filter(fn ($l) => ! empty($l['produce_product_id']) && (float) ($l['quantity'] ?? 0) > 0)->values();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Add at least one product with a quantity.']);
        }

        return DB::transaction(function () use ($data, $order, $user, $customer, $lines) {
            $fields = collect($data)->only(['customer_id', 'ordered_on', 'wanted_on', 'delivery_method', 'delivery_address', 'delivery_fee', 'discount', 'customer_ref', 'notes', 'standing_order_id'])->all();
            $fields['delivery_fee'] = (float) ($fields['delivery_fee'] ?? 0);
            $fields['discount'] = (float) ($fields['discount'] ?? 0);
            $fields['delivery_method'] = $fields['delivery_method'] ?? 'delivery';
            $fields['delivery_address'] = $fields['delivery_method'] === 'delivery' ? (($fields['delivery_address'] ?? null) ?: $customer->address) : null;
            $fields['customer_kind'] = $customer->kind;
            if ($order) {
                $order->update($fields);
                $order->lines()->delete();
            } else {
                $order = Order::create($fields + [
                    'order_number' => Order::nextNumber((int) Carbon::parse($fields['ordered_on'])->format('Y')),
                    'status' => 'draft', 'created_by' => $user?->id,
                ]);
            }
            foreach ($lines as $l) {
                $product = ProduceProduct::findOrFail($l['produce_product_id']);
                $grade = ($l['grade'] ?? null) ?: null;
                $price = isset($l['unit_price']) && $l['unit_price'] !== '' && $l['unit_price'] !== null
                    ? (float) $l['unit_price'] : (ProducePrice::lookup($product, $customer->kind, $grade, $fields['ordered_on']) ?? 0);
                $order->lines()->create(['produce_product_id' => $product->id, 'grade' => $grade, 'quantity' => (float) $l['quantity'],
                    'unit_price' => $price, 'notes' => $l['notes'] ?? null]);
            }
            $order->unsetRelation('lines');
            $order->recalculate();

            return $order->fresh(['lines.product', 'customer']);
        });
    }

    /**
     * Money the customer owes or has committed: unpaid egg invoices + unpaid order invoices
     * + confirmed or packed orders not yet invoiced.
     *
     * @return array{limit: ?float, owed: float, committed: float, exposure: float, available: ?float, overdue: float}
     */
    public function credit(Customer $customer, ?int $exceptOrderId = null): array
    {
        $eggOwed = Sale::where('customer_id', $customer->id)->withSum('payments', 'amount')->get()
            ->sum(fn ($s) => max((float) $s->total - (float) $s->payments_sum_amount, 0));
        $invoiced = Order::where('customer_id', $customer->id)->whereNotNull('invoice_number')->withSum('payments', 'amount')->get();
        $orderOwed = $invoiced->sum(fn ($o) => $o->total - (float) $o->payments_sum_amount);
        $overdue = $invoiced->filter(fn ($o) => $o->payment_due_on && $o->payment_due_on->lt(today()))->sum(fn ($o) => max($o->total - (float) $o->payments_sum_amount, 0));
        $committed = Order::where('customer_id', $customer->id)->whereIn('status', Order::RESERVING)->whereNull('invoice_number')
            ->when($exceptOrderId, fn ($q) => $q->where('id', '!=', $exceptOrderId))->sum('total');
        $owed = round($eggOwed + $orderOwed, 2);
        $exposure = round($owed + (float) $committed, 2);
        $limit = $customer->credit_limit;

        return ['limit' => $limit, 'owed' => $owed, 'committed' => round((float) $committed, 2), 'exposure' => $exposure,
            'available' => $limit === null ? null : round($limit - $exposure, 2), 'overdue' => round($overdue, 2)];
    }

    /** Confirm a draft: check the credit limit, then reserve stock (oldest usable lots first). Short lines stay short until stock comes in. */
    public function confirm(Order $order, User $user, bool $override = false): array
    {
        if ($order->status !== 'draft') {
            throw ValidationException::withMessages(['order' => 'This order is already ' . strtolower($order->statusLabel()) . '.']);
        }
        $credit = $this->credit($order->customer, $order->id);
        $over = $credit['limit'] !== null && $credit['exposure'] + $order->total - $credit['limit'] > 0.004;
        if ($over && ! ($override && $user->can('Override credit limit'))) {
            throw ValidationException::withMessages(['credit' => sprintf(
                '%s is over the credit limit: owes ₦%s and has ₦%s in other confirmed orders; this order (₦%s) would take them to ₦%s against a limit of ₦%s.',
                $order->customer->name, number_format($credit['owed']), number_format($credit['committed']), number_format($order->total),
                number_format($credit['exposure'] + $order->total), number_format($credit['limit'])
            ) . ($user->can('Override credit limit') ? ' Tick "approve over the limit" to go ahead.' : ' Ask a manager to approve it, or take a payment first.')]);
        }

        return DB::transaction(function () use ($order, $user, $over) {
            $order->update(['status' => 'confirmed', 'confirmed_at' => now(), 'credit_override_by' => $over ? $user->id : null]);

            return $this->reserve($order->fresh('lines.product'));
        });
    }

    /**
     * Reserve stock for every line still short. First-expiring, then oldest lots first; recalled lots and other
     * orders' reservations are skipped.
     *
     * @return array<int, float> line id => quantity still short
     */
    public function reserve(Order $order): array
    {
        abort_unless($order->status === 'confirmed', 422);
        $short = [];
        DB::transaction(function () use ($order, &$short) {
            $lineIds = $order->lines()->pluck('id');
            foreach ($order->lines()->with('allocations')->get() as $line) {
                $need = round($line->quantity - $line->reserved(), 3);
                if ($need <= 0.0005) {
                    continue;
                }
                foreach ($this->candidateLots($line, $order->id) as $lot) {
                    $mine = (float) OrderAllocation::where('produce_lot_id', $lot->id)->whereIn('order_line_id', $lineIds)->sum('quantity');
                    $free = round($lot->available($order->id) - $mine, 3);
                    if ($free <= 0.0005) {
                        continue;
                    }
                    $take = round(min($free, $need), 3);
                    $existing = $line->allocations()->where('produce_lot_id', $lot->id)->first();
                    $existing ? $existing->update(['quantity' => round($existing->quantity + $take, 3)])
                        : $line->allocations()->create(['produce_lot_id' => $lot->id, 'quantity' => $take]);
                    $need = round($need - $take, 3);
                    if ($need <= 0.0005) {
                        break;
                    }
                }
                if ($need > 0.0005) {
                    $short[$line->id] = $need;
                }
            }
        });

        return $short;
    }

    /** Lots that can fill a line: same product and grade, in stock, not recalled; first to expire first. */
    public function candidateLots(OrderLine $line, ?int $orderId = null)
    {
        return ProduceLot::where('produce_product_id', $line->produce_product_id)
            ->when($line->grade, fn ($q) => $q->where('grade', $line->grade))
            ->where('on_hand', '>', 0)->where('recalled', false)->where('on_hold', false)
            ->orderByRaw('best_before is null')->orderBy('best_before')->orderBy('produced_on')->orderBy('id')
            ->get();
    }

    /** Put a confirmed (or packed) order back to draft so it can be changed; its reservations are released. */
    public function reopen(Order $order): void
    {
        if (! in_array($order->status, Order::RESERVING, true)) {
            throw ValidationException::withMessages(['order' => 'Only a confirmed or packed order can be reopened.']);
        }
        DB::transaction(function () use ($order) {
            OrderAllocation::whereIn('order_line_id', $order->lines()->pluck('id'))->delete();
            $order->lines()->update(['packed_quantity' => null]);
            $order->update(['status' => 'draft', 'confirmed_at' => null, 'packed_at' => null, 'credit_override_by' => null]);
            $order->recalculate();
        });
    }

    /**
     * Record what was actually picked and packed.
     *
     * @param array $picks line id => [lot id => quantity]
     */
    public function pack(Order $order, array $picks): void
    {
        if ($order->status !== 'confirmed' && $order->status !== 'packed') {
            throw ValidationException::withMessages(['order' => 'Confirm the order before packing it.']);
        }
        DB::transaction(function () use ($order, $picks) {
            $any = false;
            $taken = [];   // lot id => quantity picked for this order so far
            foreach ($order->lines()->with('allocations')->get() as $line) {
                $line->allocations()->delete();
                $packed = 0;
                foreach ((array) ($picks[$line->id] ?? []) as $lotId => $qty) {
                    $qty = round((float) $qty, 3);
                    if ($qty <= 0) {
                        continue;
                    }
                    $lot = ProduceLot::findOrFail($lotId);
                    if ($lot->produce_product_id !== $line->produce_product_id || ($line->grade && $lot->grade !== $line->grade)) {
                        throw ValidationException::withMessages(['picks' => "Lot {$lot->lot_code} is not {$line->label()}."]);
                    }
                    if ($lot->isBlocked()) {
                        throw ValidationException::withMessages(['picks' => "Lot {$lot->lot_code} is " . ($lot->recalled ? 'recalled' : 'on hold') . ' and cannot be sent.']);
                    }
                    $free = round($lot->available($order->id) - ($taken[$lot->id] ?? 0), 3);
                    if ($qty - $free > 0.0005) {
                        throw ValidationException::withMessages(['picks' => "Only {$this->q($free)} {$lot->product->unit} of lot {$lot->lot_code} is free."]);
                    }
                    $line->allocations()->create(['produce_lot_id' => $lot->id, 'quantity' => $qty]);
                    $taken[$lot->id] = ($taken[$lot->id] ?? 0) + $qty;
                    $packed += $qty;
                    $any = true;
                }
                $line->update(['packed_quantity' => round($packed, 3)]);
            }
            if (! $any) {
                throw ValidationException::withMessages(['picks' => 'Nothing was packed. Enter the quantity taken from each lot.']);
            }
            $order->update(['status' => 'packed', 'packed_at' => now()]);
            $order->unsetRelation('lines');
            $order->recalculate();
        });
    }

    /**
     * The stock leaves the farm: every packed lot records a sale, and the invoice is issued.
     * For a pick-up order the customer collects it, so it is delivered at the same time.
     */
    public function dispatch(Order $order, array $data, User $user): void
    {
        if ($order->status !== 'packed') {
            throw ValidationException::withMessages(['order' => 'Pack the order before dispatching it.']);
        }
        DB::transaction(function () use ($order, $data, $user) {
            $date = Carbon::parse($data['dispatched_on'])->toDateString();
            $order->load('lines.allocations.lot.product', 'customer');
            foreach ($order->lines as $line) {
                foreach ($line->allocations as $a) {
                    $this->ledger->move($a->lot, 'sold', $a->quantity, $date, ['customer_id' => $order->customer_id, 'order_id' => $order->id,
                        'unit_price' => $line->unit_price, 'reference' => $order->order_number, 'user_id' => $user->id]);
                }
            }
            $order->update([
                'status' => 'dispatched', 'dispatched_on' => $date, 'driver' => $data['driver'] ?? null, 'vehicle' => $data['vehicle'] ?? null,
                'invoice_number' => $order->invoice_number ?? InvoiceNumbers::next((int) substr($date, 0, 4)),
                'invoiced_on' => $date, 'payment_due_on' => Carbon::parse($date)->addDays($order->customer->payment_terms_days)->toDateString(),
            ]);
            $order->recalculate();

            $qty = $order->lines->map(fn ($l) => $this->q($l->packed_quantity) . ' ' . $l->product->unit . ' ' . strtolower($l->product->name) . ($l->grade ? " ({$l->grade})" : ''))->implode(', ');
            app(DiaryRecorder::class)->save([
                'entry_date' => $date, 'activity_type' => 'delivery',
                'title' => ($order->delivery_method === 'pickup' ? 'Collected by ' : 'Dispatched to ') . $order->customer->name . ' – ' . $order->order_number,
                'quantity' => $order->lines->sum('packed_quantity'), 'quantity_unit' => $order->lines->pluck('product.unit')->unique()->count() === 1 ? $order->lines->first()->product->unit : null,
                'notes' => $qty . ($order->vehicle ? ' · vehicle ' . $order->vehicle : ''),
                'workers' => filled($order->driver) ? [['name' => $order->driver]] : [],
            ], null, $user);

            if ($order->delivery_method === 'pickup') {
                $this->deliver($order->fresh(), ['delivered_on' => $date, 'received_by' => $data['received_by'] ?? $data['driver'] ?? null], $user);
            }
        });
    }

    /**
     * The buyer received the goods. Accepted quantities default to what was packed; anything rejected goes back
     * into its lots ("stock") or is written off as spoiled ("waste"). The invoice is recalculated on what was accepted.
     *
     * @param array $data delivered_on, received_by, accepted => [line id => qty], rejects_to => stock|waste, reject_reason
     */
    public function deliver(Order $order, array $data, User $user): void
    {
        if ($order->status !== 'dispatched') {
            throw ValidationException::withMessages(['order' => 'Only a dispatched order can be marked delivered.']);
        }
        DB::transaction(function () use ($order, $data, $user) {
            $date = Carbon::parse($data['delivered_on'])->toDateString();
            foreach ($order->lines()->with('allocations.lot.product', 'product')->get() as $line) {
                $accepted = isset($data['accepted'][$line->id]) && $data['accepted'][$line->id] !== '' ? round((float) $data['accepted'][$line->id], 3) : $line->packed_quantity;
                if ($accepted - $line->packed_quantity > 0.0005 || $accepted < 0) {
                    throw ValidationException::withMessages(['accepted' => "Accepted {$line->label()} must be between 0 and the {$this->q($line->packed_quantity)} {$line->product->unit} sent."]);
                }
                $reject = round($line->packed_quantity - $accepted, 3);
                if ($reject > 0.0005 && blank($data['reject_reason'] ?? null)) {
                    throw ValidationException::withMessages(['reject_reason' => 'Say why the buyer rejected part of the order.']);
                }
                // Put rejects back into the lots they came from, last lot first.
                foreach ($line->allocations->sortByDesc('id') as $a) {
                    if ($reject <= 0.0005) {
                        break;
                    }
                    $back = round(min($reject, $a->quantity - $a->returned), 3);
                    if ($back <= 0) {
                        continue;
                    }
                    $extra = ['customer_id' => $order->customer_id, 'order_id' => $order->id, 'reference' => $order->order_number, 'reason' => $data['reject_reason'], 'user_id' => $user->id];
                    $this->ledger->move($a->lot, 'returned', $back, $date, $extra);
                    if (($data['rejects_to'] ?? 'stock') === 'waste') {
                        $this->ledger->move($a->lot, 'spoiled', $back, $date, $extra);
                    }
                    $a->update(['returned' => round($a->returned + $back, 3)]);
                    $reject = round($reject - $back, 3);
                }
                $line->update(['accepted_quantity' => $accepted]);
            }
            $order->update(['status' => 'delivered', 'delivered_on' => $date, 'received_by' => $data['received_by'] ?? null]);
            $order->unsetRelation('lines');
            $order->recalculate();
        });
    }

    public function cancel(Order $order, string $reason): void
    {
        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['order' => 'A dispatched order cannot be cancelled. Record the buyer\'s rejects on delivery instead.']);
        }
        DB::transaction(function () use ($order, $reason) {
            OrderAllocation::whereIn('order_line_id', $order->lines()->pluck('id'))->delete();
            $order->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason]);
        });
    }

    public function pay(Order $order, array $data, User $user): void
    {
        if (! $order->isInvoiced()) {
            throw ValidationException::withMessages(['amount' => 'Payments are taken against the invoice, which is issued when the order is dispatched.']);
        }
        if ((float) $data['amount'] - $order->balance > 0.004) {
            throw ValidationException::withMessages(['amount' => 'That is more than the balance of ₦' . number_format(max($order->balance, 0), 2) . '.']);
        }
        $order->payments()->create($data + ['created_by' => $user->id]);
    }

    /**
     * Create the draft orders for standing orders that are due (within their lead time).
     *
     * @return Order[]
     */
    public function runStandingOrders($today = null, ?User $user = null): array
    {
        $today = Carbon::parse($today ?? DiaryRecorder::today());
        $made = [];
        foreach (StandingOrder::with('customer')->where('active', true)->get() as $so) {
            $guard = 0;
            while ($so->isDue($today) && $guard++ < 10) {
                $wanted = $so->next_on->toDateString();
                if (! Order::where('standing_order_id', $so->id)->whereDate('wanted_on', $wanted)->exists()) {
                    $made[] = $this->save([
                        'customer_id' => $so->customer_id, 'ordered_on' => $today->toDateString(), 'wanted_on' => $wanted,
                        'delivery_method' => $so->delivery_method, 'delivery_address' => $so->delivery_address, 'standing_order_id' => $so->id,
                        'notes' => trim('Standing order' . ($so->notes ? ': ' . $so->notes : '')),
                        'lines' => collect($so->lines)->map(fn ($l) => ['produce_product_id' => $l['product_id'], 'grade' => $l['grade'] ?? null,
                            'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'] ?? null])->all(),
                    ], null, $user);
                }
                $so->update(['next_on' => $so->next_on->copy()->addDays(max(1, $so->every_days))]);
            }
        }

        return $made;
    }

    /**
     * Demand against stock for each product with open orders or stock in store.
     *
     * @return \Illuminate\Support\Collection rows: product, to_reserve (open order quantity not yet reserved), reserved, on_hand, free, short, orders
     */
    public function demand()
    {
        $open = OrderLine::with('product', 'allocations')->whereHas('order', fn ($q) => $q->whereIn('status', Order::OPEN))->get()->groupBy('produce_product_id');
        $lots = ProduceLot::with('product')->where('on_hand', '>', 0)->where('recalled', false)->where('on_hold', false)->get()->groupBy('produce_product_id');
        $reservedByLot = OrderAllocation::whereHas('line.order', fn ($q) => $q->whereIn('status', Order::RESERVING))->get()->groupBy('produce_lot_id')->map->sum('quantity');

        return $open->keys()->merge($lots->keys())->unique()->map(function ($pid) use ($open, $lots, $reservedByLot) {
            $lines = $open->get($pid, collect());
            $ls = $lots->get($pid, collect());
            $onHand = round($ls->sum('on_hand'), 3);
            $reserved = round($ls->sum(fn ($l) => (float) ($reservedByLot[$l->id] ?? 0)), 3);
            $toReserve = round($lines->sum(fn ($l) => max($l->quantity - $l->reserved(), 0)), 3);
            $free = round(max($onHand - $reserved, 0), 3);

            // Short is worked out grade by grade: free Medium eggs do not fill an order for Large ones.
            $freeByGrade = $ls->groupBy(fn ($l) => (string) $l->grade)->map(fn ($g) => max($g->sum('on_hand') - $g->sum(fn ($l) => (float) ($reservedByLot[$l->id] ?? 0)), 0));
            $short = 0;
            foreach ($lines->whereNotNull('grade')->groupBy('grade') as $grade => $gl) {
                $need = $gl->sum(fn ($l) => max($l->quantity - $l->reserved(), 0));
                $take = min($need, $freeByGrade[$grade] ?? 0);
                $freeByGrade[$grade] = ($freeByGrade[$grade] ?? 0) - $take;
                $short += $need - $take;
            }
            $anyNeed = $lines->whereNull('grade')->sum(fn ($l) => max($l->quantity - $l->reserved(), 0));
            $short += max($anyNeed - $freeByGrade->sum(), 0);

            return ['product' => ($lines->first() ?? $ls->first())->product, 'to_reserve' => $toReserve, 'reserved' => $reserved,
                'on_hand' => $onHand, 'free' => $free, 'short' => round($short, 3), 'orders' => $lines->pluck('order_id')->unique()->count(),
                'grades' => $ls->groupBy('grade')->map(fn ($g) => round($g->sum('on_hand'), 3))];
        })->sortBy(fn ($r) => $r['product']->name)->values();
    }

    private function q($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    }
}
