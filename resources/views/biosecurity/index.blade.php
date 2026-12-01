@extends('layouts.page')
@php
    use App\Models\BiosecurityVisit as BV;
    use App\Support\Area;
    $u = auth()->user();
    $actions = '<a href="' . route('biosecurity.visitors') . '" class="btn btn-sm btn-light"><i class="ri-user-follow-line"></i> Visitor log</a> '
        . '<a href="' . route('biosecurity.records') . '" class="btn btn-sm btn-light"><i class="ri-list-check-2"></i> All records</a> '
        . ($u->can('Manage biosecurity') ? '<a href="' . route('biosecurity.stations') . '" class="btn btn-sm btn-light"><i class="ri-settings-3-line"></i> Stations</a>' : '');
    $alertTone = ['danger' => 'danger', 'warning' => 'warning', 'info' => 'info'];
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-shield-check-line', 'title' => 'Biosecurity',
        'subtitle' => 'Keeping disease out: visitors, footbaths and vehicle dips, cleaning and disinfection, rats and wild birds, dead-bird disposal, fences, and anything that went wrong.',
        'crumbs' => ['Biosecurity' => null], 'actions' => $actions])

    @foreach ($status['attention'] as [$t, $msg])<div class="alert alert-{{ $alertTone[$t] }} fs-13 py-2 mb-2">{{ $msg }}</div>@endforeach

    <div class="row g-3 my-1">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Stations refreshed on time', 'value' => $status['on_time'] !== null ? $status['on_time'] . '%' : '—', 'sub' => $status['stations']->count() . ' footbaths and stations', 'icon' => 'ri-footprint-line', 'tone' => ($status['on_time'] ?? 100) < 100 ? 'warning' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Open problems', 'value' => $status['open']->count(), 'sub' => 'breaches and findings not yet dealt with', 'icon' => 'ri-alarm-warning-line', 'tone' => $status['open']->isNotEmpty() ? 'danger' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Visitors (30 days)', 'value' => $status['visits_30'], 'sub' => $status['bird_area_visits'] . ' into bird areas · ' . $status['flagged_visits'] . ' flagged', 'icon' => 'ri-user-follow-line', 'tone' => $status['flagged_visits'] ? 'warning' : 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Dead birds disposed (30 days)', 'value' => number_format($status['disposed_30']), 'sub' => $status['sightings_30'] . ' pest sightings / problems', 'icon' => 'ri-delete-bin-6-line'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Footbaths and stations</h5><p class="fs-12 text-muted mb-0">Disinfectant in a footbath stops working once it is dirty or old; refresh it on schedule and after rain.</p></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($status['stations'] as $s)
                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <span><span class="badge bg-{{ $s['overdue'] ? 'danger' : 'success' }}-subtle text-{{ $s['overdue'] ? 'danger' : 'success' }} me-1">{{ $s['overdue'] ? 'due' : 'ok' }}</span>{{ $s['station']->name }}
                                <span class="text-muted fs-12">{{ $s['last'] ? 'refreshed ' . $s['last']->format('j M') . ($s['since'] > 1 ? ' (' . $s['since'] . ' days ago)' : ($s['since'] === 1 ? ' (yesterday)' : ' (today)')) : 'never logged' }} · every {{ $s['station']->change_every_days }} days{{ $s['station']->product ? ' · ' . $s['station']->product : '' }}</span></span>
                            @can('Record biosecurity')<form method="POST" action="{{ route('biosecurity.stations.quick', $s['station']) }}">@csrf<button class="btn btn-sm btn-soft-success text-nowrap">Refreshed today</button></form>@endcan
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No stations yet. @can('Manage biosecurity')<a href="{{ route('biosecurity.stations') }}">Add footbaths, hand-wash points, the vehicle dip and bait stations.</a>@endcan</li>
                    @endforelse
                </ul>
            </div>

            @if ($status['open']->isNotEmpty())
                <div class="card border-danger">
                    <div class="card-header"><h5 class="card-title mb-0 text-danger">Open problems</h5></div>
                    <ul class="list-group list-group-flush fs-13">
                        @foreach ($status['open'] as $r)
                            <li class="list-group-item"><div><strong>{{ $r->kindLabel() }}</strong> · {{ $r->done_on->format('j M') }}{{ $r->land ? ' · ' . $r->land->name : '' }}</div>
                                <div>{{ $r->details }}</div>@if ($r->action_taken)<div class="text-muted">Action: {{ $r->action_taken }}</div>@endif
                                @can('Record biosecurity')<form method="POST" action="{{ route('biosecurity.resolve', $r) }}" class="d-flex gap-1 mt-1">@csrf<input name="resolved_note" class="form-control form-control-sm" placeholder="How it was dealt with" required><button class="btn btn-sm btn-soft-primary text-nowrap">Dealt with</button></form>@endcan</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Houses: cleaning and disinfection</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>House / pen</th><th>Size</th><th>Last cleaned</th><th>Last full clean-out</th></tr></thead>
                        @forelse ($status['houses'] as $h)
                            <tr><td>{{ $h['land']->name }}</td><td>{{ $h['land']->area_m2 ? Area::summary($h['land']->area_m2) : '—' }}</td>
                                <td>{{ $h['last'] ? $h['last']->done_on->format('j M') . ' (' . $h['days'] . ' days)' : 'not logged' }}</td>
                                <td>{{ $h['terminal'] ? $h['terminal']->done_on->format('j M Y') : '—' }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Add poultry houses to the land register to track their cleaning.</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between"><h5 class="card-title mb-0">Recent records</h5><a href="{{ route('biosecurity.records') }}" class="fs-13">All</a></div>
                @include('biosecurity._records-table', ['records' => $recent])
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Visitors today</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($onSite as $v)
                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <span>{{ $v->time_in ? substr($v->time_in, 0, 5) : '' }} <strong>{{ $v->name }}</strong>{{ $v->organisation ? ' · ' . $v->organisation : '' }} <span class="text-muted">({{ strtolower(BV::PURPOSES[$v->purpose] ?? $v->purpose) }})</span>
                                @foreach ($v->flags ?? [] as $f)<span class="badge bg-warning-subtle text-warning ms-1">{{ BV::FLAGS[$f] }}</span>@endforeach</span>
                            @if ($v->time_out)<span class="text-muted text-nowrap">out {{ substr($v->time_out, 0, 5) }}</span>@else @can('Record biosecurity')<form method="POST" action="{{ route('biosecurity.visits.out', $v) }}">@csrf<button class="btn btn-sm btn-light text-nowrap">Signed out</button></form>@endcan @endif
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No visitors signed in today.</li>
                    @endforelse
                </ul>
                @can('Record biosecurity')<div class="card-footer p-0">@include('biosecurity._visit-form')</div>@endcan
            </div>
            @can('Record biosecurity')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Record biosecurity work</h5></div>
                    @include('biosecurity._record-form')
                </div>
            @endcan
        </div>
    </div>
@endsection
