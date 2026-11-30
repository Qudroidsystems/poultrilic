<?php

namespace App\Http\Controllers;

use App\Models\LandUnit;
use App\Support\Area;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The land register: every field, plot, house, pen, pond and store with its size, tenure and use over time. */
class LandController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:View land', ['only' => ['index', 'show']]);
        $this->middleware('permission:Manage land', ['only' => ['store', 'update', 'destroy']]);
    }

    public function index(Request $request)
    {
        $kind = $request->input('kind');
        $units = LandUnit::with(['parent', 'seasons.crop'])->withCount('children')
            ->when($kind && isset(LandUnit::KINDS[$kind]), fn ($q) => $q->where('kind', $kind))
            ->orderBy('kind')->orderBy('name')->get();
        $all = LandUnit::with('seasons')->where('status', 'active')->get();
        $topLevel = $all->whereNull('parent_id');
        $inUse = $topLevel->filter(fn ($u) => $u->activeSeason());

        return view('land.index', [
            'pagetitle' => 'Land register',
            'units' => $units, 'kind' => $kind,
            'totalM2' => $topLevel->sum('area_m2'),
            'inUseM2' => $inUse->sum('area_m2'),
            'byKind' => $all->groupBy('kind')->map(fn ($g) => ['count' => $g->count(), 'm2' => $g->sum('area_m2')]),
            'parents' => LandUnit::orderBy('name')->get(['id', 'name', 'kind']),
        ]);
    }

    public function show(LandUnit $land)
    {
        $land->load(['parent', 'children', 'seasons.crop', 'seasons.plots']);

        return view('land.show', [
            'pagetitle' => $land->name,
            'unit' => $land,
            'parents' => LandUnit::where('id', '!=', $land->id)->orderBy('name')->get(['id', 'name', 'kind']),
        ]);
    }

    public function store(Request $request)
    {
        $unit = LandUnit::create($this->rules($request));

        return redirect()->route('land.show', $unit)->with('success', "{$unit->name} added to the land register (" . Area::summary($unit->area_m2) . ').');
    }

    public function update(Request $request, LandUnit $land)
    {
        $data = $this->rules($request, $land);
        $land->update($data);

        return back()->with('success', 'Saved.');
    }

    public function destroy(LandUnit $land)
    {
        if ($land->seasons()->exists()) {
            return back()->with('warning', "{$land->name} has crop seasons recorded on it. Mark it retired instead of deleting it, so its history stays.");
        }
        $land->delete();

        return redirect()->route('land.index')->with('success', "{$land->name} was removed from the land register.");
    }

    private function rules(Request $request, ?LandUnit $unit = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:40',
            'kind' => ['required', Rule::in(array_keys(LandUnit::KINDS))],
            'parent_id' => ['nullable', 'integer', Rule::exists('land_units', 'id'), Rule::notIn([$unit?->id])],
            'area_value' => 'required|numeric|min:0|max:100000000',
            'area_unit' => ['required', Rule::in(array_keys(Area::UNITS))],
            'tenure' => ['required', Rule::in(array_keys(LandUnit::TENURES))],
            'lease_ends' => 'nullable|date',
            'status' => ['nullable', Rule::in(['active', 'retired'])],
            'location' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'notes' => 'nullable|string|max:2000',
        ]);
        $data['status'] = $data['status'] ?? 'active';

        return $data;
    }
}
