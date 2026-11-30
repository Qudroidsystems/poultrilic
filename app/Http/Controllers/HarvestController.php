<?php

namespace App\Http\Controllers;

use App\Models\CropHarvest;
use App\Models\CropSeason;
use App\Models\DiaryDay;
use App\Models\LandUnit;
use App\Models\User;
use App\Services\DiaryRecorder;
use App\Services\HarvestRecorder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Harvest by plot and grade: one form for a whole pick, creating lots, a diary entry and the season's harvest results. */
class HarvestController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:Record harvest');
    }

    public function create(CropSeason $season)
    {
        $season->load('plots.variety', 'crop');

        return view('harvests.create', [
            'pagetitle' => 'Record harvest · ' . $season->name,
            'season' => $season,
            'grades' => $season->crop->gradeList(),
            'stores' => LandUnit::where('status', 'active')->whereIn('kind', ['store', 'other'])->orderBy('name')->get(),
            'staff' => User::orderBy('name')->get(['id', 'name']),
            'phi' => app(\App\Services\SprayRegister::class)->status($season),
        ]);
    }

    public function store(Request $request, CropSeason $season, HarvestRecorder $recorder)
    {
        $season->load('crop', 'plots');
        $data = $request->validate([
            'harvest_date' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'late_reason' => 'nullable|string|max:255',
            'rows' => 'required|array',
            'rows.*.plot_id' => ['required', 'integer', Rule::exists('crop_plots', 'id')->where('crop_season_id', $season->id)],
            'rows.*.grades' => 'array', 'rows.*.grades.*' => 'nullable|numeric|min:0|max:100000',
            'rows.*.crates' => 'nullable|numeric|min:0', 'rows.*.sample_fruits' => 'nullable|integer|min:1', 'rows.*.sample_grams' => 'nullable|numeric|min:0',
            'workers' => 'nullable|array', 'workers.*.name' => 'nullable|string|max:120', 'workers.*.hours' => 'nullable|numeric|min:0|max:24', 'workers.*.units' => 'nullable|numeric|min:0',
            'storage_unit_id' => ['nullable', Rule::exists('land_units', 'id')],
            'notes' => 'nullable|string|max:1000',
            'phi_reason' => 'nullable|string|max:255',
        ]);
        $date = Carbon::parse($data['harvest_date'])->toDateString();
        if ($date < DiaryRecorder::today() && blank($data['late_reason'] ?? null)) {
            return back()->withInput()->withErrors(['late_reason' => 'This harvest is being recorded after the day. Say why.']);
        }
        if (DiaryDay::isLocked($date) && ! $request->user()->can('Approve diary')) {
            return back()->withInput()->withErrors(['harvest_date' => 'That day is approved and locked in the diary. Ask the farm manager to record it.']);
        }
        $allowed = $season->crop->gradeList();
        foreach ($data['rows'] as &$row) {
            $row['grades'] = array_intersect_key($row['grades'] ?? [], array_flip($allowed));
        }
        unset($row);

        $harvests = $recorder->record($season, $date, $data['rows'], $data['workers'] ?? [], $data['notes'] ?? null, $request->user(),
            $data['storage_unit_id'] ?? null, $data['late_reason'] ?? null, $data['phi_reason'] ?? null);
        if (! $harvests) {
            return back()->withInput()->withErrors(['rows' => 'Enter the kg for at least one plot.']);
        }
        $kg = array_sum(array_map(fn ($h) => $h->total_kg, $harvests));

        return redirect()->route('crops.seasons.show', $season)->with('success', count($harvests) . ' plots harvested, '
            . rtrim(rtrim(number_format($kg, 2), '0'), '.') . ' kg in ' . collect($harvests)->sum(fn ($h) => $h->lots()->count()) . ' lots. Print the crate labels from the harvest list.');
    }

    public function destroy(Request $request, CropSeason $season, CropHarvest $harvest, DiaryRecorder $diary)
    {
        abort_unless($harvest->crop_season_id === $season->id, 404);
        $moved = $harvest->lots()->whereHas('movements', fn ($q) => $q->where('type', '!=', 'harvested'))->exists();
        if ($moved) {
            return back()->with('warning', 'Some of this harvest has already been sold or moved, so it cannot be deleted. Correct it with a stock adjustment instead.');
        }
        $entry = $harvest->diary_entry_id ? \App\Models\DiaryEntry::find($harvest->diary_entry_id) : null;
        $harvest->lots()->delete();
        $harvest->delete();
        if ($entry && ! CropHarvest::where('diary_entry_id', $entry->id)->exists()) {
            $diary->delete($entry, $request->user(), 'Harvest record deleted');
        }

        return back()->with('success', 'Harvest record deleted.');
    }
}
