<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ProducePrice;
use App\Models\ProduceProduct;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The price list: each product's price by type of customer and grade. Orders take their prices from here. */
class ProducePriceController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:View orders', ['only' => ['index']]);
        $this->middleware('permission:Manage prices', ['only' => ['store', 'update', 'destroy']]);
    }

    public function index()
    {
        $products = ProduceProduct::orderBy('name')->get();

        return view('orders.prices', [
            'pagetitle' => 'Price list',
            'products' => $products,
            'prices' => ProducePrice::orderBy('customer_kind')->orderBy('grade')->orderByDesc('effective_from')->get()->groupBy('produce_product_id'),
            'kinds' => Customer::KINDS,
        ]);
    }

    public function store(Request $request)
    {
        ProducePrice::create($this->validated($request));

        return back()->with('success', 'Price added.');
    }

    public function update(Request $request, ProducePrice $price)
    {
        $price->update($this->validated($request));

        return back()->with('success', 'Price updated.');
    }

    public function destroy(ProducePrice $price)
    {
        $price->delete();

        return back()->with('success', 'Price removed.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'produce_product_id' => ['required', Rule::exists('produce_products', 'id')],
            'customer_kind' => ['nullable', Rule::in(array_keys(Customer::KINDS))],
            'grade' => 'nullable|string|max:30',
            'unit_price' => 'required|numeric|min:0',
            'effective_from' => 'nullable|date',
        ]);
        $data['customer_kind'] = $data['customer_kind'] ?? null ?: null;
        $data['grade'] = ($data['grade'] ?? null) ?: null;

        return $data;
    }
}
