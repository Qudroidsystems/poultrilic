@extends('layouts.page')
@php
    use App\Models\FuelPurchase as FP;
    use App\Models\PowerEvent as PE;
    $s = $summary;
    $tz = config('poultrilic.timezone');
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-flashlight-line', 'title' => 'Energy and fuel',
        'subtitle' => 'Fuel bought into the drums and drawn into the generator and pumps, power cuts, prepaid electricity units, and what power costs the farm a day and per crate of eggs.',
        'crumbs' => ['Energy' => null], 'actions' => '<a href="' . route('equipment.index') . '" class="btn btn-sm btn-light"><i class="ri-tools-line"></i> Equipment</a>'])

    @if ($s['open_outage'])<div class="alert alert-warning fs-13">Power has been off since {{ $s['open_outage']->started_at->timezone($tz)->format('D j M, H:i') }}.</div>@endif
    @foreach ($stock as $t => $f)
        @if ($f['days_left'] !== null && $f['days_left'] < 3)<div class="alert alert-danger fs-13">About {{ $f['days_left'] }} day(s) of {{ strtolower(FP::TYPES[$t]) }} left ({{ number_format($f['on_hand']) }} L at {{ $f['per_day'] }} L a day). Buy fuel.</div>@endif
    @endforeach

    <div class="row g-3 my-1">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Power cost, 30 days', 'value' => '₦' . number_format($s['cost_30']), 'sub' => '₦' . number_format($s['cost_per_day']) . ' a day (fuel and electricity)', 'icon' => 'ri-flashlight-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Power cost per crate', 'value' => $s['cost_per_crate'] !== null ? '₦' . number_format($s['cost_per_crate']) : '—', 'sub' => number_format($s['crates_30']) . ' crates laid in 30 days', 'icon' => 'ri-egg-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Power cuts, 30 days', 'value' => $s['outages_30'], 'sub' => $s['off_hours_30'] . ' h off · ' . $s['off_per_day'] . ' h a day', 'icon' => 'ri-shut-down-line', 'tone' => $s['off_per_day'] > 8 ? 'warning' : 'info'])</div>
        <div class="col-6 col-xl-3">
            @php $first = collect($stock)->first(); $firstType = array_key_first($stock); @endphp
            @include('partials.kpi', ['label' => 'Fuel in the drums', 'value' => $first ? number_format($first['on_hand']) . ' L' : '—', 'sub' => $first ? FP::TYPES[$firstType] . ($first['days_left'] !== null ? ' · ' . $first['days_left'] . ' days at ' . $first['per_day'] . ' L/day' : '') : 'record fuel bought', 'icon' => 'ri-gas-station-line', 'tone' => $first && $first['days_left'] !== null && $first['days_left'] < 3 ? 'danger' : 'success'])
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Generators and pumps (30 days)</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Equipment</th><th class="text-end">Hours run</th><th class="text-end">Hours a day</th><th class="text-end">Fuel</th><th class="text-end">Litres per hour</th></tr></thead>
                        @forelse ($s['generators'] as $g)
                            <tr><td><a href="{{ route('equipment.show', $g['equipment']) }}">{{ $g['equipment']->label() }}</a></td><td class="text-end">{{ $g['hours'] !== null ? number_format($g['hours'], 1) : '—' }}</td><td class="text-end">{{ $g['per_day'] ?? '—' }}</td>
                                <td class="text-end">{{ number_format($g['fuel']) }} L</td><td class="text-end">{{ $g['l_per_hour'] ?? '—' }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="text-muted">Add generators in the equipment register (with a running-hours meter) to see their running and fuel use.</td></tr>
                        @endforelse
                    </table>
                </div>
                <div class="card-footer fs-12 text-muted">Record the hour meter and fuel added on each generator's equipment page. A sudden rise in litres per hour points to a fault or fuel going missing.</div>
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Power cost by month</h5></div>
                <table class="table table-sm mb-0 fs-13">
                    <thead class="table-light"><tr><th>Month</th><th class="text-end">Fuel</th><th class="text-end">Electricity units</th><th class="text-end">Total</th></tr></thead>
                    @foreach ($s['months'] as $m)<tr><td>{{ $m['month']->format('M Y') }}</td><td class="text-end">₦{{ number_format($m['fuel']) }}</td><td class="text-end">₦{{ number_format($m['grid']) }}</td><td class="text-end fw-medium">₦{{ number_format($m['total']) }}</td></tr>@endforeach
                </table>
            </div>

            <div class="row g-3">
                <div class="col-md-6"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">Fuel bought</h5></div>
                    <ul class="list-group list-group-flush fs-13">@forelse ($purchases as $p)<li class="list-group-item d-flex justify-content-between"><span>{{ $p->bought_on->format('j M') }} · {{ FP::TYPES[$p->fuel_type] }} {{ number_format($p->litres) }} L{{ $p->vendor ? ' · ' . $p->vendor : '' }}</span>
                        <span class="text-nowrap">₦{{ number_format($p->cost) }} @can('Record maintenance')<form method="POST" action="{{ route('energy.fuel.destroy', $p) }}" class="d-inline" onsubmit="return confirm('Delete?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0"><i class="ri-delete-bin-line"></i></button></form>@endcan</span></li>@empty<li class="list-group-item text-muted">None yet.</li>@endforelse</ul></div></div>
                <div class="col-md-6"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">Fuel put into equipment</h5></div>
                    <ul class="list-group list-group-flush fs-13">@forelse ($draws as $l)<li class="list-group-item d-flex justify-content-between"><span>{{ $l->logged_on->format('j M') }} · {{ $l->equipment->name }}</span><span>{{ rtrim(rtrim(number_format($l->fuel_litres, 2), '0'), '.') }} L {{ $l->from_fuel_stock ? '(drums)' : ($l->cost ? '₦' . number_format($l->cost) : '') }}</span></li>@empty<li class="list-group-item text-muted">None yet.</li>@endforelse</ul></div></div>
            </div>

            <div class="card mt-3">
                <div class="card-header"><h5 class="card-title mb-0">Power log</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Date</th><th>What</th><th>Details</th><th></th></tr></thead>
                        @forelse ($events as $e)
                            <tr><td class="text-nowrap">{{ $e->event_on->format('j M') }}</td><td>{{ PE::KINDS[$e->kind] }}</td>
                                <td>@if ($e->kind === 'outage'){{ $e->started_at->timezone($tz)->format('H:i') }} – {{ $e->ended_at ? $e->ended_at->timezone($tz)->format(($e->ended_at->timezone($tz)->isSameDay($e->started_at->timezone($tz)) ? '' : 'j M ') . 'H:i') . ' (' . $e->hours . ' h)' : 'still off' }}
                                    @if (! $e->ended_at) @can('Record maintenance')<form method="POST" action="{{ route('energy.power.back', $e) }}" class="d-inline-flex gap-1 ms-1">@csrf<input type="date" name="end_on" value="{{ $today }}" class="form-control form-control-sm" style="width:9rem"><input type="time" name="end_time" class="form-control form-control-sm" style="width:6rem" required><button class="btn btn-sm btn-soft-success">Power back</button></form>@endcan @endif
                                    @else{{ collect([$e->kwh ? rtrim(rtrim(number_format($e->kwh, 2), '0'), '.') . ' kWh' : null, $e->amount ? '₦' . number_format($e->amount) : null, $e->reference])->filter()->implode(' · ') }}@endif
                                    {{ $e->notes ? ' · ' . $e->notes : '' }}</td>
                                <td>@can('Record maintenance')<form method="POST" action="{{ route('energy.power.destroy', $e) }}" onsubmit="return confirm('Delete?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0"><i class="ri-delete-bin-line"></i></button></form>@endcan</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-muted text-center">Nothing recorded yet.</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            @can('Record maintenance')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Fuel bought into the drums</h5></div>
                    <form method="POST" action="{{ route('energy.fuel.store') }}" class="card-body row g-2">@csrf
                        <div class="col-6"><input type="date" name="bought_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-6"><select name="fuel_type" class="form-select form-select-sm">@foreach (FP::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                        <div class="col-6"><input type="number" step="any" min="0" name="litres" class="form-control form-control-sm" placeholder="Litres" required></div>
                        <div class="col-6"><input type="number" step="any" min="0" name="cost" class="form-control form-control-sm" placeholder="Total paid ₦" required></div>
                        <div class="col-6"><input name="vendor" class="form-control form-control-sm" placeholder="Filling station / seller"></div>
                        <div class="col-6"><input name="reference" class="form-control form-control-sm" placeholder="Receipt no."></div>
                        <div class="col-12"><button class="btn btn-sm btn-success">Save</button> <span class="fs-11 text-muted">When fuel goes into a generator, record it on that generator's page and tick "from the drums".</span></div>
                    </form>
                </div>
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Power</h5></div>
                    <form method="POST" action="{{ route('energy.power.store') }}" class="card-body row g-2" id="powerForm">@csrf
                        <div class="col-7"><select name="kind" class="form-select form-select-sm" id="pKind">@foreach (PE::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                        <div class="col-5"><input type="date" name="event_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-6 pk-outage"><label class="form-label fs-12">Went off at</label><input type="time" name="start_time" class="form-control form-control-sm"></div>
                        <div class="col-6 pk-outage"><label class="form-label fs-12">Came back at (blank if still off)</label><input type="time" name="end_time" class="form-control form-control-sm"></div>
                        <div class="col-12 pk-outage"><input type="date" name="end_on" class="form-control form-control-sm" title="Came back on (if another day)"></div>
                        <div class="col-6 pk-grid_token"><input type="number" step="any" min="0" name="amount" class="form-control form-control-sm" placeholder="Paid ₦"></div>
                        <div class="col-6 pk-grid_token pk-grid_reading pk-solar_reading"><input type="number" step="any" min="0" name="kwh" class="form-control form-control-sm" placeholder="kWh"></div>
                        <div class="col-12 pk-grid_token"><input name="reference" class="form-control form-control-sm" placeholder="Token / receipt no."></div>
                        <div class="col-12"><input name="notes" class="form-control form-control-sm" placeholder="Notes"></div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">Save</button></div>
                    </form>
                </div>
            @endcan
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Fuel store</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($stock as $t => $f)
                        <li class="list-group-item"><div class="d-flex justify-content-between"><strong>{{ FP::TYPES[$t] }}</strong><span>{{ number_format($f['on_hand'], 1) }} L</span></div>
                            <div class="fs-12 text-muted">bought {{ number_format($f['bought']) }} L · put into equipment {{ number_format($f['drawn']) }} L{{ $f['per_day'] ? ' · ' . $f['per_day'] . ' L a day' : '' }}</div></li>
                    @empty
                        <li class="list-group-item text-muted">No fuel bought into drums yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
<script>
(function () {
    const k = document.getElementById('pKind');
    if (!k) return;
    const sync = () => document.querySelectorAll('#powerForm [class*="pk-"]').forEach(el => el.classList.toggle('d-none', !el.classList.contains('pk-' + k.value)));
    k.addEventListener('change', sync); sync();
})();
</script>
@endpush
