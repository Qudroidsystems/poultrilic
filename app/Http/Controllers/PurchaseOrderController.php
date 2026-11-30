<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\DiaryRecorder;
use App\Services\Purchasing;
use App\Support\FarmSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Purchasing overview and purchase orders. */
class PurchaseOrderController extends Controller
{
    public function __construct(private Purchasing $buying)
    {
        $this->middleware('permission:View purchases', ['only' => ['index', 'show', 'pdf']]);
        $this->middleware('permission:Create purchases', ['only' => ['create', 'store', 'edit', 'update', 'place', 'cancel', 'close']]);
    }

    public function index(Request $request)
    {
        $today = DiaryRecorder::today();
        $status = $request->input('status', 'open');
        $orders = PurchaseOrder::with('supplier', 'lines')
            ->when($status === 'open', fn ($q) => $q->whereIn('status', ['draft', 'ordered', 'part_received']))
            ->when(isset(PurchaseOrder::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when($request->filled('supplier'), fn ($q) => $q->where('supplier_id', $request->integer('supplier')))
            ->orderByRaw("case when status in ('draft','ordered','part_received') then 0 else 1 end")->orderByDesc('ordered_on')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $bills = SupplierBill::with('supplier')->where('status', 'posted')->withSum('payments', 'amount')->get()->filter(fn ($b) => $b->balance > 0.004);
        $open = PurchaseOrder::whereIn('status', PurchaseOrder::OPEN)->get();
        $items = StoreItem::where('active', true)->withSum('batches', 'remaining')->get();
        $expiring = \App\Models\StoreBatch::with('item')->where('remaining', '>', 0)->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', \Carbon\Carbon::parse($today)->addDays(30)->toDateString())->orderBy('expires_on')->get();

        return view('purchases.index', [
            'pagetitle' => 'Purchasing',
            'orders' => $orders, 'status' => $status, 'today' => $today,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'kpi' => [
                'open' => $open->count(), 'open_value' => $open->sum('total'), 'late' => $open->filter(fn ($o) => $o->isLate($today))->count(),
                'drafts' => PurchaseOrder::where('status', 'draft')->count(),
                'owed' => $bills->sum(fn ($b) => $b->balance), 'overdue' => $bills->filter(fn ($b) => $b->isOverdue($today))->sum(fn ($b) => $b->balance),
                'due_week' => $bills->filter(fn ($b) => $b->due_on && $b->due_on->toDateString() <= \Carbon\Carbon::parse($today)->addDays(7)->toDateString())->sum(fn ($b) => $b->balance),
                'store_value' => $items->sum(fn ($i) => $i->value()), 'low' => $items->filter(fn ($i) => $i->isLow()),
                'advances' => (float) \App\Models\SupplierPayment::whereNull('supplier_bill_id')->sum('amount'),
            ],
            'billsDue' => $bills->sortBy(fn ($b) => $b->due_on?->toDateString() ?? '9999')->take(8),
            'expiring' => $expiring,
            'awaitingBill' => GoodsReceipt::with('supplier', 'order')->whereHas('lines.poLine', fn ($q) => $q->whereColumn('billed_quantity', '<', 'received_quantity'))->latest('received_on')->limit(6)->get(),
        ]);
    }

    public function create(Request $request)
    {
        $po = new PurchaseOrder(['ordered_on' => DiaryRecorder::today(), 'supplier_id' => $request->integer('supplier') ?: null]);
        $prefill = [];
        if ($request->boolean('low')) {
            // Reorder everything at or below its reorder level (optionally only items this supplier usually supplies)
            $prefill = StoreItem::where('active', true)->where('is_feed', false)->withSum('batches', 'remaining')->get()
                ->filter(fn ($i) => $i->isLow() && (! $po->supplier_id || ! $i->preferred_supplier_id || $i->preferred_supplier_id === $po->supplier_id))
                ->map(fn ($i) => ['store_item_id' => $i->id, 'quantity' => $i->reorder_quantity ?: max(($i->reorder_level ?? 0) * 2 - $i->onHand(), 1),
                    'unit_price' => $i->lastCost()])->values()->all();
        }

        return view('purchases.order-form', $this->formData($po) + ['pagetitle' => 'New purchase order', 'prefill' => $prefill]);
    }

    public function store(Request $request)
    {
        $po = $this->buying->saveOrder($this->validated($request), null, $request->user());

        return redirect()->route('purchases.orders.show', $po)->with('success', "{$po->po_number} saved as a draft. Place it when it has been sent to the supplier.");
    }

    public function show(PurchaseOrder $order)
    {
        $order->load(['supplier', 'lines.item', 'receipts.lines', 'bills' => fn ($q) => $q->withSum('payments', 'amount'), 'approver', 'creator']);

        return view('purchases.order-show', [
            'pagetitle' => $order->po_number, 'po' => $order, 'today' => DiaryRecorder::today(),
            'needsApproval' => $this->buying->needsApproval($order),
            'limit' => (float) FarmSettings::get('po_approval_limit'),
        ]);
    }

    public function edit(PurchaseOrder $order)
    {
        abort_unless($order->status === 'draft', 403, 'Only a draft purchase order can be edited.');

        return view('purchases.order-form', $this->formData($order->load('lines')) + ['pagetitle' => 'Edit ' . $order->po_number, 'prefill' => []]);
    }

    public function update(Request $request, PurchaseOrder $order)
    {
        $this->buying->saveOrder($this->validated($request), $order, $request->user());

        return redirect()->route('purchases.orders.show', $order)->with('success', 'Purchase order updated.');
    }

    public function place(Request $request, PurchaseOrder $order)
    {
        $this->buying->place($order, $request->user());

        return back()->with('success', 'Order placed. Record the goods when they arrive.');
    }

    public function cancel(Request $request, PurchaseOrder $order)
    {
        $this->buying->cancel($order, $request->validate(['reason' => 'required|string|max:255'])['reason']);

        return back()->with('success', 'Purchase order cancelled.');
    }

    public function close(Request $request, PurchaseOrder $order)
    {
        $this->buying->close($order, $request->validate(['reason' => 'required|string|max:255'])['reason']);

        return back()->with('success', 'Order closed; the rest is no longer expected.');
    }

    public function pdf(PurchaseOrder $order)
    {
        return Pdf::loadView('pdf.purchase-order', ['po' => $order->load('supplier', 'lines', 'approver'), 'business' => [
            'name' => FarmSettings::text('farm_name'), 'address' => FarmSettings::text('farm_address'), 'phone' => FarmSettings::text('farm_phone'),
        ]])->setPaper('a4')->stream($order->po_number . '.pdf');
    }

    private function formData(PurchaseOrder $po): array
    {
        return [
            'po' => $po,
            'suppliers' => Supplier::where('active', true)->orWhere('id', $po->supplier_id)->orderBy('name')->get(),
            'items' => StoreItem::where('active', true)->orderBy('name')->get()->map(fn ($i) => $i->setAttribute('last_cost', $i->lastCost())),
            'categories' => Expense::CATEGORIES, 'enterprises' => Expense::ENTERPRISES,
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')],
            'ordered_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'expected_on' => 'nullable|date|after_or_equal:ordered_on',
            'deliver_to' => 'nullable|string|max:255',
            'delivery_cost' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1',
            'lines.*.store_item_id' => ['nullable', Rule::exists('store_items', 'id')],
            'lines.*.description' => 'nullable|string|max:255',
            'lines.*.quantity' => 'nullable|numeric|min:0',
            'lines.*.unit' => 'nullable|string|max:20',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
            'lines.*.category' => ['nullable', Rule::in(array_keys(Expense::CATEGORIES))],
            'lines.*.enterprise' => ['nullable', Rule::in(array_keys(Expense::ENTERPRISES))],
        ]);
    }
}
