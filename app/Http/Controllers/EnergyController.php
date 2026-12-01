<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\EquipmentLog;
use App\Models\FuelPurchase;
use App\Models\PowerEvent;
use App\Services\DiaryRecorder;
use App\Services\EnergyBook;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Energy and fuel register (uses the equipment permissions). */
class EnergyController extends Controller
{
    public function __construct(private EnergyBook $book)
    {
        $this->middleware('permission:View equipment', ['only' => ['index']]);
        $this->middleware('permission:Record maintenance', ['only' => ['storeFuel', 'destroyFuel', 'storePower', 'endOutage', 'destroyPower']]);
    }

    public function index()
    {
        return view('energy.index', ['pagetitle' => 'Energy and fuel', 'today' => DiaryRecorder::today(), 'summary' => $this->book->summary(), 'stock' => $this->book->fuelStock(),
            'purchases' => FuelPurchase::latest('bought_on')->latest('id')->limit(12)->get(),
            'draws' => EquipmentLog::with('equipment')->where('kind', 'fuel')->latest('logged_on')->latest('id')->limit(12)->get(),
            'events' => PowerEvent::latest('event_on')->latest('id')->limit(20)->get(),
            'generators' => Equipment::whereIn('category', ['generator', 'pump', 'tractor', 'vehicle'])->whereNotIn('status', Equipment::GONE)->orderBy('name')->get()]);
    }

    public function storeFuel(Request $request)
    {
        $d = $request->validate(['bought_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'fuel_type' => ['required', Rule::in(array_keys(FuelPurchase::TYPES))],
            'litres' => ['required', 'numeric', 'min:0.1'], 'cost' => ['required', 'numeric', 'min:0'], 'vendor' => ['nullable', 'string', 'max:120'], 'reference' => ['nullable', 'string', 'max:60']]);
        $p = $this->book->buyFuel($d, $request->user());

        return back()->with('success', number_format($p->litres) . ' L of ' . strtolower(FuelPurchase::TYPES[$p->fuel_type]) . ' added to the fuel store (₦' . number_format($p->cost) . ' in Expenses).');
    }

    public function destroyFuel(FuelPurchase $purchase)
    {
        $this->book->deleteFuel($purchase);

        return back()->with('success', 'Fuel purchase deleted.');
    }

    public function storePower(Request $request)
    {
        $d = $request->validate(['kind' => ['required', Rule::in(array_keys(PowerEvent::KINDS))], 'event_on' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()],
            'start_time' => ['nullable', 'date_format:H:i'], 'end_on' => ['nullable', 'date'], 'end_time' => ['nullable', 'date_format:H:i'],
            'kwh' => ['nullable', 'numeric', 'min:0'], 'amount' => ['nullable', 'numeric', 'min:0'], 'reference' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:255']]);
        $ev = $this->book->recordPower($d, $request->user());

        return back()->with('success', PowerEvent::KINDS[$ev->kind] . ' recorded.');
    }

    public function endOutage(Request $request, PowerEvent $event)
    {
        $d = $request->validate(['end_on' => ['required', 'date'], 'end_time' => ['required', 'date_format:H:i']]);
        $this->book->endOutage($event, $d['end_on'], $d['end_time']);

        return back()->with('success', 'Power back: ' . $event->fresh()->hours . ' hours off.');
    }

    public function destroyPower(PowerEvent $event)
    {
        $this->book->deletePower($event);

        return back()->with('success', 'Deleted.');
    }
}
