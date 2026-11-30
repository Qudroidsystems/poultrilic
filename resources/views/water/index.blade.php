@extends('layouts.page')
@php
    use App\Models\WaterUse;
    use App\Models\WaterSource;
    use App\Support\Area;
    $u = auth()->user();
    $L = fn ($v) => $v === null ? '—' : number_format($v);
    $actions = '<a href="' . route('water.sources') . '" class="btn btn-sm btn-light"><i class="ri-settings-3-line"></i> Sources and tanks</a>';
    $flagged = $daily->where('flag', true);
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-water-flash-line', 'title' => 'Water use register',
        'subtitle' => 'Water drawn from each source and water used: birds, livestock, ponds, irrigation, spraying, cleaning, egg washing, the house. Litres typed on diary entries are added here by themselves.',
        'crumbs' => ['Water' => null], 'actions' => $actions])

    @if ($sources->isEmpty())
        <div class="alert alert-info fs-13">Start by adding your water sources (borehole, public supply, rainwater, tanker) and tanks on <a href="{{ route('water.sources') }}" class="alert-link">Sources and tanks</a>.</div>
    @endif
    @foreach ($flocks as $f)
        @foreach ($f['alerts'] as [$tone, $msg])<div class="alert alert-{{ $tone }} fs-13 mb-2"><a href="{{ route('water.flock', $f['flock']) }}" class="alert-link">{{ $f['flock']->display_name }}</a>: {{ $msg }}</div>@endforeach
    @endforeach
    @if ($flagged->isNotEmpty())
        <div class="alert alert-warning fs-13">On {{ $flagged->count() }} day(s) in the last two weeks more than {{ (int) (\App\Services\WaterBook::GAP_SHARE * 100) }}% of the water drawn was not recorded as used
            (e.g. {{ $flagged->first()['date']->format('D j M') }}: {{ $L($flagged->first()['gap']) }} litres). Look for leaks, tanks overflowing, or use nobody wrote down.</div>
    @endif
    @if ($tanks['days_left'] !== null && $tanks['days_left'] < 2)
        <div class="alert alert-danger fs-13"><strong>About {{ $tanks['days_left'] }} day(s) of water left</strong> in the tanks at the present rate of use. Pump, or order a tanker.</div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Used today', 'value' => $L($kpi['today']) . ' L', 'sub' => 'drawn today: ' . $L($kpi['drawn_today']) . ' L', 'icon' => 'ri-drop-line', 'tone' => 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Average a day (7 days)', 'value' => $tanks['per_day'] !== null ? $L($tanks['per_day']) . ' L' : '—', 'sub' => 'from water-use records', 'icon' => 'ri-bar-chart-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Water left in tanks', 'value' => $tanks['days_left'] !== null ? $tanks['days_left'] . ' days' : '—',
            'sub' => $tanks['read'] ? $L($tanks['stored']) . ' of ' . $L($tanks['capacity']) . ' L' : 'record tank levels to see this', 'icon' => 'ri-database-2-line', 'tone' => $tanks['days_left'] !== null && $tanks['days_left'] < 2 ? 'danger' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Water cost this month', 'value' => '₦' . number_format($kpi['cost_month']), 'sub' => $L($kpi['used_month']) . ' L used this month', 'icon' => 'ri-money-dollar-circle-line'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Last 14 days: drawn and used</h5><p class="fs-12 text-muted mb-0">Litres. A large gap between water drawn and water used points to leaks, overflow or use not recorded.</p></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Day</th><th class="text-end">Drawn</th><th class="text-end">Used</th><th class="text-end">Not accounted for</th><th>Main uses</th></tr></thead>
                        <tbody>
                            @foreach ($daily as $r)
                                <tr class="{{ $r['flag'] ? 'table-warning' : '' }}"><td class="text-nowrap">{{ $r['date']->format('D j M') }}</td><td class="text-end">{{ $r['drawn'] ? $L($r['drawn']) : '' }}</td><td class="text-end fw-medium">{{ $r['used'] ? $L($r['used']) : '' }}</td>
                                    <td class="text-end">{{ $r['gap'] !== null ? $L($r['gap']) . ' (' . round($r['gap'] / $r['drawn'] * 100) . '%)' : '' }}</td>
                                    <td class="fs-12 text-muted">{{ collect($r['purposes'])->sortDesc()->take(3)->map(fn ($l, $p) => (WaterUse::PURPOSES[$p] ?? $p) . ' ' . number_format($l))->implode(' · ') }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header"><h5 class="card-title mb-0">Birds' drinking</h5><p class="fs-12 text-muted mb-0">Average of the last 7 days</p></div>
                        <ul class="list-group list-group-flush fs-13">
                            @forelse ($flocks as $f)
                                <li class="list-group-item d-flex justify-content-between"><a href="{{ route('water.flock', $f['flock']) }}">{{ $f['flock']->display_name }}</a>
                                    <span>{{ round($f['avg_ml']) }} ml/bird/day{{ $f['ratio'] ? ' · water:feed ' . number_format($f['ratio'], 1) : '' }}@if ($f['alerts'])<i class="ri-error-warning-fill text-danger ms-1"></i>@endif</span></li>
                            @empty
                                <li class="list-group-item text-muted">No drinking water recorded for any flock in the last 10 days. Read the meter or tank on each house line daily and record it as "Birds drinking".</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header"><h5 class="card-title mb-0">Used this month by purpose</h5></div>
                        <ul class="list-group list-group-flush fs-13">
                            @forelse ($month as $p => $l)
                                <li class="list-group-item d-flex justify-content-between"><span>{{ WaterUse::PURPOSES[$p] ?? $p }}</span><span>{{ $L($l) }} L <span class="text-muted">({{ round($l / max($kpi['used_month'], 1) * 100) }}%)</span></span></li>
                            @empty
                                <li class="list-group-item text-muted">Nothing recorded this month.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            </div>

            @if ($seasons->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Crop water (last 120 days)</h5></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 fs-13">
                            <thead class="table-light"><tr><th>Season</th><th class="text-end">Litres</th><th class="text-end">Per plant</th><th class="text-end">Per m²</th><th class="text-end">Per kg marketable harvest</th></tr></thead>
                            @foreach ($seasons as $s)
                                <tr><td><a href="{{ route('crops.seasons.show', $s['season']) }}">{{ $s['season']->name }}</a></td><td class="text-end">{{ $L($s['litres']) }}</td><td class="text-end">{{ $s['per_plant'] ?? '—' }}</td><td class="text-end">{{ $s['per_m2'] ?? '—' }}</td><td class="text-end">{{ $s['per_kg'] ?? '—' }}</td></tr>
                            @endforeach
                        </table>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Water used – latest</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Date</th><th>Purpose</th><th>For</th><th class="text-end">Litres</th><th>How measured</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($uses as $w)
                                <tr><td class="text-nowrap">{{ $w->used_on->format('j M') }}</td><td>{{ $w->purposeLabel() }}</td>
                                    <td>{{ $w->flock?->display_name ?? $w->season?->name ?? $w->land?->name ?? '' }}{{ $w->area_m2 ? ' · ' . Area::summary($w->area_m2) : '' }}{{ $w->birds ? ' · ' . number_format($w->birds) . ' birds' : '' }}</td>
                                    <td class="text-end fw-medium">{{ $L($w->litres) }}</td>
                                    <td class="fs-12 text-muted">@if ($w->diaryEntry)<a href="{{ route('diary.index', ['date' => $w->used_on->toDateString()]) }}">diary</a>@else{{ WaterUse::METHODS[$w->method] ?? $w->method }}{{ $w->pump_minutes ? ' (' . $w->pump_minutes . ' min)' : '' }}@endif</td>
                                    <td>@if (! $w->diary_entry_id && $u->can('Record water'))<form method="POST" action="{{ route('water.uses.destroy', $w) }}" onsubmit="return confirm('Delete this record?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0"><i class="ri-delete-bin-line"></i></button></form>@endif</td></tr>
                            @empty
                                <tr><td colspan="6" class="text-muted text-center">No water use recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            @can('Record water')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Record water used</h5></div>
                    <form method="POST" action="{{ route('water.uses.store') }}" class="card-body row g-2" id="useForm">@csrf
                        <div class="col-6"><label class="form-label">Date</label><input type="date" name="used_on" value="{{ old('used_on', $today) }}" max="{{ $today }}" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label">Used for</label><select name="purpose" class="form-select form-select-sm" id="usePurpose">@foreach (WaterUse::PURPOSES as $k => $l)<option value="{{ $k }}" @selected(old('purpose') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label">Measured by</label><select name="method" class="form-select form-select-sm" id="useMethod">
                            @foreach (['meter' => 'Meter (litres)', 'tank' => 'Tank level (litres)', 'estimate' => 'Estimate (litres)', 'pump_minutes' => 'Pump minutes', 'containers' => 'Containers counted'] as $k => $l)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-6 m-litres"><label class="form-label">Litres</label><input type="number" step="any" min="0" name="litres" value="{{ old('litres') }}" class="form-control form-control-sm"></div>
                        <div class="col-6 m-pump d-none"><label class="form-label">Pump minutes</label><input type="number" step="any" min="0" name="pump_minutes" value="{{ old('pump_minutes') }}" class="form-control form-control-sm"></div>
                        <div class="col-3 m-cont d-none"><label class="form-label">Containers</label><input type="number" step="any" min="0" name="containers" value="{{ old('containers') }}" class="form-control form-control-sm"></div>
                        <div class="col-3 m-cont d-none"><label class="form-label">Litres each</label><input type="number" step="any" min="0" name="container_litres" value="{{ old('container_litres', 25) }}" class="form-control form-control-sm"></div>
                        <div class="col-12"><select name="water_source_id" class="form-select form-select-sm"><option value="">From source… (optional; needed for pump minutes)</option>@foreach ($sources as $s)<option value="{{ $s->id }}" @selected(old('water_source_id') == $s->id)>{{ $s->name }}{{ $s->pump_flow_lph ? ' · ' . number_format($s->pump_flow_lph) . ' L/h' : '' }}</option>@endforeach</select></div>
                        <div class="col-12 p-flock"><select name="flock_id" class="form-select form-select-sm"><option value="">Flock…</option>@foreach ($activeFlocks as $f)<option value="{{ $f->id }}" @selected(old('flock_id') == $f->id)>{{ $f->display_name }} ({{ number_format($f->current_bird_count) }} birds)</option>@endforeach</select></div>
                        <div class="col-12 p-crop"><select name="crop_season_id" class="form-select form-select-sm"><option value="">Crop season…</option>@foreach ($cropSeasons as $s)<option value="{{ $s->id }}" @selected(old('crop_season_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
                        <div class="col-12"><select name="land_unit_id" class="form-select form-select-sm"><option value="">Land / pond / house… (optional)</option>@foreach ($lands as $l)<option value="{{ $l->id }}" @selected(old('land_unit_id') == $l->id)>{{ $l->name }}{{ $l->area_m2 ? ' · ' . Area::summary($l->area_m2) : '' }}</option>@endforeach</select></div>
                        <div class="col-6 p-area"><input type="number" step="any" min="0" name="area_value" value="{{ old('area_value') }}" class="form-control form-control-sm" placeholder="Area watered"></div>
                        <div class="col-6 p-area"><select name="area_unit" class="form-select form-select-sm">@foreach (Area::UNITS as $k => $l)<option value="{{ $k }}" @selected(old('area_unit', 'm2') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-12 p-area fs-11 text-muted">For water on land the area is needed: type it, or choose the land or crop season and its size is used.</div>
                        <div class="col-12"><input name="notes" value="{{ old('notes') }}" class="form-control form-control-sm" placeholder="Notes"></div>
                        <div class="col-12"><button class="btn btn-sm btn-success">Save water used</button></div>
                    </form>
                </div>

                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Record water drawn</h5><p class="fs-12 text-muted mb-0">Meter readings, pump running time or a tanker delivery. A tanker with a cost is added to Expenses (utilities).</p></div>
                    @if ($sources->isEmpty())
                        <div class="card-body text-muted fs-13">Add a water source first.</div>
                    @else
                        <form method="POST" action="{{ route('water.draws.store') }}" class="card-body row g-2" id="drawForm">@csrf
                            <div class="col-6"><label class="form-label">Source</label><select name="water_source_id" class="form-select form-select-sm" id="drawSource">@foreach ($sources as $s)<option value="{{ $s->id }}" data-method="{{ $s->measured_by }}" data-unit="{{ $s->meter_unit }}">{{ $s->name }}</option>@endforeach</select></div>
                            <div class="col-6"><label class="form-label">Date</label><input type="date" name="drawn_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                            <div class="col-12"><select name="method" class="form-select form-select-sm" id="drawMethod">@foreach (WaterSource::MEASURES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                            <div class="col-6 d-meter"><input type="number" step="any" min="0" name="meter_reading" class="form-control form-control-sm" placeholder="Meter reading"></div>
                            <div class="col-6 d-meter"><label class="form-check fs-12 mt-1"><input type="checkbox" name="meter_reset" value="1" class="form-check-input"> new or replaced meter</label></div>
                            <div class="col-6 d-pump d-none"><input type="number" step="any" min="0" name="pump_minutes" class="form-control form-control-sm" placeholder="Pump minutes"></div>
                            <div class="col-6 d-litres d-none"><input type="number" step="any" min="0" name="litres" class="form-control form-control-sm" placeholder="Litres"></div>
                            <div class="col-6 d-litres d-none"><input type="number" step="any" min="0" name="cost" class="form-control form-control-sm" placeholder="Cost paid ₦ (optional)"></div>
                            <div class="col-6 d-litres d-none"><input name="supplier" class="form-control form-control-sm" placeholder="Tanker / supplier"></div>
                            <div class="col-6 d-litres d-none"><input name="reference" class="form-control form-control-sm" placeholder="Ticket / receipt no."></div>
                            <div class="col-12"><button class="btn btn-sm btn-primary">Save water drawn</button></div>
                        </form>
                    @endif
                </div>
            @endcan

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Tanks</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($tanks['tanks'] as $t)
                        @php $lv = $t->latestLevel; $pct = $lv ? min(100, round($lv->litres / $t->capacity_l * 100)) : null; @endphp
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between"><span class="fw-medium">{{ $t->name }}</span><span>{{ $lv ? $L($lv->litres) . ' / ' . $L($t->capacity_l) . ' L · ' . $lv->read_on->format('j M') : $L($t->capacity_l) . ' L · no level yet' }}</span></div>
                            @if ($lv)<div class="progress my-1" style="height:6px"><div class="progress-bar bg-{{ $pct < 25 ? 'danger' : ($pct < 50 ? 'warning' : 'info') }}" style="width:{{ $pct }}%"></div></div>@endif
                            @can('Record water')
                                <form method="POST" action="{{ route('water.level', $t) }}" class="row g-1 mt-1">@csrf
                                    <div class="col-4"><input type="date" name="read_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                                    <div class="col-3"><input type="number" step="any" min="0" name="litres" class="form-control form-control-sm" placeholder="Litres"></div>
                                    <div class="col-2"><input type="number" min="0" max="100" name="percent" class="form-control form-control-sm" placeholder="%"></div>
                                    <div class="col-3"><button class="btn btn-sm btn-soft-primary w-100">Save level</button></div>
                                </form>
                            @endcan
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No tanks yet.</li>
                    @endforelse
                </ul>
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Water drawn – latest</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($draws as $dr)
                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <span>{{ $dr->drawn_on->format('j M') }} · {{ $dr->source->name }}
                                <span class="text-muted fs-12">{{ $dr->method === 'meter' ? 'meter ' . rtrim(rtrim(number_format($dr->meter_reading, 3), '0'), '.') . ($dr->meter_baseline ? ' (start)' : '') : ($dr->method === 'pump_minutes' ? $dr->pump_minutes . ' min' : ($dr->supplier ?: WaterSource::MEASURES[$dr->method])) }}</span></span>
                            <span class="text-nowrap">{{ $L($dr->litres) }} L{{ $dr->cost ? ' · ₦' . number_format($dr->cost) : '' }}
                                @can('Record water')<form method="POST" action="{{ route('water.draws.destroy', $dr) }}" class="d-inline" onsubmit="return confirm('Delete this record?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0 ms-1"><i class="ri-delete-bin-line"></i></button></form>@endcan</span>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">Nothing yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
<script>
(function () {
    const areaP = @json(WaterUse::AREA_PURPOSES);
    const purpose = document.getElementById('usePurpose'), method = document.getElementById('useMethod');
    const show = (sel, on) => document.querySelectorAll(sel).forEach(e => e.classList.toggle('d-none', !on));
    function syncUse() {
        if (!purpose) return;
        const p = purpose.value, m = method.value;
        show('#useForm .m-litres', !['pump_minutes', 'containers'].includes(m));
        show('#useForm .m-pump', m === 'pump_minutes');
        show('#useForm .m-cont', m === 'containers');
        show('#useForm .p-flock', p === 'poultry_drinking' || p === 'egg_washing' || p === 'cleaning');
        show('#useForm .p-crop', areaP.includes(p));
        show('#useForm .p-area', areaP.includes(p) || p === 'construction');
    }
    purpose?.addEventListener('change', syncUse); method?.addEventListener('change', syncUse); syncUse();

    const src = document.getElementById('drawSource'), dm = document.getElementById('drawMethod');
    function syncDraw() {
        if (!dm) return;
        const m = dm.value;
        show('#drawForm .d-meter', m === 'meter');
        show('#drawForm .d-pump', m === 'pump_minutes');
        show('#drawForm .d-litres', m === 'delivery' || m === 'estimate');
    }
    src?.addEventListener('change', () => { dm.value = src.selectedOptions[0].dataset.method; syncDraw(); });
    dm?.addEventListener('change', syncDraw);
    if (src) dm.value = src.selectedOptions[0].dataset.method;
    syncDraw();
})();
</script>
@endpush
