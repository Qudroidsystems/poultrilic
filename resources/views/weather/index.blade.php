@extends('layouts.page')
@php $tz = config('poultrilic.timezone'); $tone = ['danger' => 'danger', 'warning' => 'warning', 'info' => 'info']; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-sun-cloudy-line', 'title' => 'Weather', 'subtitle' => 'The week ahead for the farm, what to do about it, good hours for spraying, and the farm\'s own rain gauge.',
        'crumbs' => ['Weather' => null], 'actions' => $location ? '<form method="POST" action="' . route('weather.refresh') . '" class="d-inline">' . csrf_field() . '<button class="btn btn-sm btn-light"><i class="ri-refresh-line"></i> Update forecast</button></form>' : ''])
    @unless ($location)<div class="alert alert-info fs-13">Set the farm's latitude and longitude in Prices & Costs › Business details to get forecasts. (Prime Farm in Ondo State is roughly 7.1 N, 4.8 E; use the farm's exact point.)</div>@endunless
    @if ($provider === 'open-meteo' && ! config('poultrilic.weather.key'))<div class="alert alert-warning fs-12 py-2">Using Open-Meteo's free service, which is for non-commercial use. For the farm business, take an Open-Meteo API plan or use OpenWeather (set WEATHER_PROVIDER and WEATHER_API_KEY in .env).</div>@endif
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card"><div class="card-header d-flex justify-content-between"><h5 class="card-title mb-0">Next 7 days</h5><span class="fs-12 text-muted">{{ $updated ? 'updated ' . \Carbon\Carbon::parse($updated)->timezone($tz)->format('D j M H:i') : 'no forecast yet' }}</span></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0 fs-13 text-center">
                    <thead class="table-light"><tr><th class="text-start">Day</th><th>High</th><th>Low</th><th>Rain</th><th>Chance</th><th>Wind</th><th>Humidity</th></tr></thead>
                    @forelse ($days as $d)<tr><td class="text-start">{{ $d->day->format('D j M') }}</td><td class="{{ $d->t_max >= \App\Support\FarmSettings::get('heat_stress_c') ? 'text-danger fw-semibold' : '' }}">{{ $d->t_max !== null ? round($d->t_max) . '°' : '' }}</td><td>{{ $d->t_min !== null ? round($d->t_min) . '°' : '' }}</td>
                        <td>{{ $d->rain_mm !== null ? $d->rain_mm . ' mm' : '' }}</td><td>{{ $d->rain_chance !== null ? $d->rain_chance . '%' : '' }}</td><td>{{ $d->wind_kmh !== null ? round($d->wind_kmh) . ' km/h' : '' }}</td><td>{{ $d->humidity !== null ? $d->humidity . '%' : '' }}</td></tr>
                    @empty<tr><td colspan="7" class="text-muted">No forecast yet.</td></tr>@endforelse
                </table></div></div>
            <div class="card"><div class="card-header"><h5 class="card-title mb-0">What to do</h5></div>
                <ul class="list-group list-group-flush fs-13">@forelse ($advice as $a)<li class="list-group-item"><span class="badge bg-{{ $tone[$a['level']] }}-subtle text-{{ $tone[$a['level']] }} me-1">{{ $a['day']->format('D j M') }}</span><strong>{{ $a['title'] }}</strong><div>{{ $a['message'] }}</div></li>@empty<li class="list-group-item text-muted">Nothing unusual expected.</li>@endforelse</ul>
                <div class="card-footer fs-11 text-muted">Simple rules on the thresholds in Prices & Costs. Always check the label and the field before spraying.</div></div>
        </div>
        <div class="col-xl-4">
            <div class="card"><div class="card-header"><h5 class="card-title mb-0">Spraying windows (48 h)</h5></div>
                <ul class="list-group list-group-flush fs-13">@forelse ($windows as $w)<li class="list-group-item">{{ $w['from']->format('D H:i') }} – {{ $w['to']->format('H:i') }} <span class="text-muted">· wind up to {{ round($w['max_wind']) }} km/h, no rain for 4 h after</span></li>@empty<li class="list-group-item text-muted">No good window in the next 48 hours (or no hourly forecast).</li>@endforelse</ul></div>
            <div class="card"><div class="card-header"><h5 class="card-title mb-0">Farm rain gauge</h5></div>
                <div class="card-body fs-13 pb-0">This month <strong>{{ $rain['this_month'] }} mm</strong> · last month {{ $rain['last_month'] }} mm · this year {{ $rain['year'] }} mm</div>
                <form method="POST" action="{{ route('weather.observe') }}" class="card-body row g-2">@csrf
                    <div class="col-6"><input type="date" name="day" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                    <div class="col-6"><input type="number" step="any" min="0" name="rain_mm" class="form-control form-control-sm" placeholder="Rain mm"></div>
                    <div class="col-6"><input type="number" step="any" name="t_max" class="form-control form-control-sm" placeholder="Max °C"></div>
                    <div class="col-6"><input type="number" step="any" name="t_min" class="form-control form-control-sm" placeholder="Min °C"></div>
                    <div class="col-12"><button class="btn btn-sm btn-success">Save reading</button></div>
                </form>
                <ul class="list-group list-group-flush fs-12">@foreach ($observed as $o)<li class="list-group-item d-flex justify-content-between"><span>{{ $o->day->format('D j M') }}</span><span>{{ $o->rain_mm !== null ? $o->rain_mm . ' mm' : '' }}{{ $o->t_max !== null ? ' · ' . $o->t_max . '°' : '' }}</span></li>@endforeach</ul></div>
        </div>
    </div>
@endsection
