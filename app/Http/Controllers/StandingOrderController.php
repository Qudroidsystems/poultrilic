<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\ProduceProduct;
use App\Models\StandingOrder;
use App\Services\DiaryRecorder;
use App\Services\OrderBook;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Orders a customer repeats on a schedule; the due ones become draft orders automatically (daily) or on demand. */
class StandingOrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:View orders', ['only' => ['index']]);
        $this->middleware('permission:Create orders', ['only' => ['store', 'update', 'destroy', 'run']]);
    }

    public function index()
    {
        return view('orders.standing', [
            'pagetitle' => 'Standing orders',
            'standing' => StandingOrder::with('customer')->withCount('orders')->orderByDesc('active')->orderBy('next_on')->get(),
            'customers' => Customer::where('active', true)->orderBy('name')->get(['id', 'name', 'address']),
            'products' => ProduceProduct::where('active', true)->orderBy('name')->get(),
            'productNames' => ProduceProduct::pluck('name', 'id'),
            'today' => DiaryRecorder::today(),
        ]);
    }

    public function store(Request $request)
    {
        StandingOrder::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return back()->with('success', 'Standing order saved. Its orders are created ' . 'automatically each morning, ready to confirm.');
    }

    public function update(Request $request, StandingOrder $standing)
    {
        if ($request->has('toggle')) {
            $standing->update(['active' => ! $standing->active]);

            return back()->with('success', $standing->active ? 'Standing order resumed.' : 'Standing order paused.');
        }
        $standing->update($this->validated($request));

        return back()->with('success', 'Standing order updated.');
    }

    public function destroy(StandingOrder $standing)
    {
        $standing->delete();

        return back()->with('success', 'Standing order removed. Orders already made from it are kept.');
    }

    public function run(Request $request, OrderBook $book)
    {
        $made = $book->runStandingOrders(null, $request->user());

        return back()->with('success', $made ? count($made) . ' draft order(s) created: ' . collect($made)->pluck('order_number')->implode(', ') . '.' : 'No standing orders are due yet.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')],
            'every_days' => 'required|integer|min:1|max:365',
            'next_on' => 'required|date',
            'lead_days' => 'required|integer|min:0|max:30',
            'delivery_method' => ['required', Rule::in(array_keys(Order::METHODS))],
            'delivery_address' => 'nullable|string|max:255',
            'ends_on' => 'nullable|date|after_or_equal:next_on',
            'notes' => 'nullable|string|max:255',
            'lines' => 'required|array',
            'lines.*.product_id' => ['nullable', Rule::exists('produce_products', 'id')],
            'lines.*.grade' => 'nullable|string|max:30',
            'lines.*.quantity' => 'nullable|numeric|min:0',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
        ]);
        $data['lines'] = collect($data['lines'])->filter(fn ($l) => ! empty($l['product_id']) && (float) ($l['quantity'] ?? 0) > 0)
            ->map(fn ($l) => ['product_id' => (int) $l['product_id'], 'grade' => ($l['grade'] ?? null) ?: null, 'quantity' => (float) $l['quantity'],
                'unit_price' => isset($l['unit_price']) && $l['unit_price'] !== '' ? (float) $l['unit_price'] : null])->values()->all();
        if (! $data['lines']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['lines' => 'Add at least one product with a quantity.']);
        }

        return $data;
    }
}
