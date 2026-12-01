<?php

namespace App\Http\Controllers;

use App\Services\AlertCenter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The alerts centre: everything needing attention, per person. */
class AlertController extends Controller
{
    public function __construct(private AlertCenter $center)
    {
    }

    public function index(Request $request)
    {
        $all = $this->center->forUser($request->user(), true);
        $module = $request->query('module');

        return view('alerts.index', ['pagetitle' => 'Alerts', 'module' => $module, 'showHidden' => $request->boolean('hidden'),
            'alerts' => $all->when($module, fn ($c) => $c->where('module', $module))->when(! $request->boolean('hidden'), fn ($c) => $c->reject(fn ($a) => $a['hidden']))->values(),
            'counts' => $all->reject(fn ($a) => $a['hidden'])->countBy('module'), 'hiddenCount' => $all->where('hidden', true)->count()]);
    }

    public function count(Request $request)
    {
        return response()->json($this->center->countFor($request->user()));
    }

    public function dismiss(Request $request)
    {
        $d = $request->validate(['key' => ['required', 'string', 'max:191'], 'days' => ['nullable', 'integer', 'min:1', 'max:30']]);
        $this->center->dismiss($request->user(), $d['key'], $d['days'] ?? null);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    public function restore(Request $request)
    {
        $this->center->restore($request->user(), $request->validate(['key' => ['required', 'string', 'max:191']])['key']);

        return back();
    }

    public function refresh()
    {
        $this->center->all(true);

        return back()->with('success', 'Alerts checked again.');
    }

    public function digest(Request $request)
    {
        $request->user()->update($request->validate(['alert_digest' => ['required', Rule::in(['off', 'danger', 'all'])]]));

        return back()->with('success', 'Daily email updated.');
    }
}
