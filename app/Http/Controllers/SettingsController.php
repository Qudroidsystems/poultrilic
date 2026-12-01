<?php

namespace App\Http\Controllers;

use App\Support\FarmSettings;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:View settings', ['only' => ['index']]);
        $this->middleware('permission:Update settings', ['only' => ['update']]);
    }

    public function index()
    {
        return view('settings.index', [
            'pagetitle' => 'Settings',
            'settings' => FarmSettings::all(),
            'fields' => FarmSettings::FIELDS,
            'defaults' => FarmSettings::DEFAULTS,
            'textFields' => FarmSettings::TEXT_FIELDS,
            'texts' => collect(FarmSettings::TEXT_FIELDS)->mapWithKeys(fn ($m, $k) => [$k => FarmSettings::text($k)])->all(),
        ]);
    }

    public function update(Request $request)
    {
        $rules = [];
        foreach (array_keys(FarmSettings::FIELDS) as $key) {
            $rules[$key] = 'required|numeric|min:0|max:1000000000';
        }
        $rules['use_recorded_expenses'] = 'nullable|boolean';
        $rules['plot_size_m2'] = 'nullable|numeric|min:1|max:100000';
        $rules['scorecard_block_share'] = 'nullable|numeric|min:1|max:100';
        $rules['scorecard_sale_share'] = 'nullable|numeric|min:1|max:100';
        $rules['po_approval_limit'] = 'nullable|numeric|min:0';
        $rules['biosecurity_contact_hours'] = 'nullable|integer|min:0|max:720';
        $rules['competency_rule'] = 'nullable|integer|in:0,1,2';
        $rules['heat_stress_c'] = 'nullable|numeric|min:20|max:50';
        $rules['spray_wind_kmh'] = 'nullable|numeric|min:1|max:60';
        $rules['heavy_rain_mm'] = 'nullable|numeric|min:1|max:300';
        foreach (array_keys(FarmSettings::TEXT_FIELDS) as $key) {
            $rules[$key] = 'nullable|string|max:255';
        }

        $validated = $request->validate($rules);
        $validated['use_recorded_expenses'] = $request->boolean('use_recorded_expenses') ? 1 : 0;
        foreach (['plot_size_m2', 'scorecard_block_share', 'scorecard_sale_share', 'po_approval_limit', 'biosecurity_contact_hours', 'competency_rule', 'heat_stress_c', 'spray_wind_kmh', 'heavy_rain_mm'] as $optional) {
            if (($validated[$optional] ?? null) === null) {
                unset($validated[$optional]);
            }
        }
        foreach (array_keys(FarmSettings::TEXT_FIELDS) as $key) {
            $validated[$key] = trim((string) ($validated[$key] ?? ''));
        }

        FarmSettings::set($validated);

        return redirect()->route('settings.index')->with('success', 'Settings saved.');
    }
}
