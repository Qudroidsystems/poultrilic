<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\StoreBatch;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\FarmSettings;
use App\Support\Sequence;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buying for the farm: purchase order (draft → ordered, approval above a limit) → goods received note
 * (accepted and turned-back quantities, batch numbers, expiry; goods go into the store) → supplier bill
 * (checked against what was ordered and received, then posted) → payments, including advances.
 */
class Purchasing
{
    /** Price differences between the order and the bill smaller than this share are ignored. */
    public const PRICE_TOLERANCE = 0.01;

    public function __construct(private InputStore $store)
    {
    }

    // ---------------------------------------------------------------- purchase orders

    /** @param array $data supplier_id, ordered_on, expected_on, deliver_to, delivery_cost, notes, lines => [store_item_id|description, quantity, unit_price, unit, category, enterprise] */
    public function saveOrder(array $data, ?PurchaseOrder $po, ?User $user): PurchaseOrder
    {
        if ($po && $po->status !== 'draft') {
            throw ValidationException::withMessages(['order' => 'Only a draft purchase order can be changed.']);
        }
        $lines = $this->cleanLines($data['lines'] ?? []);

        return DB::transaction(function () use ($data, $po, $user, $lines) {
            $fields = collect($data)->only(['supplier_id', 'ordered_on', 'expected_on', 'deliver_to', 'notes'])->all() + ['delivery_cost' => (float) ($data['delivery_cost'] ?? 0)];
            if ($po) {
                $po->update($fields);
                $po->lines()->delete();
            } else {
                $po = PurchaseOrder::create($fields + ['po_number' => Sequence::next('purchase_orders', 'po_number', 'PO', (int) substr($fields['ordered_on'], 0, 4)),
                    'status' => 'draft', 'created_by' => $user?->id]);
            }
            foreach ($lines as $l) {
                $po->lines()->create($l);
            }
            $po->recalculate();

            return $po->fresh(['lines.item', 'supplier']);
        });
    }

    public function needsApproval(PurchaseOrder $po): bool
    {
        return $po->total > (float) FarmSettings::get('po_approval_limit');
    }

    /** Mark the order as placed with the supplier. Orders above the approval limit need someone who can approve purchases. */
    public function place(PurchaseOrder $po, User $user): void
    {
        if ($po->status !== 'draft') {
            throw ValidationException::withMessages(['order' => 'This order has already been placed.']);
        }
        if ($this->needsApproval($po) && ! $user->can('Approve purchases')) {
            throw ValidationException::withMessages(['order' => 'Orders above ₦' . number_format((float) FarmSettings::get('po_approval_limit')) . ' need approval by the farm manager or accountant.']);
        }
        $po->update(['status' => 'ordered', 'approved_by' => $user->id, 'approved_at' => now()]);
    }

    public function cancel(PurchaseOrder $po, string $reason): void
    {
        if (! in_array($po->status, ['draft', 'ordered'], true) || $po->receipts()->exists()) {
            throw ValidationException::withMessages(['order' => 'Goods have already been received on this order; close it instead.']);
        }
        $po->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason]);
    }

    /** Stop waiting for the rest of a part-received order. */
    public function close(PurchaseOrder $po, string $reason): void
    {
        if ($po->status !== 'part_received') {
            throw ValidationException::withMessages(['order' => 'Only a part-received order can be closed.']);
        }
        $po->update(['status' => 'closed', 'cancel_reason' => $reason]);
    }

    // ---------------------------------------------------------------- goods received

    /**
     * Record a delivery. With a purchase order, lines refer to its lines; without one (a direct purchase), lines name store items.
     *
     * @param array $data received_on, delivery_ref, vehicle, notes, supplier_id (no PO),
     *                    lines => [purchase_order_line_id|store_item_id, description, quantity (accepted), rejected_quantity, reject_reason, unit_cost, batch_no, expires_on]
     */
    public function receive(?PurchaseOrder $po, array $data, User $user): GoodsReceipt
    {
        if ($po && ! in_array($po->status, PurchaseOrder::OPEN, true)) {
            throw ValidationException::withMessages(['order' => $po->status === 'draft' ? 'Place the order before receiving against it.' : 'This order is ' . strtolower($po->statusLabel()) . '.']);
        }
        $date = Carbon::parse($data['received_on'])->toDateString();

        return DB::transaction(function () use ($po, $data, $user, $date) {
            $supplier = $po ? $po->supplier : Supplier::findOrFail($data['supplier_id']);
            $grn = GoodsReceipt::create([
                'grn_number' => Sequence::next('goods_receipts', 'grn_number', 'GRN', (int) substr($date, 0, 4)),
                'supplier_id' => $supplier->id, 'purchase_order_id' => $po?->id, 'received_on' => $date,
                'delivery_ref' => $data['delivery_ref'] ?? null, 'vehicle' => $data['vehicle'] ?? null, 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
            $any = false;
            foreach ($data['lines'] ?? [] as $i => $l) {
                $accepted = round((float) ($l['quantity'] ?? 0), 3);
                $rejected = round((float) ($l['rejected_quantity'] ?? 0), 3);
                if ($accepted <= 0 && $rejected <= 0) {
                    continue;
                }
                if ($accepted < 0 || $rejected < 0) {
                    throw ValidationException::withMessages(["lines.$i.quantity" => 'Quantities cannot be negative.']);
                }
                $poLine = null;
                if ($po) {
                    $poLine = $po->lines()->find($l['purchase_order_line_id'] ?? null) ?? throw ValidationException::withMessages(['lines' => 'A line is not on this order.']);
                    if ($accepted - $poLine->outstanding() > 0.0005) {
                        throw ValidationException::withMessages(["lines.$i.quantity" => "Only {$this->q($poLine->outstanding())} {$poLine->unit} of {$poLine->description} is still due on this order. Record extra goods as a separate delivery."]);
                    }
                }
                $item = $poLine?->item ?? (! empty($l['store_item_id']) ? StoreItem::find($l['store_item_id']) : null);
                if (! $po && ! $item) {
                    throw ValidationException::withMessages(["lines.$i.store_item_id" => 'Choose the store item received.']);
                }
                if ($rejected > 0 && blank($l['reject_reason'] ?? null)) {
                    throw ValidationException::withMessages(["lines.$i.reject_reason" => 'Say why goods were turned back.']);
                }
                if ($item && ! $item->is_feed && $accepted > 0 && in_array($item->category, ['drugs', 'fungicide', 'insecticide', 'seeds'], true) && empty($l['expires_on'])) {
                    throw ValidationException::withMessages(["lines.$i.expires_on" => "Enter the expiry date printed on the {$item->name}."]);
                }
                $line = $grn->lines()->create([
                    'purchase_order_line_id' => $poLine?->id, 'store_item_id' => $item?->id,
                    'description' => $poLine?->description ?? $item?->name ?? ($l['description'] ?? 'Goods'),
                    'quantity' => $accepted, 'rejected_quantity' => $rejected, 'reject_reason' => $l['reject_reason'] ?? null,
                    'unit_cost' => isset($l['unit_cost']) && $l['unit_cost'] !== '' && $l['unit_cost'] !== null ? (float) $l['unit_cost'] : ($poLine?->unit_price ?? 0),
                    'batch_no' => $l['batch_no'] ?? null, 'expires_on' => $l['expires_on'] ?? null,
                ]);
                $poLine?->update(['received_quantity' => round($poLine->received_quantity + $accepted, 3)]);
                $this->store->receive($line->fresh(['item', 'receipt']), $date, $supplier->name, $user);
                $any = true;
            }
            if (! $any) {
                throw ValidationException::withMessages(['lines' => 'Enter the quantity received on at least one line.']);
            }
            if ($po) {
                $po->load('lines');
                $done = $po->lines->every(fn ($l) => $l->outstanding() <= 0.0005);
                $po->update(['status' => $done ? 'received' : 'part_received']);
            }

            return $grn->fresh(['lines.item']);
        });
    }

    // ---------------------------------------------------------------- supplier bills

    /** Lines to bill for an order: everything received and not yet billed, at the order price; services as ordered. */
    public function billableLines(PurchaseOrder $po): array
    {
        return $po->lines->map(function (PurchaseOrderLine $l) {
            $qty = $l->isStock() ? $l->received_quantity - $l->billed_quantity : $l->quantity - $l->billed_quantity;

            return ['purchase_order_line_id' => $l->id, 'store_item_id' => $l->store_item_id, 'description' => $l->description, 'quantity' => round(max($qty, 0), 3),
                'unit' => $l->unit, 'unit_price' => $l->unit_price, 'category' => $l->category, 'enterprise' => $l->enterprise];
        })->filter(fn ($l) => $l['quantity'] > 0)->values()->all();
    }

    public function saveBill(array $data, ?SupplierBill $bill, ?User $user): SupplierBill
    {
        if ($bill && $bill->status !== 'draft') {
            throw ValidationException::withMessages(['bill' => 'A posted bill cannot be changed. Void it and enter it again.']);
        }
        $supplier = Supplier::findOrFail($data['supplier_id']);
        $lines = collect($data['lines'] ?? [])->filter(fn ($l) => (float) ($l['quantity'] ?? 0) > 0 && (! empty($l['description']) || ! empty($l['store_item_id']) || ! empty($l['purchase_order_line_id'])))->values();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line with a quantity.']);
        }

        return DB::transaction(function () use ($data, $bill, $user, $supplier, $lines) {
            $fields = collect($data)->only(['supplier_id', 'supplier_invoice_no', 'purchase_order_id', 'bill_date', 'notes'])->all();
            $fields['delivery_cost'] = (float) ($data['delivery_cost'] ?? 0);
            $fields['due_on'] = ($data['due_on'] ?? null) ?: Carbon::parse($fields['bill_date'])->addDays($supplier->payment_terms_days)->toDateString();
            if ($bill) {
                $bill->update($fields);
                $bill->lines()->delete();
            } else {
                $bill = SupplierBill::create($fields + ['bill_number' => Sequence::next('supplier_bills', 'bill_number', 'BILL', (int) substr($fields['bill_date'], 0, 4)),
                    'status' => 'draft', 'created_by' => $user?->id]);
            }
            foreach ($lines as $l) {
                $poLine = ! empty($l['purchase_order_line_id']) ? PurchaseOrderLine::find($l['purchase_order_line_id']) : null;
                $item = $poLine?->item ?? (! empty($l['store_item_id']) ? StoreItem::find($l['store_item_id']) : null);
                $qty = round((float) $l['quantity'], 3);
                $price = (float) ($l['unit_price'] ?? 0);
                $bill->lines()->create([
                    'purchase_order_line_id' => $poLine?->id, 'store_item_id' => $item?->id,
                    'description' => ($l['description'] ?? null) ?: ($poLine?->description ?? $item?->name),
                    'quantity' => $qty, 'unit' => ($l['unit'] ?? null) ?: ($poLine?->unit ?? $item?->unit), 'unit_price' => $price, 'amount' => round($qty * $price, 2),
                    'category' => $item ? $item->category : (($l['category'] ?? null) ?: 'other'),
                    'enterprise' => ($l['enterprise'] ?? null) ?: ($item?->enterprise ?? 'general'),
                    'flock_id' => ($l['flock_id'] ?? null) ?: null, 'crop_season_id' => ($l['crop_season_id'] ?? null) ?: null,
                ]);
            }
            $bill->recalculate();

            return $bill->fresh(['lines.item', 'lines.poLine', 'supplier']);
        });
    }

    /**
     * Check a bill against its order and deliveries.
     *
     * @return array<int, string> line id (0 = whole bill) => problem
     */
    public function checks(SupplierBill $bill): array
    {
        $out = [];
        foreach ($bill->lines()->with('poLine', 'item')->get() as $l) {
            if ($l->item && ! $l->poLine) {
                $out[$l->id] = 'Store item billed without a purchase order: make sure it was received (Goods received › direct delivery).';
                continue;
            }
            if (! $l->poLine) {
                continue;
            }
            $billedElsewhere = $l->poLine->billed_quantity;
            $limit = $l->poLine->isStock() ? $l->poLine->received_quantity : $l->poLine->quantity;
            if ($l->quantity + $billedElsewhere - $limit > 0.0005) {
                $out[$l->id] = sprintf('Billed %s %s but only %s %s %s%s.', $this->q($l->quantity), $l->unit, $this->q(max($limit - $billedElsewhere, 0)), $l->unit,
                    $l->poLine->isStock() ? 'received and not yet billed' : 'ordered and not yet billed', $billedElsewhere > 0 ? ' (' . $this->q($billedElsewhere) . ' already billed)' : '');
            } elseif ($l->poLine->unit_price > 0 && abs($l->unit_price - $l->poLine->unit_price) / $l->poLine->unit_price > self::PRICE_TOLERANCE) {
                $out[$l->id] = sprintf('Price ₦%s differs from the order price ₦%s.', number_format($l->unit_price, 2), number_format($l->poLine->unit_price, 2));
            }
        }
        if ($bill->supplier_invoice_no && SupplierBill::where('supplier_id', $bill->supplier_id)->where('supplier_invoice_no', $bill->supplier_invoice_no)
            ->where('id', '!=', $bill->id)->where('status', '!=', 'void')->exists()) {
            $out[0] = "Invoice {$bill->supplier_invoice_no} from this supplier has already been entered.";
        }

        return $out;
    }

    /**
     * Post a bill: the farm now owes it. Services and one-off goods become expenses now; store goods were costed
     * on receipt and become expenses when issued. If the billed price differs from the price the goods were
     * received at, the store batches (and feed purchases) still on hand take the billed price.
     */
    public function post(SupplierBill $bill, User $user, bool $acceptWarnings = false): void
    {
        if ($bill->status !== 'draft') {
            throw ValidationException::withMessages(['bill' => 'This bill is already ' . $bill->status . '.']);
        }
        $warnings = $this->checks($bill);
        if ($warnings && ! $acceptWarnings) {
            throw ValidationException::withMessages(['bill' => 'Check the flagged lines, then tick "post anyway" if the bill is right.']);
        }
        DB::transaction(function () use ($bill, $user) {
            $bill->load('lines.poLine', 'lines.item', 'supplier');
            foreach ($bill->lines as $l) {
                $l->poLine?->update(['billed_quantity' => round($l->poLine->billed_quantity + $l->quantity, 3)]);
                if ($l->item) {
                    if ($l->poLine) {
                        $this->reprice($l->poLine, $l->unit_price);
                    }
                    continue;
                }
                $e = Expense::create(['enterprise' => $l->enterprise ?: 'general', 'flock_id' => $l->flock_id, 'crop_season_id' => $l->crop_season_id,
                    'expense_date' => $bill->bill_date->toDateString(), 'category' => $l->category ?: 'other', 'description' => $l->description . ' (' . $bill->bill_number . ')',
                    'vendor' => $bill->supplier->name, 'quantity' => $l->quantity, 'unit' => $l->unit, 'unit_cost' => $l->unit_price, 'amount' => $l->amount,
                    'supplier_bill_id' => $bill->id, 'created_by' => $user->id]);
                $l->update(['expense_id' => $e->id]);
            }
            if ($bill->delivery_cost > 0) {
                Expense::create(['enterprise' => 'general', 'expense_date' => $bill->bill_date->toDateString(), 'category' => 'transport',
                    'description' => 'Delivery charge (' . $bill->bill_number . ')', 'vendor' => $bill->supplier->name, 'amount' => $bill->delivery_cost,
                    'supplier_bill_id' => $bill->id, 'created_by' => $user->id]);
            }
            $bill->update(['status' => 'posted', 'posted_at' => now(), 'posted_by' => $user->id]);
        });
    }

    /** Undo a posted bill that has no payments: its expenses are removed and the order lines can be billed again. */
    public function void(SupplierBill $bill): void
    {
        if ($bill->payments()->exists()) {
            throw ValidationException::withMessages(['bill' => 'Move or delete the payments on this bill first.']);
        }
        DB::transaction(function () use ($bill) {
            if ($bill->status === 'posted') {
                foreach ($bill->lines()->with('poLine')->get() as $l) {
                    $l->poLine?->update(['billed_quantity' => round(max($l->poLine->billed_quantity - $l->quantity, 0), 3)]);
                    if ($l->expense_id) {
                        Expense::whereKey($l->expense_id)->delete();
                        $l->update(['expense_id' => null]);
                    }
                }
                Expense::where('supplier_bill_id', $bill->id)->delete();
            }
            $bill->update(['status' => 'void']);
        });
    }

    public function pay(Supplier $supplier, array $data, ?SupplierBill $bill, User $user): SupplierPayment
    {
        if ($bill) {
            if ($bill->status !== 'posted') {
                throw ValidationException::withMessages(['amount' => 'Post the bill before paying it.']);
            }
            if ((float) $data['amount'] - $bill->balance > 0.004) {
                throw ValidationException::withMessages(['amount' => 'That is more than the ₦' . number_format(max($bill->balance, 0), 2) . ' still owed on this bill. Record the rest as an advance.']);
            }
        }

        return SupplierPayment::create($data + ['supplier_id' => $supplier->id, 'supplier_bill_id' => $bill?->id, 'created_by' => $user->id]);
    }

    /** Use an advance (payment not yet against a bill) to settle a bill. */
    public function applyAdvance(SupplierPayment $payment, SupplierBill $bill): void
    {
        if ($payment->supplier_bill_id || $payment->supplier_id !== $bill->supplier_id || $bill->status !== 'posted') {
            throw ValidationException::withMessages(['advance' => 'That advance cannot be used on this bill.']);
        }
        if ($payment->amount - $bill->balance > 0.004) {
            // Split the advance: the part needed settles the bill, the rest stays as an advance.
            $rest = round($payment->amount - $bill->balance, 2);
            DB::transaction(function () use ($payment, $bill, $rest) {
                SupplierPayment::create($payment->only(['supplier_id', 'paid_on', 'method', 'reference', 'created_by']) + ['amount' => $rest, 'notes' => 'Rest of advance ' . $payment->voucher_number]);
                $payment->update(['amount' => $bill->balance, 'supplier_bill_id' => $bill->id]);
            });

            return;
        }
        $payment->update(['supplier_bill_id' => $bill->id]);
    }

    /** Bills, payments and what is owed, with the unpaid bills by age. */
    public function statement(Supplier $supplier, string $from, string $to): array
    {
        $entries = collect();
        foreach ($supplier->bills()->where('status', 'posted')->get() as $b) {
            $entries->push(['date' => $b->bill_date, 'ref' => $b->bill_number, 'detail' => 'Bill' . ($b->supplier_invoice_no ? ' – their invoice ' . $b->supplier_invoice_no : ''),
                'billed' => $b->total, 'paid' => 0.0, 'url' => route('purchases.bills.show', $b), 's' => 0]);
        }
        foreach ($supplier->payments()->with('bill')->get() as $p) {
            $entries->push(['date' => $p->paid_on, 'ref' => $p->voucher_number, 'detail' => ($p->bill ? 'Payment for ' . $p->bill->bill_number : 'Advance / on account') . ' · ' . $p->method_label . ($p->reference ? ' · ' . $p->reference : ''),
                'billed' => 0.0, 'paid' => $p->amount, 'url' => $p->bill ? route('purchases.bills.show', $p->bill) : route('suppliers.show', $supplier), 's' => 1]);
        }
        $entries = $entries->sortBy(fn ($e) => $e['date']->format('Ymd') . $e['s'] . $e['ref'])->values();
        $opening = round($entries->filter(fn ($e) => $e['date']->toDateString() < $from)->sum(fn ($e) => $e['billed'] - $e['paid']), 2);
        $bal = $opening;
        $rows = $entries->filter(fn ($e) => $e['date']->toDateString() >= $from && $e['date']->toDateString() <= $to)->values()
            ->map(function ($e) use (&$bal) {
                $bal = round($bal + $e['billed'] - $e['paid'], 2);

                return $e + ['balance' => $bal];
            });
        $open = $supplier->bills()->where('status', 'posted')->withSum('payments', 'amount')->orderBy('due_on')->get()->filter(fn ($b) => $b->balance > 0.004);
        $advances = round((float) $supplier->payments()->whereNull('supplier_bill_id')->sum('amount'), 2);

        return ['opening' => $opening, 'rows' => $rows, 'closing' => $bal, 'open' => $open, 'advances' => $advances,
            'overdue' => round($open->filter(fn ($b) => $b->isOverdue($to))->sum(fn ($b) => $b->balance), 2)];
    }

    // ---------------------------------------------------------------- helpers

    /** Store batches and feed purchases still carrying the received price take the billed price. */
    private function reprice(PurchaseOrderLine $poLine, float $price): void
    {
        foreach (\App\Models\GoodsReceiptLine::where('purchase_order_line_id', $poLine->id)->with('feedPurchase')->get() as $gl) {
            if (abs($gl->unit_cost - $price) < 0.005) {
                continue;
            }
            $old = $gl->unit_cost;
            $gl->update(['unit_cost' => $price]);
            foreach (StoreBatch::where('goods_receipt_line_id', $gl->id)->with('item')->get() as $batch) {
                $batch->update(['unit_cost' => $price]);
                // Stock from this batch already issued was charged at the old price: charge the difference to the same users.
                foreach (\App\Models\StoreMovement::where('store_batch_id', $batch->id)->where('quantity', '<', 0)->get() as $m) {
                    $delta = round(-$m->quantity * ($price - $old), 2);
                    if (abs($delta) < 0.005) {
                        continue;
                    }
                    $e = Expense::create(['enterprise' => $m->enterprise ?? $batch->item->enterprise, 'flock_id' => $m->flock_id, 'crop_season_id' => $m->crop_season_id,
                        'expense_date' => now()->toDateString(), 'category' => $batch->item->category,
                        'description' => 'Price change on ' . rtrim(rtrim(number_format(-$m->quantity, 3), '0'), '.') . ' ' . $batch->item->unit . ' ' . $batch->item->name . ' already used (bill price ₦' . number_format($price, 2) . ')',
                        'amount' => $delta]);
                    \App\Models\StoreMovement::create(['store_item_id' => $batch->store_item_id, 'store_batch_id' => $batch->id, 'type' => 'revalued', 'quantity' => 0,
                        'unit_cost' => $price - $old, 'moved_on' => now()->toDateString(), 'enterprise' => $m->enterprise, 'flock_id' => $m->flock_id,
                        'crop_season_id' => $m->crop_season_id, 'expense_id' => $e->id, 'reason' => 'Bill price differs from received price']);
                }
            }
            if ($gl->feedPurchase) {
                $gl->feedPurchase->update(['cost_per_bag' => $price]);
                $gl->feedPurchase->syncExpense();
            }
        }
    }

    private function cleanLines(array $lines): array
    {
        $out = [];
        foreach ($lines as $i => $l) {
            $qty = (float) ($l['quantity'] ?? 0);
            if ($qty <= 0 || (empty($l['store_item_id']) && blank($l['description'] ?? null))) {
                continue;
            }
            $item = ! empty($l['store_item_id']) ? StoreItem::find($l['store_item_id']) : null;
            $out[] = ['store_item_id' => $item?->id, 'description' => ($l['description'] ?? null) ?: $item?->name, 'quantity' => round($qty, 3),
                'unit' => ($l['unit'] ?? null) ?: $item?->unit, 'unit_price' => (float) ($l['unit_price'] ?? 0),
                'category' => $item ? $item->category : (($l['category'] ?? null) ?: 'other'), 'enterprise' => ($l['enterprise'] ?? null) ?: ($item?->enterprise ?? 'general')];
        }
        if (! $out) {
            throw ValidationException::withMessages(['lines' => 'Add at least one item with a quantity.']);
        }

        return $out;
    }

    private function q($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    }
}
