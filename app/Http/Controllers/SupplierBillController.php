<?php

namespace App\Http\Controllers;

use App\Models\CropSeason;
use App\Models\Expense;
use App\Models\Flock;
use App\Models\PurchaseOrder;
use App\Models\SalePayment;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Services\DiaryRecorder;
use App\Services\Purchasing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Supplier bills (their invoices to the farm) and the payments against them. */
class SupplierBillController extends Controller
{
    public function __construct(private Purchasing $buying)
    {
        $this->middleware('permission:View purchases', ['only' => ['index', 'show']]);
        $this->middleware('permission:Create purchases', ['only' => ['create', 'store', 'edit', 'update']]);
        $this->middleware('permission:Approve purchases', ['only' => ['post', 'void']]);
        $this->middleware('permission:Record supplier payment', ['only' => ['pay', 'destroyPayment', 'applyAdvance']]);
    }

    public function index(Request $request)
    {
        $today = DiaryRecorder::today();
        $show = $request->input('show', 'unpaid');
        $bills = SupplierBill::with('supplier', 'order')->withSum('payments', 'amount')
            ->when($show === 'draft', fn ($q) => $q->where('status', 'draft'))
            ->when($show === 'unpaid', fn ($q) => $q->where('status', 'posted')->whereRaw('(select coalesce(sum(amount),0) from supplier_payments where supplier_payments.supplier_bill_id = supplier_bills.id) < supplier_bills.total - 0.004'))
            ->when($show === 'paid', fn ($q) => $q->where('status', 'posted')->whereRaw('(select coalesce(sum(amount),0) from supplier_payments where supplier_payments.supplier_bill_id = supplier_bills.id) >= supplier_bills.total - 0.004'))
            ->when($request->filled('supplier'), fn ($q) => $q->where('supplier_id', $request->integer('supplier')))
            ->orderByRaw('due_on is null')->orderBy('due_on')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('purchases.bills', ['pagetitle' => 'Supplier bills', 'bills' => $bills, 'show' => $show, 'today' => $today,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name'])]);
    }

    public function create(Request $request)
    {
        $po = $request->filled('order') ? PurchaseOrder::with('lines', 'supplier')->findOrFail($request->integer('order')) : null;
        $bill = new SupplierBill(['bill_date' => DiaryRecorder::today(), 'supplier_id' => $po?->supplier_id ?? ($request->integer('supplier') ?: null),
            'purchase_order_id' => $po?->id, 'delivery_cost' => $po && ! $po->bills()->where('status', '!=', 'void')->exists() ? $po->delivery_cost : 0]);

        return view('purchases.bill-form', $this->formData($bill) + ['pagetitle' => 'Enter a supplier bill',
            'prefill' => $po ? $this->buying->billableLines($po) : [], 'po' => $po]);
    }

    public function store(Request $request)
    {
        $bill = $this->buying->saveBill($this->validated($request), null, $request->user());

        return redirect()->route('purchases.bills.show', $bill)->with('success', "Bill {$bill->bill_number} saved as a draft. Check it, then post it.");
    }

    public function show(SupplierBill $bill)
    {
        $bill->load(['supplier', 'order', 'lines.item', 'lines.poLine', 'lines.expense', 'payments', 'poster']);

        return view('purchases.bill-show', [
            'pagetitle' => $bill->bill_number, 'bill' => $bill, 'today' => DiaryRecorder::today(),
            'checks' => $bill->status === 'draft' ? $this->buying->checks($bill) : [],
            'advances' => SupplierPayment::where('supplier_id', $bill->supplier_id)->whereNull('supplier_bill_id')->get(),
        ]);
    }

    public function edit(SupplierBill $bill)
    {
        abort_unless($bill->status === 'draft', 403, 'Only a draft bill can be edited.');
        $bill->load('lines');

        return view('purchases.bill-form', $this->formData($bill) + ['pagetitle' => 'Edit ' . $bill->bill_number, 'po' => $bill->order,
            'prefill' => $bill->lines->map(fn ($l) => $l->only(['purchase_order_line_id', 'store_item_id', 'description', 'quantity', 'unit', 'unit_price', 'category', 'enterprise', 'flock_id', 'crop_season_id']))->all()]);
    }

    public function update(Request $request, SupplierBill $bill)
    {
        $this->buying->saveBill($this->validated($request), $bill, $request->user());

        return redirect()->route('purchases.bills.show', $bill)->with('success', 'Bill updated.');
    }

    public function post(Request $request, SupplierBill $bill)
    {
        $this->buying->post($bill, $request->user(), $request->boolean('accept'));

        return back()->with('success', 'Bill posted: ₦' . number_format($bill->fresh()->total, 2) . ' is now owed to ' . $bill->supplier->name . '.');
    }

    public function void(SupplierBill $bill)
    {
        $this->buying->void($bill);

        return back()->with('success', 'Bill voided.');
    }

    public function pay(Request $request, Supplier $supplier)
    {
        $data = $request->validate([
            'supplier_bill_id' => ['nullable', Rule::exists('supplier_bills', 'id')->where('supplier_id', $supplier->id)],
            'paid_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'amount' => 'required|numeric|gt:0',
            'method' => ['required', Rule::in(array_keys(SalePayment::METHODS))],
            'reference' => 'nullable|string|max:255', 'notes' => 'nullable|string|max:255',
        ]);
        $bill = ! empty($data['supplier_bill_id']) ? SupplierBill::find($data['supplier_bill_id']) : null;
        unset($data['supplier_bill_id']);
        $p = $this->buying->pay($supplier, $data, $bill, $request->user());

        return back()->with('success', "Payment {$p->voucher_number} recorded" . ($bill ? " against {$bill->bill_number}." : ' as an advance.'));
    }

    public function destroyPayment(SupplierPayment $payment)
    {
        $payment->delete();

        return back()->with('success', 'Payment deleted.');
    }

    public function applyAdvance(Request $request, SupplierBill $bill)
    {
        $payment = SupplierPayment::findOrFail($request->validate(['payment_id' => 'required|integer'])['payment_id']);
        $this->buying->applyAdvance($payment, $bill);

        return back()->with('success', 'Advance applied to this bill.');
    }

    private function formData(SupplierBill $bill): array
    {
        return [
            'bill' => $bill,
            'suppliers' => Supplier::where('active', true)->orWhere('id', $bill->supplier_id)->orderBy('name')->get(),
            'items' => StoreItem::where('active', true)->orderBy('name')->get(),
            'orders' => PurchaseOrder::with('supplier')->whereIn('status', ['ordered', 'part_received', 'received', 'closed'])->latest('ordered_on')->limit(50)->get(),
            'categories' => Expense::CATEGORIES, 'enterprises' => Expense::ENTERPRISES,
            'flocks' => Flock::orderBy('name')->get(['id', 'name']),
            'seasons' => CropSeason::orderByDesc('id')->get(['id', 'name']),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')],
            'purchase_order_id' => ['nullable', Rule::exists('purchase_orders', 'id')],
            'supplier_invoice_no' => 'nullable|string|max:60',
            'bill_date' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'due_on' => 'nullable|date|after_or_equal:bill_date',
            'delivery_cost' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1',
            'lines.*.purchase_order_line_id' => 'nullable|integer',
            'lines.*.store_item_id' => ['nullable', Rule::exists('store_items', 'id')],
            'lines.*.description' => 'nullable|string|max:255',
            'lines.*.quantity' => 'nullable|numeric|min:0',
            'lines.*.unit' => 'nullable|string|max:20',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
            'lines.*.category' => ['nullable', Rule::in(array_keys(Expense::CATEGORIES))],
            'lines.*.enterprise' => ['nullable', Rule::in(array_keys(Expense::ENTERPRISES))],
            'lines.*.flock_id' => ['nullable', Rule::exists('flocks', 'id')],
            'lines.*.crop_season_id' => ['nullable', Rule::exists('crop_seasons', 'id')],
        ]);
    }
}
