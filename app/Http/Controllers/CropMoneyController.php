<?php

namespace App\Http\Controllers;

use App\Models\CropPlotCount;
use App\Models\CropSeason;
use App\Models\Expense;
use App\Models\ImportBatch;
use App\Services\CropCosts;
use App\Services\CropScorecard;
use App\Services\CropTrackerImporter;
use App\Services\DiaryRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** A crop season's money and trial results: costs with shared-cost split, weekly counts, variety scorecard, tracker import. */
class CropMoneyController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:View crops', ['only' => ['scorecard']]);
        $this->middleware('permission:Create expense', ['only' => ['storeCost']]);
        $this->middleware('permission:Delete expense', ['only' => ['destroyCost']]);
        $this->middleware('permission:Manage crop seasons', ['only' => ['updateSplit', 'importPreview', 'importConfirm']]);
        $this->middleware('permission:Record crop observations', ['only' => ['storeCounts']]);
    }

    public function scorecard(CropSeason $season, CropScorecard $scorecard)
    {
        $season->load('plots.variety', 'crop', 'expenses.variety', 'expenses.creator');

        return view('crops.scorecard', [
            'pagetitle' => 'Variety scorecard · ' . $season->name,
            'season' => $season,
            'card' => $scorecard->forSeason($season),
            'canMoney' => auth()->user()->can('View expense'),
            'categories' => Expense::CATEGORIES,
            'counts' => CropPlotCount::with('plot')->where('crop_season_id', $season->id)->orderByDesc('counted_on')->limit(60)->get(),
            'imports' => ImportBatch::where('kind', 'crop_tracker')->where('target_id', $season->id)->latest('id')->limit(5)->get(),
        ]);
    }

    public function storeCost(Request $request, CropSeason $season)
    {
        $data = $request->validate([
            'expense_date' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'crop_variety_id' => ['nullable', Rule::exists('crop_varieties', 'id')->where('crop_id', $season->crop_id)],
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'description' => 'nullable|string|max:255', 'vendor' => 'nullable|string|max:255',
            'quantity' => 'nullable|numeric|min:0', 'unit' => 'nullable|string|max:30', 'unit_cost' => 'nullable|numeric|min:0',
            'amount' => 'nullable|numeric|gt:0|max:999999999999',
        ]);
        $data['amount'] = $data['amount'] ?? (isset($data['quantity'], $data['unit_cost']) ? round($data['quantity'] * $data['unit_cost'], 2) : null);
        if (! $data['amount']) {
            return back()->withInput()->withErrors(['amount' => 'Enter the amount, or the quantity and unit cost.']);
        }
        Expense::create($data + ['enterprise' => 'crops', 'crop_season_id' => $season->id, 'created_by' => $request->user()->id]);

        return back()->with('success', 'Cost recorded' . (empty($data['crop_variety_id']) ? ' as shared; it is split across the varieties by ' . strtolower(CropCosts::METHODS[$season->cost_allocation] ?? 'plant count') . '.' : '.'));
    }

    public function destroyCost(CropSeason $season, Expense $expense)
    {
        abort_unless($expense->crop_season_id === $season->id, 404);
        $expense->delete();

        return back()->with('success', 'Cost deleted.');
    }

    public function updateSplit(Request $request, CropSeason $season)
    {
        $data = $request->validate(['cost_allocation' => ['required', Rule::in(array_keys(CropCosts::METHODS))], 'split' => 'nullable|array', 'split.*' => 'nullable|numeric|min:0|max:100']);
        $split = collect($data['split'] ?? [])->filter(fn ($v) => $v !== null && $v !== '')->map(fn ($v) => (float) $v);
        if (in_array($data['cost_allocation'], ['manual', 'use'], true) && abs($split->sum() - 100) > 0.5) {
            return back()->withErrors(['split' => 'The percentages must add up to 100 (now ' . $split->sum() . ').']);
        }
        $season->update(['cost_allocation' => $data['cost_allocation'], 'manual_split' => $split->isNotEmpty() ? $split->all() : null]);

        return back()->with('success', 'Shared costs are now split by ' . strtolower(CropCosts::METHODS[$data['cost_allocation']]) . '.');
    }

    public function storeCounts(Request $request, CropSeason $season)
    {
        $data = $request->validate([
            'counted_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(),
            'rows' => 'required|array',
            'rows.*.plot_id' => ['required', Rule::exists('crop_plots', 'id')->where('crop_season_id', $season->id)],
            'rows.*.living' => 'nullable|integer|min:0', 'rows.*.flowering' => 'nullable|integer|min:0', 'rows.*.assessed' => 'nullable|integer|min:0',
            'rows.*.diseased' => 'nullable|integer|min:0', 'rows.*.pest_affected' => 'nullable|integer|min:0', 'rows.*.notes' => 'nullable|string|max:1000',
        ]);
        $status = $season->calendar(\Carbon\Carbon::parse($data['counted_on']));
        $n = 0;
        foreach ($data['rows'] as $r) {
            if (collect($r)->except('plot_id')->filter(fn ($v) => $v !== null && $v !== '')->isEmpty()) {
                continue;
            }
            CropPlotCount::create(['crop_season_id' => $season->id, 'crop_plot_id' => $r['plot_id'], 'counted_on' => $data['counted_on'], 'week_no' => $status['week'],
                'living' => $r['living'] ?? null, 'flowering' => $r['flowering'] ?? null, 'assessed' => $r['assessed'] ?? null, 'diseased' => $r['diseased'] ?? null,
                'pest_affected' => $r['pest_affected'] ?? null, 'notes' => $r['notes'] ?? null, 'user_id' => $request->user()->id]);
            $n++;
        }

        return back()->with($n ? 'success' : 'warning', $n ? "Weekly counts saved for {$n} plots." : 'Nothing to save: enter at least one count.');
    }

    public function importPreview(Request $request, CropSeason $season, CropTrackerImporter $importer)
    {
        $request->validate(['workbook' => 'required|file|extensions:xlsx,xlsm,xls|max:20480']);
        $file = $request->file('workbook');
        $path = $file->storeAs('imports', Str::uuid() . '.' . $file->getClientOriginalExtension(), 'local');
        try {
            $parsed = $importer->parse(storage_path('app/private/' . $path), $season);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['workbook' => 'That file could not be read as the tracker workbook: ' . Str::limit($e->getMessage(), 120)]);
        }
        $hash = sha1_file(storage_path('app/private/' . $path));
        $batch = ImportBatch::create(['kind' => 'crop_tracker', 'target_id' => $season->id, 'filename' => $file->getClientOriginalName(), 'stored_path' => $path,
            'status' => 'previewed', 'summary' => $parsed['summary'] + ['hash' => $hash, 'error_list' => array_slice($parsed['errors'], 0, 50)], 'user_id' => $request->user()->id]);
        $already = ImportBatch::where('kind', 'crop_tracker')->where('target_id', $season->id)->where('status', 'imported')->get()
            ->contains(fn ($b) => ($b->summary['hash'] ?? null) === $hash);

        return view('crops.import-preview', ['pagetitle' => 'Import tracker · ' . $season->name, 'season' => $season, 'batch' => $batch, 'parsed' => $parsed, 'already' => $already]);
    }

    public function importConfirm(Request $request, CropSeason $season, ImportBatch $batch, CropTrackerImporter $importer)
    {
        abort_unless($batch->kind === 'crop_tracker' && $batch->target_id === $season->id && $batch->status === 'previewed', 404);
        $parsed = $importer->parse(storage_path('app/private/' . $batch->stored_path), $season);
        $saleErrors = $importer->apply($parsed, $season, $request->user());
        $batch->update(['status' => 'imported', 'summary' => $batch->summary + ['sale_errors' => $saleErrors]]);
        $s = $parsed['summary'];

        return redirect()->route('crops.scorecard', $season)->with($saleErrors ? 'warning' : 'success',
            "Imported {$s['weekly']} weekly counts, {$s['harvest_rows']} harvest rows ({$s['harvest_kg']} kg) and {$s['costs']} costs (₦" . number_format($s['cost_total']) . ').'
            . ($saleErrors ? ' ' . count($saleErrors) . ' sales were skipped; see the import history.' : ''));
    }
}
