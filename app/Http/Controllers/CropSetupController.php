<?php

namespace App\Http\Controllers;

use App\Models\Crop;
use App\Models\CropActivityTemplate;
use App\Models\CropProfileChange;
use App\Services\CropProfileSuggester;
use App\Support\CropTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Crop profiles (admin): crop period, growth stages by week, activities per stage, varieties, suggestions and change log. */
class CropSetupController extends Controller
{
    public function __construct(private CropProfileSuggester $suggester)
    {
        $this->middleware('permission:Manage crop setup');
    }

    public function index()
    {
        return view('crops.setup.index', [
            'pagetitle' => 'Crop profiles',
            'crops' => Crop::withCount(['stages', 'activities', 'varieties', 'seasons'])->orderBy('name')->get(),
            'templates' => CropTemplates::TEMPLATES,
        ]);
    }

    public function store(Request $request)
    {
        if ($request->filled('template')) {
            $request->validate(['template' => ['required', Rule::in(array_keys(CropTemplates::TEMPLATES))]]);
            $crop = CropTemplates::install($request->input('template'), $request->user()?->id);

            return redirect()->route('crops.setup.edit', $crop)->with('success', "{$crop->name} profile added from the starter template. Check every stage and timing for your farm.");
        }

        $data = $request->validate(['name' => 'required|string|max:80', 'reference' => ['required', Rule::in(['transplant', 'sowing'])],
            'cycle_weeks' => 'required|integer|min:1|max:200', 'first_harvest_week' => 'nullable|integer|min:1|max:200']);
        $slug = Str::slug($data['name']);
        $n = 2;
        while (Crop::where('slug', $slug)->exists()) {
            $slug = Str::slug($data['name']) . '-' . $n++;
        }
        $crop = Crop::create($data + ['slug' => $slug, 'grades' => ['A', 'B', 'C', 'Reject']]);
        CropProfileChange::create(['crop_id' => $crop->id, 'user_id' => $request->user()?->id, 'summary' => 'Profile created.']);

        return redirect()->route('crops.setup.edit', $crop)->with('success', "{$crop->name} added. Now add its growth stages and activities.");
    }

    public function edit(Crop $crop)
    {
        $crop->load('stages', 'activities', 'varieties', 'changes.user');

        return view('crops.setup.edit', [
            'pagetitle' => $crop->name . ' profile',
            'crop' => $crop,
            'suggestions' => $this->suggester->suggestions($crop),
        ]);
    }

    public function update(Request $request, Crop $crop)
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'family' => 'nullable|string|max:120',
            'reference' => ['required', Rule::in(['transplant', 'sowing'])],
            'nursery_days_min' => 'nullable|integer|min:0|max:365',
            'nursery_days_max' => 'nullable|integer|min:0|max:365|gte:nursery_days_min',
            'cycle_weeks' => 'required|integer|min:1|max:200',
            'first_harvest_week' => 'nullable|integer|min:1|max:200',
            'first_harvest_week_min' => 'nullable|integer|min:1|max:200',
            'first_harvest_week_max' => 'nullable|integer|min:1|max:200',
            'crate_kg' => 'required|numeric|min:0.1|max:1000',
            'grades' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:3000',
            'stages' => 'array', 'stages.*.id' => 'nullable|integer', 'stages.*.remove' => 'nullable', 'stages.*.name' => 'nullable|string|max:120',
            'stages.*.start_week' => 'nullable|integer|min:0|max:200', 'stages.*.end_week' => 'nullable|integer|min:0|max:200',
            'stages.*.signs' => 'nullable|string|max:255', 'stages.*.watch_for' => 'nullable|string|max:255',
            'activities' => 'array', 'activities.*.id' => 'nullable|integer', 'activities.*.remove' => 'nullable', 'activities.*.name' => 'nullable|string|max:160',
            'activities.*.activity_type' => ['nullable', Rule::in(array_keys(CropActivityTemplate::TYPES))],
            'activities.*.start_week' => 'nullable|integer|min:0|max:200', 'activities.*.end_week' => 'nullable|integer|min:0|max:200',
            'activities.*.frequency' => ['nullable', Rule::in(array_keys(CropActivityTemplate::FREQUENCIES))],
            'activities.*.times_per_week' => 'nullable|integer|min:1|max:14',
            'activities.*.who' => 'nullable|string|max:120', 'activities.*.notes' => 'nullable|string|max:255',
            'varieties' => 'array', 'varieties.*.id' => 'nullable|integer', 'varieties.*.remove' => 'nullable', 'varieties.*.name' => 'nullable|string|max:120', 'varieties.*.code' => 'nullable|string|max:12',
            'varieties.*.seed_company' => 'nullable|string|max:120', 'varieties.*.days_to_maturity' => 'nullable|integer|min:1|max:1000',
            'varieties.*.first_harvest_week' => 'nullable|integer|min:1|max:200', 'varieties.*.resistance' => 'nullable|string|max:255',
        ]);

        $changes = [];
        $profile = collect($data)->except(['stages', 'activities', 'varieties', 'grades'])->all();
        $profile['active'] = $request->boolean('active');
        $profile['grades'] = array_values(array_filter(array_map('trim', explode(',', (string) ($data['grades'] ?? ''))))) ?: ['A', 'B', 'C', 'Reject'];
        $crop->fill($profile);
        foreach ($crop->getDirty() as $field => $new) {
            $changes[] = str_replace('_', ' ', $field) . ': ' . (is_array($old = $crop->getOriginal($field)) ? implode(', ', $old) : ($old ?? '—')) . ' → ' . (is_array($new) ? implode(', ', $new) : $new);
        }
        $crop->save();

        $changes = array_merge($changes,
            $this->syncRows($crop->stages(), $data['stages'] ?? [], fn ($r) => filled($r['name'] ?? null) && isset($r['start_week'], $r['end_week']), function ($r, $i) {
                $start = (int) $r['start_week'];

                return ['name' => $r['name'], 'start_week' => $start, 'end_week' => max($start, (int) $r['end_week']), 'signs' => $r['signs'] ?? null, 'watch_for' => $r['watch_for'] ?? null, 'sort' => $i];
            }, 'stage'),
            $this->syncRows($crop->activities(), $data['activities'] ?? [], fn ($r) => filled($r['name'] ?? null) && isset($r['start_week'], $r['end_week']), function ($r, $i) {
                $start = (int) $r['start_week'];

                return ['name' => $r['name'], 'activity_type' => $r['activity_type'] ?? 'other', 'start_week' => $start, 'end_week' => max($start, (int) $r['end_week']),
                    'frequency' => $r['frequency'] ?? 'weekly', 'times_per_week' => ($r['frequency'] ?? null) === 'times_week' ? ($r['times_per_week'] ?? 2) : null,
                    'who' => $r['who'] ?? null, 'notes' => $r['notes'] ?? null, 'sort' => $i];
            }, 'activity'),
            $this->syncRows($crop->varieties(), $data['varieties'] ?? [], fn ($r) => filled($r['name'] ?? null), fn ($r) => [
                'name' => $r['name'], 'code' => $r['code'] ?? null, 'seed_company' => $r['seed_company'] ?? null,
                'days_to_maturity' => $r['days_to_maturity'] ?? null, 'first_harvest_week' => $r['first_harvest_week'] ?? null, 'resistance' => $r['resistance'] ?? null,
            ], 'variety'),
        );

        if ($changes) {
            CropProfileChange::create(['crop_id' => $crop->id, 'user_id' => $request->user()?->id, 'summary' => \Illuminate\Support\Str::limit(implode('; ', $changes), 490)]);
        }

        return redirect()->route('crops.setup.edit', $crop)->with('success', $changes ? 'Profile saved. The change is logged.' : 'No changes.');
    }

    /** Update, add and remove child rows from the form; returns change notes. Rows with "remove" ticked are deleted. */
    private function syncRows($relation, array $rows, callable $valid, callable $map, string $noun): array
    {
        $existing = $relation->get()->keyBy('id');
        $notes = [];
        foreach (array_values($rows) as $i => $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id && isset($existing[$id])) {
                if (! empty($row['remove'])) {
                    $notes[] = "removed {$noun} {$existing[$id]->name}";
                    $existing[$id]->delete();
                    continue;
                }
                if ($valid($row)) {
                    $existing[$id]->fill($map($row, $i));
                    if (array_diff(array_keys($existing[$id]->getDirty()), ['sort'])) {
                        $notes[] = "changed {$noun} {$existing[$id]->name}";
                    }
                    $existing[$id]->save();
                }
            } elseif ($valid($row) && empty($row['remove'])) {
                $relation->create($map($row, $i));
                $notes[] = "added {$noun} {$row['name']}";
            }
        }

        return $notes;
    }

    public function accept(Request $request, Crop $crop)
    {
        $summary = $this->suggester->accept($crop, (string) $request->input('key'), $request->user()?->id);

        return back()->with($summary ? 'success' : 'warning', $summary ?: 'That suggestion no longer applies.');
    }

    public function destroy(Crop $crop)
    {
        if ($crop->seasons()->exists()) {
            return back()->with('warning', "{$crop->name} has seasons recorded, so its profile can't be deleted. Switch it off instead.");
        }
        $crop->delete();

        return redirect()->route('crops.setup.index')->with('success', "{$crop->name} profile deleted.");
    }
}
