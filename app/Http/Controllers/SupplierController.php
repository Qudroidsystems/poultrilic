<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceiptLine;
use App\Models\Supplier;
use App\Services\DiaryRecorder;
use App\Services\Purchasing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:View purchases', ['only' => ['index', 'show']]);
        $this->middleware('permission:Create purchases', ['only' => ['store', 'update', 'destroy']]);
    }

    public function index(Request $request)
    {
        $suppliers = Supplier::when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . $request->input('q') . '%')->orWhere('phone', 'like', '%' . $request->input('q') . '%')))
            ->when($request->filled('kind'), fn ($q) => $q->where('kind', $request->input('kind')))
            ->withSum(['bills as billed' => fn ($q) => $q->where('status', 'posted')], 'total')->withSum('payments as paid', 'amount')
            ->orderByDesc('active')->orderBy('name')->paginate(30)->withQueryString();

        return view('purchases.suppliers', ['pagetitle' => 'Suppliers', 'suppliers' => $suppliers, 'kinds' => Supplier::KINDS]);
    }

    public function store(Request $request)
    {
        $s = Supplier::create($this->validated($request));

        return redirect()->route('suppliers.show', $s)->with('success', 'Supplier added.');
    }

    public function show(Request $request, Supplier $supplier, Purchasing $buying)
    {
        $to = $request->input('to', DiaryRecorder::today());
        $from = $request->input('from', \Carbon\Carbon::parse($to)->subDays(89)->toDateString());

        return view('purchases.supplier-show', [
            'pagetitle' => $supplier->name, 'supplier' => $supplier, 'from' => $from, 'to' => $to, 'today' => DiaryRecorder::today(),
            'statement' => $buying->statement($supplier, $from, $to),
            'orders' => $supplier->purchaseOrders()->latest('ordered_on')->latest('id')->limit(10)->get(),
            'prices' => GoodsReceiptLine::with('item', 'receipt')->whereHas('receipt', fn ($q) => $q->where('supplier_id', $supplier->id))
                ->whereNotNull('store_item_id')->latest('id')->limit(40)->get()->groupBy('store_item_id'),
            'kinds' => Supplier::KINDS,
            'bills' => $supplier->bills()->where('status', 'posted')->withSum('payments', 'amount')->get()->filter(fn ($b) => $b->balance > 0.004),
        ]);
    }

    public function update(Request $request, Supplier $supplier)
    {
        $supplier->update($this->validated($request));

        return back()->with('success', 'Supplier updated.');
    }

    public function destroy(Supplier $supplier)
    {
        if ($supplier->purchaseOrders()->exists() || $supplier->bills()->exists() || $supplier->payments()->exists()) {
            return back()->withErrors(['supplier' => 'This supplier has orders, bills or payments. Mark them inactive instead.']);
        }
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('success', 'Supplier removed.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'kind' => ['required', Rule::in(array_keys(Supplier::KINDS))],
            'contact_person' => 'nullable|string|max:255', 'phone' => 'nullable|string|max:40', 'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:255', 'bank_name' => 'nullable|string|max:255', 'account_name' => 'nullable|string|max:255',
            'account_number' => 'nullable|digits_between:6,20', 'payment_terms_days' => 'nullable|integer|min:0|max:365', 'notes' => 'nullable|string|max:255',
        ]);
        $data['payment_terms_days'] = (int) ($data['payment_terms_days'] ?? 0);
        if ($request->has('active')) {
            $data['active'] = $request->boolean('active');
        }

        return $data;
    }
}
