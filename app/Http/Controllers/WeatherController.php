<?php

namespace App\Http\Controllers;

use App\Models\WeatherDay;
use App\Services\DiaryRecorder;
use App\Services\WeatherBook;
use Illuminate\Http\Request;

/** Weather forecast, advice, spraying windows and the farm rain gauge. Open to everyone signed in. */
class WeatherController extends Controller
{
    public function __construct(private WeatherBook $book)
    {
    }

    public function index()
    {
        return view('weather.index', ['pagetitle' => 'Weather', 'today' => DiaryRecorder::today(), 'location' => $this->book->location(), 'provider' => $this->book->provider()->name(),
            'days' => $this->book->forecast(), 'advice' => $this->book->advice(), 'windows' => $this->book->sprayWindows(), 'rain' => $this->book->rainfall(),
            'updated' => WeatherDay::where('kind', 'forecast')->max('updated_at'),
            'observed' => WeatherDay::where('kind', 'observed')->latest('day')->limit(14)->get()]);
    }

    public function refresh()
    {
        try {
            $n = $this->book->fetch();
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['weather' => 'The weather service could not be reached just now. Try again later.']);
        }

        return back()->with('success', "Forecast updated ({$n} days).");
    }

    public function observe(Request $request)
    {
        $this->book->observe($request->validate(['day' => ['required', 'date', 'before_or_equal:' . DiaryRecorder::today()], 'rain_mm' => ['nullable', 'numeric', 'min:0', 'max:500'],
            't_max' => ['nullable', 'numeric', 'between:-5,55'], 't_min' => ['nullable', 'numeric', 'between:-5,55'], 'notes' => ['nullable', 'string', 'max:255']]), $request->user());

        return back()->with('success', 'Reading saved.');
    }
}
