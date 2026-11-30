<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Flock;
use App\Models\LandUnit;
use App\Models\ProduceLot;
use App\Models\ProduceMovement;
use App\Models\ProduceProduct;
use App\Services\DiaryRecorder;
use App\Services\ProduceLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The farm produce register: stock on hand by product and grade, lots, movements, labels and products. */
class ProduceController extends Controller
{
    public function __construct(private ProduceLedger $ledger)
    {
        $this->middleware('permission:View produce', ['only' => ['index', 'show', 'labels']]);
        $this->middleware('permission:Move produce', ['only' => ['move', 'recall']]);
        $this->middleware('permission:Record harvest', ['only' => ['storeLot']]);
        $this->middleware('permission:Manage produce products', ['only' => ['storeProduct', 'updateProduct']]);
    }

    public function index(Request $request)
    {
        $products = ProduceProduct::orderBy('name')->get();
        $productId = $request->integer('product') ?: null;
        $lots = ProduceLot::with(['product', 'plot.variety', 'season', 'flock', 'storage'])
            ->when($productId, fn ($q) => $q->where('produce_product_id', $productId))
            ->when($request->input('show', 'in_stock') === 'in_stock', fn ($q) => $q->where('on_hand', '>', 0))
            ->orderBy('produced_on')->orderBy('id')->paginate(50)->withQueryString();
        $stock = ProduceLot::with('product')->where('on_hand', '>', 0)->get()
            ->groupBy('produce_product_id')->map(fn ($g) => ['product' => $g->first()->product, 'total' => $g->sum('on_hand'),
                'grades' => $g->groupBy('grade')->map->sum('on_hand'), 'oldest' => $g->min('produced_on'), 'lots' => $g->count()]);

        return view('produce.index', [
            'pagetitle' => 'Produce register',
            'products' => $products, 'productId' => $productId, 'show' => $request->input('show', 'in_stock'),
            'lots' => $lots, 'stock' => $stock,
            'recent' => ProduceMovement::with(['lot.product', 'customer', 'user'])->latest('moved_on')->latest('id')->limit(15)->get(),
            'flocks' => Flock::orderBy('name')->get(['id', 'name']),
            'stores' => LandUnit::where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(ProduceLot $lot)
    {
        $lot->load(['product', 'movements.customer', 'movements.user', 'plot.variety', 'season', 'flock', 'storage']);

        return view('produce.show', [
            'pagetitle' => 'Lot ' . $lot->lot_code,
            'lot' => $lot,
            'customers' => Customer::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function move(Request $request, ProduceLot $lot)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_diff(array_keys(ProduceMovement::TYPES), ['harvested']))],
            'quantity' => 'required|numeric|min:0',
            'moved_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'customer_id' => ['nullable', Rule::exists('customers', 'id')],
            'unit_price' => 'nullable|numeric|min:0',
            'reference' => 'nullable|string|max:120',
            'reason' => 'nullable|string|max:255',
        ]);
        if (in_array($data['type'], ['spoiled', 'stolen', 'adjusted'], true) && blank($data['reason'] ?? null)) {
            return back()->withInput()->withErrors(['reason' => 'Give the reason for this loss or adjustment.']);
        }
        $this->ledger->move($lot, $data['type'], (float) $data['quantity'], $data['moved_on'], $data + ['user_id' => $request->user()->id]);

        return back()->with('success', ProduceMovement::TYPES[$data['type']][0] . ' recorded. ' . rtrim(rtrim(number_format($lot->fresh()->on_hand, 3), '0'), '.') . ' ' . $lot->product->unit . ' left.');
    }

    public function recall(Request $request, ProduceLot $lot)
    {
        $lot->update(['recalled' => ! $lot->recalled]);

        return back()->with('success', $lot->recalled ? "Lot {$lot->lot_code} marked as recalled. It cannot be sold and its public page shows a warning." : "Recall lifted on {$lot->lot_code}.");
    }

    /** A lot not from a crop harvest: eggs, manure, birds, fish… */
    public function storeLot(Request $request)
    {
        $data = $request->validate([
            'produce_product_id' => ['required', Rule::exists('produce_products', 'id')],
            'grade' => 'nullable|string|max:30',
            'produced_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'quantity' => 'required|numeric|min:0.001',
            'flock_id' => ['nullable', Rule::exists('flocks', 'id')],
            'storage_unit_id' => ['nullable', Rule::exists('land_units', 'id')],
            'notes' => 'nullable|string|max:1000',
        ]);
        $product = ProduceProduct::findOrFail($data['produce_product_id']);
        $source = ! empty($data['flock_id']) ? Str::upper(Str::substr(preg_replace('/[^A-Za-z0-9]/', '', Flock::find($data['flock_id'])->name), 0, 8)) : '';
        $lot = $this->ledger->createLot($product, collect($data)->only(['grade', 'produced_on', 'flock_id', 'storage_unit_id', 'notes'])->all(), (float) $data['quantity'], $request->user()->id, $source);

        return redirect()->route('produce.show', $lot)->with('success', "Lot {$lot->lot_code} added.");
    }

    public function labels(Request $request)
    {
        $ids = array_filter(array_map('intval', (array) $request->input('lots', [])));
        $lots = ProduceLot::with(['product', 'plot.variety', 'season', 'flock'])
            ->when($request->filled('harvest'), fn ($q) => $q->where('crop_harvest_id', $request->integer('harvest')))
            ->when($request->filled('entry'), fn ($q) => $q->whereIn('crop_harvest_id', \App\Models\CropHarvest::where('diary_entry_id', $request->integer('entry'))->pluck('id')))
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))
            ->when(! $ids && ! $request->filled('harvest') && ! $request->filled('entry'), fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('id')->get();

        return view('produce.labels', ['lots' => $lots, 'copies' => max(1, min(20, $request->integer('copies', 1)))]);
    }

    public function storeProduct(Request $request)
    {
        $data = $this->productRules($request);
        $product = ProduceProduct::create($data);

        return back()->with('success', "{$product->name} added.");
    }

    public function updateProduct(Request $request, ProduceProduct $product)
    {
        $product->update($this->productRules($request));

        return back()->with('success', 'Saved.');
    }

    private function productRules(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:80', 'code' => 'required|alpha_num|max:12',
            'category' => ['required', Rule::in(array_keys(ProduceProduct::CATEGORIES))], 'unit' => ['required', Rule::in(array_keys(ProduceProduct::UNITS))],
            'grades' => 'nullable|string|max:255', 'shelf_life_days' => 'nullable|integer|min:1|max:3650', 'default_price' => 'nullable|numeric|min:0',
        ]);
        $data['code'] = strtoupper($data['code']);
        $data['grades'] = array_values(array_filter(array_map('trim', explode(',', (string) ($data['grades'] ?? ''))))) ?: null;
        $data['active'] = $request->boolean('active', true);

        return $data;
    }
}
