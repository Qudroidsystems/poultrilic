<?php

namespace App\Http\Controllers;

use App\Models\Market;
use App\Models\MarketItem;
use App\Models\MarketPrice;
use App\Models\ProduceProduct;
use App\Models\StoreItem;
use App\Services\DiaryRecorder;
use App\Services\MarketBook;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Market price tracker. */
class MarketController extends Controller
{
    public function __construct(private MarketBook $book)
    {
        $this->middleware('permission:View market prices', ['only' => ['index', 'item']]);
        $this->middleware('permission:Record market prices', ['only' => ['store', 'destroy', 'starter', 'storeMarket', 'storeItem', 'updateItem']]);
    }

    public function index()
    {
        return view('market.index', ['pagetitle' => 'Market prices', 'today' => DiaryRecorder::today(), 'board' => $this->book->board(),
            'markets' => Market::where('active', true)->orderBy('name')->get(), 'items' => MarketItem::where('active', true)->orderBy('name')->get(),
            'recent' => MarketPrice::with('item', 'market')->latest('seen_on')->latest('id')->limit(20)->get(),
            'products' => ProduceProduct::orderBy('name')->get(['id', 'name', 'unit']), 'storeItems' => StoreItem::orderBy('name')->get(['id', 'name', 'unit'])]);
    }

    public function item(MarketItem $item)
    {
        return view('market.item', ['pagetitle' => $item->name, 'item' => $item, 'history' => $this->book->history($item, 16), 'ours' => $this->book->ourPrice($item),
            'prices' => $item->prices()->with('market')->latest('seen_on')->limit(60)->get(),
            'products' => ProduceProduct::orderBy('name')->get(['id', 'name', 'unit']), 'storeItems' => StoreItem::orderBy('name')->get(['id', 'name', 'unit'])]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['market_item_id' => ['required', 'exists:market_items,id'], 'market_id' => ['required', 'exists:markets,id'],
            'seen_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'price' => ['required', 'numeric', 'min:0'], 'price_high' => ['nullable', 'numeric', 'gte:price'],
            'source' => ['required', Rule::in(array_keys(MarketPrice::SOURCES))], 'notes' => ['nullable', 'string', 'max:255']]);
        MarketPrice::create($d + ['recorded_by' => $request->user()->id]);

        return back()->with('success', 'Price saved.');
    }

    public function destroy(MarketPrice $price)
    {
        $price->delete();

        return back()->with('success', 'Deleted.');
    }

    public function starter()
    {
        $n = $this->book->seedStarters();

        return back()->with('success', $n ? "{$n} common items added." : 'Already there.');
    }

    public function storeMarket(Request $request)
    {
        Market::create($request->validate(['name' => ['required', 'string', 'max:120'], 'town' => ['nullable', 'string', 'max:120'], 'distance_km' => ['nullable', 'numeric', 'min:0']]));

        return back()->with('success', 'Market added.');
    }

    private function itemData(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:150'], 'side' => ['required', Rule::in(['sell', 'buy'])], 'unit' => ['required', 'string', 'max:60'],
            'produce_product_id' => ['nullable', 'exists:produce_products,id'], 'store_item_id' => ['nullable', 'exists:store_items,id'], 'our_units' => ['nullable', 'numeric', 'min:0']])
            + ['active' => $request->boolean('active', true)];
    }

    public function storeItem(Request $request)
    {
        MarketItem::create($this->itemData($request));

        return back()->with('success', 'Item added.');
    }

    public function updateItem(Request $request, MarketItem $item)
    {
        $item->update($this->itemData($request));

        return back()->with('success', 'Saved.');
    }
}
