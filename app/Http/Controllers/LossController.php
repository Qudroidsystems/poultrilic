<?php

namespace App\Http\Controllers;

use App\Models\FeedType;
use App\Models\Flock;
use App\Models\LandUnit;
use App\Models\LossEvent;
use App\Models\ProduceLot;
use App\Models\StockCount;
use App\Models\StoreItem;
use App\Services\DiaryRecorder;
use App\Services\LossBook;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Losses register: stock counts against the books, loss cases, recovery and follow-up. */
class LossController extends Controller
{
    public function __construct(private LossBook $book)
    {
        $this->middleware('permission:View losses', ['only' => ['index', 'show', 'expected']]);
        $this->middleware('permission:Record losses', ['only' => ['storeCount', 'store']]);
        $this->middleware('permission:Manage losses', ['only' => ['close', 'reopen']]);
    }

    public function index(Request $request)
    {
        $status = $request->query('status', 'open');

        return view('losses.index', [
            'pagetitle' => 'Losses register', 'today' => DiaryRecorder::today(), 'summary' => $this->book->summary(), 'status' => $status,
            'cases' => LossEvent::with('flock', 'land')->when($status !== 'all', fn ($q) => $q->where('status', $status))->latest('found_on')->latest('id')->paginate(25)->withQueryString(),
            'counts' => StockCount::with('loss')->latest('counted_on')->latest('id')->limit(15)->get(),
            'eggBook' => $this->book->eggBook(),
            'flocks' => Flock::where('status', 'active')->orderBy('name')->get(),
            'lots' => ProduceLot::with('product')->where('on_hand', '>', 0)->orderBy('lot_code')->get(),
            'storeItems' => StoreItem::where('is_feed', false)->orderBy('name')->get(['id', 'name', 'unit']),
            'feedTypes' => FeedType::where('active', true)->orderBy('name')->get(),
            'lands' => LandUnit::orderBy('name')->get(['id', 'name']),
            'equipmentList' => \App\Models\Equipment::whereNotIn('status', \App\Models\Equipment::GONE)->orderBy('name')->get(),
        ]);
    }

    /** What the records say, for the count form (JSON). */
    public function expected(Request $request)
    {
        $d = $request->validate(['item_type' => ['required', Rule::in(array_keys(StockCount::ITEMS))], 'flock_id' => ['nullable', 'integer'],
            'produce_lot_id' => ['nullable', 'integer'], 'store_item_id' => ['nullable', 'integer']]);

        return response()->json($this->book->expected($d['item_type'], $d));
    }

    public function storeCount(Request $request)
    {
        $d = $request->validate([
            'counted_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'item_type' => ['required', Rule::in(array_keys(StockCount::ITEMS))],
            'flock_id' => ['nullable', 'required_if:item_type,birds', 'exists:flocks,id'], 'produce_lot_id' => ['nullable', 'required_if:item_type,produce', 'exists:produce_lots,id'],
            'store_item_id' => ['nullable', 'required_if:item_type,store', 'exists:store_items,id'], 'counted' => ['required', 'numeric', 'min:0'],
            'counted_by' => ['required', 'string', 'max:120'], 'witness' => ['nullable', 'string', 'max:120'], 'explanation' => ['nullable', 'string', 'max:500'],
            'not_a_loss' => ['nullable', 'boolean'],
        ], ['counted_by.required' => 'Say who counted.']);
        $c = $this->book->count($d, $request->user());
        $msg = abs($c->difference) < 0.0005 ? 'Count matches the records.' : ($c->difference < 0
            ? 'Short by ' . rtrim(rtrim(number_format(-$c->difference, 3), '0'), '.') . ' ' . $c->unit . ' (₦' . number_format(-$c->value_difference) . '). Records corrected' . ($c->loss ? '; loss case ' . $c->loss->number . ' opened.' : '.')
            : 'Over by ' . rtrim(rtrim(number_format($c->difference, 3), '0'), '.') . ' ' . $c->unit . '.' . ($c->stock_adjusted ? ' Records corrected.' : ' Records not changed: check earlier entries.'));

        return back()->with($c->difference < 0 ? 'warning' : 'success', $msg);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'found_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'occurred_on' => ['nullable', 'date', 'before_or_equal:found_on'],
            'kind' => ['required', Rule::in(array_keys(LossEvent::KINDS))], 'item_type' => ['required', Rule::in(array_keys(LossEvent::ITEMS))],
            'item_name' => ['nullable', 'string', 'max:150'], 'flock_id' => ['nullable', 'exists:flocks,id'], 'produce_lot_id' => ['nullable', 'exists:produce_lots,id'],
            'store_item_id' => ['nullable', 'exists:store_items,id'], 'feed_type_id' => ['nullable', 'exists:feed_types,id'], 'equipment_id' => ['nullable', 'exists:equipment,id'], 'land_unit_id' => ['nullable', 'exists:land_units,id'],
            'quantity' => ['required', 'numeric', 'min:0'], 'unit' => ['nullable', 'string', 'max:20'], 'unit_value' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:1000'], 'suspected' => ['nullable', 'string', 'max:255'], 'reported_to_police' => ['nullable', 'boolean'],
            'police_reference' => ['nullable', 'string', 'max:60'], 'action_taken' => ['nullable', 'string', 'max:1000'], 'found_by' => ['nullable', 'string', 'max:120'],
            'adjust_stock' => ['nullable', 'boolean'],
        ]);
        $loss = $this->book->record($d, $request->user());

        return redirect()->route('losses.show', $loss)->with('success', $loss->number . ' recorded: ₦' . number_format($loss->value) . ($loss->stock_adjusted ? '; taken off the records.' : '.'));
    }

    public function show(LossEvent $loss)
    {
        return view('losses.show', ['pagetitle' => $loss->number, 'loss' => $loss->load('flock', 'lot.product', 'storeItem', 'feedType', 'equipment', 'land', 'expense', 'stockCount', 'recorder')]);
    }

    public function close(Request $request, LossEvent $loss)
    {
        $d = $request->validate(['action_taken' => ['required', 'string', 'max:1000'], 'recovered_quantity' => ['nullable', 'numeric', 'min:0', 'max:' . $loss->quantity],
            'recovered_value' => ['nullable', 'numeric', 'min:0']]);
        $this->book->close($loss, $d);

        return back()->with('success', $loss->number . ' closed.');
    }

    public function reopen(LossEvent $loss)
    {
        $loss->update(['status' => 'open', 'closed_on' => null]);

        return back()->with('success', $loss->number . ' reopened.');
    }
}
