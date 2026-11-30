<?php

namespace App\Http\Controllers;

use App\Models\FeedFormula;
use App\Models\FeedIngredient;
use App\Models\FeedMixing;
use App\Models\FeedType;
use App\Models\Flock;
use App\Models\FlockFeedChange;
use App\Models\StoreItem;
use App\Models\User;
use App\Services\DiaryRecorder;
use App\Services\FeedBook;
use App\Support\FeedStarter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Feed types, each flock's feed, ingredients, own-mix formulas, mixing batches and feed efficiency. */
class FeedMillController extends Controller
{
    public function __construct(private FeedBook $book)
    {
        $this->middleware('permission:View feed', ['only' => ['setup', 'formula', 'efficiency', 'mixing']]);
        $this->middleware('permission:Update feed', ['only' => ['setRation']]);
        $this->middleware('permission:Manage feed formulas', ['only' => ['starter', 'storeType', 'updateType', 'storeIngredient', 'updateIngredient', 'storeFormula', 'updateFormula']]);
        $this->middleware('permission:Mix feed', ['only' => ['mix']]);
    }

    /** Feed types, ingredients and formulas on one page. */
    public function setup()
    {
        return view('feed.setup', [
            'pagetitle' => 'Feed types, ingredients and formulas',
            'types' => FeedType::with('storeItem')->orderBy('name')->get(),
            'ingredients' => FeedIngredient::with('storeItem')->orderBy('name')->get(),
            'formulas' => FeedFormula::with('feedType', 'lines')->orderBy('name')->get()->map(fn ($f) => ['formula' => $f, 'a' => $this->book->analyse($f)]),
            'feedItems' => StoreItem::where('is_feed', true)->orderBy('name')->get(['id', 'name']),
            'ingredientItems' => StoreItem::where('category', 'feed')->where('is_feed', false)->orderBy('name')->get(['id', 'name', 'unit']),
            'bagKg' => FeedBook::bagKg(),
        ]);
    }

    public function starter()
    {
        $m = FeedStarter::seed();

        return back()->with('success', "Added {$m['types']} feed types and {$m['ingredients']} ingredients" . ($m['formula'] ? ' and an example layer formula' : '') . '. They are typical values: check them with your nutritionist.');
    }

    public function storeType(Request $request)
    {
        FeedType::create($this->typeData($request));

        return back()->with('success', 'Feed type added.');
    }

    public function updateType(Request $request, FeedType $type)
    {
        $type->update($this->typeData($request) + ['active' => $request->boolean('active', true)]);

        return back()->with('success', 'Feed type updated.');
    }

    public function storeIngredient(Request $request)
    {
        FeedIngredient::create($this->ingredientData($request));

        return back()->with('success', 'Ingredient added.');
    }

    public function updateIngredient(Request $request, FeedIngredient $ingredient)
    {
        $ingredient->update($this->ingredientData($request));

        return back()->with('success', 'Ingredient updated.');
    }

    public function storeFormula(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:255', 'feed_type_id' => ['required', Rule::exists('feed_types', 'id')], 'copy_from' => ['nullable', Rule::exists('feed_formulas', 'id')]]);
        $f = FeedFormula::create(['name' => $data['name'], 'feed_type_id' => $data['feed_type_id']]);
        if (! empty($data['copy_from'])) {
            foreach (FeedFormula::find($data['copy_from'])->lines as $l) {
                $f->lines()->create($l->only(['feed_ingredient_id', 'kg_per_tonne']));
            }
        }

        return redirect()->route('feed.formula', $f)->with('success', 'Formula added. Enter the kg of each ingredient per tonne.');
    }

    public function formula(FeedFormula $formula)
    {
        return view('feed.formula', ['pagetitle' => $formula->name, 'formula' => $formula->load('feedType', 'lines.ingredient'), 'a' => $this->book->analyse($formula),
            'ingredients' => FeedIngredient::orderBy('name')->get(), 'types' => FeedType::orderBy('name')->get(), 'today' => DiaryRecorder::today(),
            'mixings' => FeedMixing::where('feed_formula_id', $formula->id)->latest('mixed_on')->limit(10)->get(), 'staff' => User::orderBy('name')->get(['id', 'name']),
            'bagKg' => FeedBook::bagKg()]);
    }

    public function updateFormula(Request $request, FeedFormula $formula)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'feed_type_id' => ['required', Rule::exists('feed_types', 'id')], 'notes' => 'nullable|string|max:2000',
            'lines' => 'array', 'lines.*.feed_ingredient_id' => ['nullable', Rule::exists('feed_ingredients', 'id')], 'lines.*.kg_per_tonne' => 'nullable|numeric|min:0|max:1000',
        ]);
        $formula->update(['name' => $data['name'], 'feed_type_id' => $data['feed_type_id'], 'notes' => $data['notes'] ?? null, 'active' => $request->boolean('active', true)]);
        $formula->lines()->delete();
        foreach (collect($data['lines'] ?? [])->filter(fn ($l) => ! empty($l['feed_ingredient_id']) && (float) ($l['kg_per_tonne'] ?? 0) > 0)->groupBy('feed_ingredient_id') as $id => $g) {
            $formula->lines()->create(['feed_ingredient_id' => $id, 'kg_per_tonne' => $g->sum(fn ($l) => (float) $l['kg_per_tonne'])]);
        }

        return back()->with('success', 'Formula saved.');
    }

    public function mix(Request $request, FeedFormula $formula)
    {
        $data = $request->validate(['mixed_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(), 'batch_kg' => 'required|numeric|gt:0|max:100000',
            'operator_name' => 'nullable|string|max:120', 'notes' => 'nullable|string|max:255']);
        $mix = $this->book->mix($formula, (float) $data['batch_kg'], $data['mixed_on'], $data['operator_name'] ?? null, $data['notes'] ?? null, $request->user());

        return redirect()->route('feed.mixing', $mix)->with('success', "{$mix->number}: " . rtrim(rtrim(number_format($mix->bags, 2), '0'), '.') . ' bags of ' . $mix->feedType->name . ' added to stock at ₦' . number_format($mix->cost_per_bag) . ' a bag.');
    }

    public function mixing(FeedMixing $mixing)
    {
        return view('feed.mixing', ['pagetitle' => $mixing->number, 'mix' => $mixing->load('lines.ingredient', 'feedType', 'formula')]);
    }

    public function setRation(Request $request, Flock $flock)
    {
        $data = $request->validate(['feed_type_id' => ['required', Rule::exists('feed_types', 'id')], 'from_date' => 'required|date|before_or_equal:' . DiaryRecorder::today(), 'notes' => 'nullable|string|max:255']);
        FlockFeedChange::updateOrCreate(['flock_id' => $flock->id, 'from_date' => $data['from_date']], ['feed_type_id' => $data['feed_type_id'], 'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id]);

        return back()->with('success', $flock->display_name . ' is on ' . FeedType::find($data['feed_type_id'])->name . ' from ' . \Carbon\Carbon::parse($data['from_date'])->format('j M') . '. Its daily feeding is counted against that feed.');
    }

    public function efficiency(Flock $flock)
    {
        return view('feed.efficiency', ['pagetitle' => 'Feed · ' . $flock->display_name, 'flock' => $flock, 'eff' => $this->book->efficiency($flock, 8),
            'history' => FlockFeedChange::with('feedType')->where('flock_id', $flock->id)->orderByDesc('from_date')->get(), 'bagKg' => FeedBook::bagKg()]);
    }

    private function typeData(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255', 'stage' => ['required', Rule::in(array_keys(FeedType::STAGES))],
            'target_cp_min' => 'nullable|numeric|min:0|max:60', 'target_cp_max' => 'nullable|numeric|min:0|max:60',
            'target_me_min' => 'nullable|integer|min:0|max:4500', 'target_me_max' => 'nullable|integer|min:0|max:4500',
            'target_ca_min' => 'nullable|numeric|min:0|max:10', 'target_ca_max' => 'nullable|numeric|min:0|max:10', 'target_avp_min' => 'nullable|numeric|min:0|max:5',
            'target_g_bird_day' => 'nullable|numeric|min:0|max:500', 'store_item_id' => ['nullable', Rule::exists('store_items', 'id')], 'notes' => 'nullable|string|max:255',
        ]);
    }

    private function ingredientData(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255', 'store_item_id' => ['nullable', Rule::exists('store_items', 'id')],
            'cp_pct' => 'required|numeric|min:0|max:100', 'me_kcal' => 'required|integer|min:0|max:5000', 'ca_pct' => 'required|numeric|min:0|max:100',
            'avp_pct' => 'required|numeric|min:0|max:100', 'lys_pct' => 'nullable|numeric|min:0|max:100', 'met_pct' => 'nullable|numeric|min:0|max:100',
            'max_pct' => 'nullable|numeric|min:0|max:100', 'price_per_kg' => 'nullable|numeric|min:0', 'notes' => 'nullable|string|max:255',
        ]) + ['lys_pct' => 0, 'met_pct' => 0];
    }
}
