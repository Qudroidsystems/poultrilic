<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\ProducePrice;
use App\Models\ProduceProduct;
use App\Models\SalePayment;
use App\Services\DiaryRecorder;
use App\Services\OrderBook;
use App\Support\FarmSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The order book: wholesale and retail orders for farm produce, filled from produce lots. */
class OrderController extends Controller
{
    public function __construct(private OrderBook $book)
    {
        $this->middleware('permission:View orders', ['only' => ['index', 'show', 'document', 'pickList']]);
        $this->middleware('permission:Create orders', ['only' => ['create', 'store', 'edit', 'update']]);
        $this->middleware('permission:Confirm orders', ['only' => ['confirm', 'reserve', 'reopen', 'cancel']]);
        $this->middleware('permission:Pack and dispatch orders', ['only' => ['pack', 'dispatchOrder', 'deliver']]);
        $this->middleware('permission:Record order payment', ['only' => ['storePayment', 'destroyPayment']]);
    }

    public function index(Request $request)
    {
        $status = $request->input('status', 'open');
        $today = DiaryRecorder::today();
        $orders = Order::with(['customer', 'lines.product'])->withSum('payments', 'amount')
            ->when($status === 'open', fn ($q) => $q->whereIn('status', Order::OPEN))
            ->when($status === 'unpaid', fn ($q) => $q->whereNotNull('invoice_number')->whereRaw('(select coalesce(sum(amount),0) from order_payments where order_payments.order_id = orders.id) < orders.total - 0.004'))
            ->when(isset(Order::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when($request->filled('customer'), fn ($q) => $q->where('customer_id', $request->integer('customer')))
            ->when($request->filled('kind'), fn ($q) => $q->where('customer_kind', $request->input('kind')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('wanted_on', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('wanted_on', '<=', $request->input('to')))
            ->orderByRaw("case when status in ('draft','confirmed','packed') then 0 else 1 end")
            ->orderByRaw('wanted_on is null')->orderBy('wanted_on')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        $open = Order::whereIn('status', Order::OPEN)->get();
        $weekEnd = \Carbon\Carbon::parse($today)->addDays(6)->toDateString();
        $invoiced = Order::whereNotNull('invoice_number')->withSum('payments', 'amount')->get();
        $owed = $invoiced->sum(fn ($o) => max($o->total - (float) $o->payments_sum_amount, 0));
        $overdue = $invoiced->filter(fn ($o) => $o->payment_due_on && $o->payment_due_on->lt($today) && $o->total - (float) $o->payments_sum_amount > 0.004);

        return view('orders.index', [
            'pagetitle' => 'Order book',
            'orders' => $orders, 'status' => $status, 'today' => $today,
            'customers' => Customer::orderBy('name')->get(['id', 'name']),
            'kpi' => [
                'open' => $open->count(), 'open_value' => $open->sum('total'),
                'due_week' => $open->filter(fn ($o) => $o->wanted_on && $o->wanted_on->toDateString() <= $weekEnd)->count(),
                'late' => $open->filter(fn ($o) => $o->wanted_on && $o->wanted_on->toDateString() < $today)->count(),
                'dispatched' => Order::where('status', 'dispatched')->count(),
                'owed' => $owed, 'overdue' => $overdue->sum(fn ($o) => $o->total - (float) $o->payments_sum_amount), 'overdue_n' => $overdue->count(),
            ],
            'demand' => $this->book->demand(),
        ]);
    }

    public function create(Request $request)
    {
        $order = new Order(['ordered_on' => DiaryRecorder::today(), 'delivery_method' => 'delivery', 'customer_id' => $request->integer('customer') ?: null]);

        return view('orders.form', $this->formData($order) + ['pagetitle' => 'New order']);
    }

    public function store(Request $request)
    {
        $order = $this->book->save($this->validated($request), null, $request->user());

        return redirect()->route('orders.show', $order)->with('success', "Order {$order->order_number} saved as a draft. Confirm it to reserve the stock.");
    }

    public function edit(Order $order)
    {
        abort_unless($order->status === 'draft', 403, 'Only a draft order can be edited.');

        return view('orders.form', $this->formData($order->load('lines')) + ['pagetitle' => 'Edit ' . $order->order_number]);
    }

    public function update(Request $request, Order $order)
    {
        $this->book->save($this->validated($request), $order, $request->user());

        return redirect()->route('orders.show', $order)->with('success', 'Order updated.');
    }

    public function show(Order $order)
    {
        $order->load(['customer', 'lines.product', 'lines.allocations.lot', 'payments', 'standingOrder', 'creator']);
        $candidates = in_array($order->status, ['confirmed', 'packed'], true)
            ? $order->lines->mapWithKeys(fn ($l) => [$l->id => $this->book->candidateLots($l, $order->id)])
            : collect();

        return view('orders.show', [
            'pagetitle' => $order->order_number,
            'order' => $order, 'candidates' => $candidates,
            'credit' => $this->book->credit($order->customer, $order->id),
            'today' => DiaryRecorder::today(),
        ]);
    }

    public function confirm(Request $request, Order $order)
    {
        $short = $this->book->confirm($order, $request->user(), $request->boolean('override'));

        return back()->with($short ? 'warning' : 'success', $short
            ? 'Order confirmed. Not enough stock for every line yet – ' . count($short) . ' line(s) are short. Use "Reserve again" when more is harvested.'
            : 'Order confirmed and the stock reserved.');
    }

    public function reserve(Order $order)
    {
        $short = $this->book->reserve($order);

        return back()->with($short ? 'warning' : 'success', $short ? 'Still short on ' . count($short) . ' line(s).' : 'Every line is now fully reserved.');
    }

    public function reopen(Order $order)
    {
        $this->book->reopen($order);

        return redirect()->route('orders.edit', $order)->with('success', 'Order reopened as a draft; its stock reservation was released.');
    }

    public function pack(Request $request, Order $order)
    {
        $request->validate(['picks' => 'required|array', 'picks.*' => 'array', 'picks.*.*' => 'nullable|numeric|min:0']);
        $this->book->pack($order, $request->input('picks'));

        return back()->with('success', 'Packing recorded. Print the delivery note and dispatch when it leaves.');
    }

    public function dispatchOrder(Request $request, Order $order)
    {
        $data = $request->validate([
            'dispatched_on' => 'required|date|before_or_equal:' . DiaryRecorder::today() . '|after_or_equal:' . $order->ordered_on->toDateString(),
            'driver' => 'nullable|string|max:120', 'vehicle' => 'nullable|string|max:40', 'received_by' => 'nullable|string|max:120',
        ]);
        $this->book->dispatch($order, $data, $request->user());
        $order->refresh();

        return back()->with('success', ($order->delivery_method === 'pickup' ? 'Collected. ' : 'Dispatched. ') . "Invoice {$order->invoice_number} issued for ₦" . number_format($order->total, 2) . '.');
    }

    public function deliver(Request $request, Order $order)
    {
        $data = $request->validate([
            'delivered_on' => 'required|date|before_or_equal:' . DiaryRecorder::today() . '|after_or_equal:' . optional($order->dispatched_on)->toDateString(),
            'received_by' => 'nullable|string|max:120',
            'accepted' => 'array', 'accepted.*' => 'nullable|numeric|min:0',
            'rejects_to' => ['nullable', Rule::in(['stock', 'waste'])],
            'reject_reason' => 'nullable|string|max:255',
        ]);
        $this->book->deliver($order, $data, $request->user());

        return back()->with('success', 'Delivery recorded. Invoice total: ₦' . number_format($order->fresh()->total, 2) . '.');
    }

    public function cancel(Request $request, Order $order)
    {
        $data = $request->validate(['cancel_reason' => 'required|string|max:255']);
        $this->book->cancel($order, $data['cancel_reason']);

        return back()->with('success', 'Order cancelled; any reserved stock is free again.');
    }

    public function storePayment(Request $request, Order $order)
    {
        $data = $request->validate([
            'paid_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today(), 'after_or_equal:' . optional($order->invoiced_on)->toDateString()],
            'amount' => 'required|numeric|gt:0|max:999999999999',
            'method' => ['required', Rule::in(array_keys(SalePayment::METHODS))],
            'reference' => 'nullable|string|max:255',
        ]);
        $this->book->pay($order, $data, $request->user());

        return back()->with('success', 'Payment recorded.');
    }

    public function destroyPayment(Order $order, OrderPayment $payment)
    {
        abort_unless($payment->order_id === $order->id, 404);
        $payment->delete();

        return back()->with('success', 'Payment deleted.');
    }

    /** Quotation / order confirmation, delivery note, invoice or a payment receipt as a PDF. */
    public function document(Request $request, Order $order, string $type)
    {
        abort_unless(in_array($type, ['quote', 'delivery-note', 'invoice', 'receipt'], true), 404);
        abort_if($type === 'invoice' && ! $order->isInvoiced(), 404);
        abort_if($type === 'delivery-note' && ! in_array($order->status, ['packed', 'dispatched', 'delivered'], true), 404);
        $order->load(['customer', 'lines.product', 'lines.allocations.lot', 'payments']);
        $payment = $type === 'receipt' ? $order->payments->firstWhere('id', $request->integer('payment')) : null;
        abort_if($type === 'receipt' && ! $payment, 404);
        $name = ['quote' => $order->status === 'draft' ? 'Quote-' . $order->order_number : $order->order_number, 'delivery-note' => 'DN-' . $order->order_number,
            'invoice' => $order->invoice_number, 'receipt' => $payment?->receipt_number][$type];

        return Pdf::loadView('pdf.order', ['order' => $order, 'type' => $type, 'payment' => $payment, 'business' => [
            'name' => FarmSettings::text('farm_name'), 'address' => FarmSettings::text('farm_address'),
            'phone' => FarmSettings::text('farm_phone'), 'footer' => FarmSettings::text('invoice_footer'),
        ]])->setPaper('a4')->stream($name . '.pdf');
    }

    /** Printable pick list for the store: what to take from which lot. */
    public function pickList(Order $order)
    {
        abort_unless(in_array($order->status, ['confirmed', 'packed'], true), 404);

        return view('orders.pick-list', ['order' => $order->load(['customer', 'lines.product', 'lines.allocations.lot.storage'])]);
    }

    private function formData(Order $order): array
    {
        $products = ProduceProduct::where('active', true)->orderBy('name')->get();

        return [
            'order' => $order,
            'customers' => Customer::where('active', true)->orWhere('id', $order->customer_id)->orderBy('name')->get(),
            'products' => $products,
            'prices' => ProducePrice::orderBy('effective_from')->get()->map(fn ($p) => ['p' => $p->produce_product_id, 'k' => $p->customer_kind, 'g' => $p->grade,
                'price' => $p->unit_price, 'from' => $p->effective_from?->toDateString()]),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')],
            'ordered_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'wanted_on' => 'nullable|date|after_or_equal:ordered_on',
            'delivery_method' => ['required', Rule::in(array_keys(Order::METHODS))],
            'delivery_address' => 'nullable|string|max:255',
            'delivery_fee' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'customer_ref' => 'nullable|string|max:60',
            'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1',
            'lines.*.produce_product_id' => ['nullable', Rule::exists('produce_products', 'id')],
            'lines.*.grade' => 'nullable|string|max:30',
            'lines.*.quantity' => 'nullable|numeric|min:0',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
            'lines.*.notes' => 'nullable|string|max:255',
        ]);
    }
}
