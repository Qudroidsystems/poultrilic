<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\StoreItem;
use App\Models\Supplier;
use App\Services\DiaryRecorder;
use App\Services\Purchasing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Goods received notes, against a purchase order or for a direct purchase. */
class GoodsReceiptController extends Controller
{
    public function __construct(private Purchasing $buying)
    {
        $this->middleware('permission:View purchases', ['only' => ['index', 'show']]);
        $this->middleware('permission:Receive goods', ['only' => ['create', 'store']]);
    }

    public function index(Request $request)
    {
        return view('purchases.receipts', [
            'pagetitle' => 'Goods received',
            'receipts' => GoodsReceipt::with('supplier', 'order', 'lines')->when($request->filled('supplier'), fn ($q) => $q->where('supplier_id', $request->integer('supplier')))
                ->latest('received_on')->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    /** Direct delivery with no purchase order (bought at the market, emergency purchase…). */
    public function create()
    {
        return view('purchases.receipt-form', [
            'pagetitle' => 'Record a delivery', 'po' => null, 'today' => DiaryRecorder::today(),
            'suppliers' => Supplier::where('active', true)->orderBy('name')->get(),
            'items' => StoreItem::where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $po = $request->filled('purchase_order_id') ? PurchaseOrder::findOrFail($request->integer('purchase_order_id')) : null;
        $data = $request->validate([
            'purchase_order_id' => ['nullable', Rule::exists('purchase_orders', 'id')],
            'supplier_id' => [$po ? 'nullable' : 'required', Rule::exists('suppliers', 'id')],
            'received_on' => 'required|date|before_or_equal:' . DiaryRecorder::today() . ($po ? '|after_or_equal:' . $po->ordered_on->toDateString() : ''),
            'delivery_ref' => 'nullable|string|max:60', 'vehicle' => 'nullable|string|max:40', 'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array',
            'lines.*.purchase_order_line_id' => 'nullable|integer',
            'lines.*.store_item_id' => ['nullable', Rule::exists('store_items', 'id')],
            'lines.*.quantity' => 'nullable|numeric|min:0',
            'lines.*.rejected_quantity' => 'nullable|numeric|min:0',
            'lines.*.reject_reason' => 'nullable|string|max:255',
            'lines.*.unit_cost' => 'nullable|numeric|min:0',
            'lines.*.batch_no' => 'nullable|string|max:60',
            'lines.*.expires_on' => 'nullable|date',
        ]);
        $grn = $this->buying->receive($po, $data, $request->user());

        return redirect()->route('purchases.receipts.show', $grn)->with('success', "{$grn->grn_number} recorded; the goods are in the store.");
    }

    public function show(GoodsReceipt $receipt)
    {
        return view('purchases.receipt-show', ['pagetitle' => $receipt->grn_number, 'grn' => $receipt->load('supplier', 'order', 'lines.item', 'lines.poLine', 'lines.feedPurchase', 'creator')]);
    }
}
