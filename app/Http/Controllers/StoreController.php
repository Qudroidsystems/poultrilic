<?php

namespace App\Http\Controllers;

use App\Models\CropSeason;
use App\Models\Expense;
use App\Models\Flock;
use App\Models\GoodsReceiptLine;
use App\Models\LandUnit;
use App\Models\StoreBatch;
use App\Models\StoreItem;
use App\Models\StoreMovement;
use App\Models\Supplier;
use App\Services\DiaryRecorder;
use App\Services\InputStore;
use App\Support\Area;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The input store: what is in stock, issuing to the flocks, crops and land, counts and write-offs. */
class StoreController extends Controller
{
    public function __construct(private InputStore $store)
    {
        $this->middleware('permission:View store', ['only' => ['index', 'show']]);
        $this->middleware('permission:Issue from store', ['only' => ['issue']]);
        $this->middleware('permission:Manage store', ['only' => ['storeItem', 'updateItem', 'count', 'writeOff']]);
    }

    public function index(Request $request)
    {
        $today = DiaryRecorder::today();
        $items = StoreItem::with('preferredSupplier')->withSum('batches', 'remaining')
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->input('category')))
            ->orderByDesc('active')->orderBy('name')->get();
        $soon = \Carbon\Carbon::parse($today)->addDays(30)->toDateString();
        $batches = StoreBatch::where('remaining', '>', 0)->get()->groupBy('store_item_id');

        return view('store.index', array_merge($this->useData(), [
            'pagetitle' => 'Input store', 'today' => $today, 'items' => $items, 'batches' => $batches, 'soon' => $soon,
            'value' => $items->sum(fn ($i) => $i->value()),
            'low' => $items->filter(fn ($i) => $i->active && $i->isLow()),
            'expired' => StoreBatch::with('item')->where('remaining', '>', 0)->whereDate('expires_on', '<', $today)->get(),
            'expiring' => StoreBatch::with('item')->where('remaining', '>', 0)->whereDate('expires_on', '>=', $today)->whereDate('expires_on', '<=', $soon)->orderBy('expires_on')->get(),
            'recent' => StoreMovement::with('item', 'flock', 'season', 'land', 'user')->where('type', 'issued')->latest('moved_on')->latest('id')->limit(12)->get(),
            'issuedMonth' => -(float) StoreMovement::where('type', 'issued')->whereDate('moved_on', '>=', \Carbon\Carbon::parse($today)->startOfMonth()->toDateString())->selectRaw('sum(quantity * unit_cost) as v')->value('v'),
            'suppliers' => Supplier::where('active', true)->orderBy('name')->get(['id', 'name']),
        ]));
    }

    public function show(StoreItem $item)
    {
        return view('store.show', array_merge($this->useData(), [
            'pagetitle' => $item->name, 'item' => $item->load('preferredSupplier'), 'today' => DiaryRecorder::today(),
            'batches' => StoreBatch::with('supplier')->where('store_item_id', $item->id)->where('remaining', '>', 0)->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('received_on')->get(),
            'movements' => StoreMovement::with('batch', 'flock', 'season', 'land', 'user')->where('store_item_id', $item->id)->latest('moved_on')->latest('id')->paginate(25),
            'prices' => GoodsReceiptLine::with('receipt.supplier')->where('store_item_id', $item->id)->where('quantity', '>', 0)->latest('id')->limit(12)->get(),
            'used' => StoreMovement::where('store_item_id', $item->id)->where('type', 'issued')->with('flock', 'season')->get()
                ->groupBy(fn ($m) => $m->usedFor() ?: 'Not stated')->map(fn ($g) => ['qty' => -$g->sum('quantity'), 'cost' => -$g->sum(fn ($m) => $m->quantity * $m->unit_cost)]),
            'suppliers' => Supplier::where('active', true)->orderBy('name')->get(['id', 'name']),
        ]));
    }

    public function storeItem(Request $request)
    {
        $item = StoreItem::create($this->itemData($request));

        return redirect()->route('store.show', $item)->with('success', "{$item->name} added to the store list.");
    }

    public function updateItem(Request $request, StoreItem $item)
    {
        $item->update($this->itemData($request));

        return back()->with('success', 'Item updated.');
    }

    public function issue(Request $request)
    {
        $data = $request->validate([
            'store_item_id' => ['required', Rule::exists('store_items', 'id')],
            'moved_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'quantity' => 'required|numeric|gt:0',
            'enterprise' => ['required', Rule::in(array_keys(Expense::ENTERPRISES))],
            'flock_id' => ['nullable', Rule::exists('flocks', 'id')],
            'crop_season_id' => ['nullable', Rule::exists('crop_seasons', 'id')],
            'land_unit_id' => ['nullable', Rule::exists('land_units', 'id')],
            'area' => 'nullable|numeric|gt:0', 'area_unit' => ['nullable', Rule::in(array_keys(Area::UNITS))],
            'issued_to' => 'nullable|string|max:255', 'reason' => 'nullable|string|max:255',
        ]);
        if ($data['enterprise'] === 'crops' && empty($data['crop_season_id']) && empty($data['land_unit_id'])) {
            return back()->withInput()->withErrors(['crop_season_id' => 'Choose the crop season or the land it was used on.']);
        }
        $item = StoreItem::findOrFail($data['store_item_id']);
        if ($item->category === 'drugs' && $data['enterprise'] === 'poultry') {
            return back()->withInput()->withErrors(['store_item_id' => 'Record vaccines and drugs for birds under Poultry health: it keeps the flock\'s treatment record and stops eggs being sold during the withdrawal period.']);
        }
        if ($item->isChemical() && $data['enterprise'] === 'crops') {
            return back()->withInput()->withErrors(['store_item_id' => "Record crop sprays in the spray register (on the crop season page): it checks the label rate and blocks harvest for the waiting period."]);
        }
        $areaM2 = ! empty($data['area']) ? Area::toM2((float) $data['area'], $data['area_unit'] ?? 'm2') : null;
        if (! $areaM2 && ! empty($data['land_unit_id'])) {
            $areaM2 = LandUnit::find($data['land_unit_id'])?->area_m2;
        }
        $areaM2 = $areaM2 !== null ? round($areaM2, 2) : null;
        $e = $this->store->issue($item, (float) $data['quantity'], $data['moved_on'], [
            'enterprise' => $data['enterprise'], 'flock_id' => $data['flock_id'] ?? null, 'crop_season_id' => $data['crop_season_id'] ?? null,
            'land_unit_id' => $data['land_unit_id'] ?? null, 'area_m2' => $areaM2, 'issued_to' => $data['issued_to'] ?? null, 'reason' => $data['reason'] ?? null,
        ], $request->user());

        return back()->with('success', 'Issued. ₦' . number_format($e->amount, 2) . ' charged to ' . (Expense::ENTERPRISES[$data['enterprise']] ?? $data['enterprise']) . '.');
    }

    public function count(Request $request, StoreItem $item)
    {
        $data = $request->validate(['counted' => 'required|numeric|min:0', 'moved_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(), 'reason' => 'required|string|max:255']);
        $diff = $this->store->count($item, (float) $data['counted'], $data['moved_on'], $data['reason'], $request->user());

        return back()->with('success', abs($diff) < 0.0005 ? 'The count matches the book.' : ($diff < 0 ? 'Shortfall of ' . (-$diff) . ' ' . $item->unit . ' recorded as a loss.' : 'Surplus of ' . $diff . ' ' . $item->unit . ' added.'));
    }

    public function writeOff(Request $request, StoreBatch $batch)
    {
        $data = $request->validate(['quantity' => 'required|numeric|gt:0', 'moved_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(), 'reason' => 'required|string|max:255']);
        $this->store->writeOff($batch, (float) $data['quantity'], $data['moved_on'], $data['reason'], $request->user());

        return back()->with('success', 'Written off.');
    }

    private function useData(): array
    {
        return [
            'flocks' => Flock::orderBy('name')->get(['id', 'name']),
            'seasons' => CropSeason::orderByDesc('id')->get(['id', 'name']),
            'lands' => LandUnit::orderBy('name')->get(['id', 'name', 'area_m2']),
            'enterprises' => Expense::ENTERPRISES, 'categories' => Expense::CATEGORIES, 'areaUnits' => Area::UNITS,
        ];
    }

    private function itemData(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'unit' => 'required|string|max:20',
            'enterprise' => ['required', Rule::in(array_keys(Expense::ENTERPRISES))],
            'reorder_level' => 'nullable|numeric|min:0', 'reorder_quantity' => 'nullable|numeric|min:0',
            'preferred_supplier_id' => ['nullable', Rule::exists('suppliers', 'id')],
            'withdrawal_days' => 'nullable|integer|min:0|max:365', 'notes' => 'nullable|string|max:255',
            'active_ingredient' => 'nullable|string|max:255', 'label_rate_per_ha' => 'nullable|numeric|gt:0',
            'rei_hours' => 'nullable|integer|min:0|max:720', 'meat_withdrawal_days' => 'nullable|integer|min:0|max:365', 'max_applications' => 'nullable|integer|min:1|max:50',
        ]);
        $data['is_feed'] = $request->boolean('is_feed');
        if ($request->has('active')) {
            $data['active'] = $request->boolean('active');
        }

        return $data;
    }
}
