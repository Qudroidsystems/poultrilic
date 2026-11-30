@extends('layouts.page')
@php
    use App\Models\HealthEvent;
    $u = auth()->user();
    $actions = ($u->can('Record health') ? '<a href="' . route('health.create') . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> Record health work</a> ' : '')
        . '<a href="' . route('health.programmes') . '" class="btn btn-sm btn-light"><i class="ri-calendar-check-line"></i> Vaccination programmes</a>';
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-heart-pulse-line', 'title' => 'Poultry health',
        'subtitle' => 'Vaccinations by age, treatments, deworming, vet visits and disease cases. Drugs with a withdrawal period stop each flock\'s eggs (and birds for meat) from being sold until it ends.',
        'crumbs' => ['Poultry' => route('poultry.overview'), 'Health' => null], 'actions' => $actions])

    @foreach ($withheld as $e)
        <div class="alert alert-danger fs-13 mb-2"><i class="ri-capsule-line"></i> <strong>{{ $e->flock->display_name }}: eggs not for sale until {{ $e->eggs_ok_from->format('D j M') }}</strong>
            ({{ $e->productLabel() }}, <a href="{{ route('health.show', $e) }}" class="alert-link">{{ $e->number }}</a>). Collect and count them, then throw them away; record them as bad eggs.</div>
    @endforeach
    @foreach ($meat as $e)
        <div class="alert alert-warning fs-13 mb-2"><i class="ri-scissors-cut-line"></i> {{ $e->flock->display_name }}: no birds sold or slaughtered for meat until {{ $e->meat_ok_from->format('D j M') }} ({{ $e->productLabel() }}).</div>
    @endforeach

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Vaccinations due or late', 'value' => $due->count(), 'sub' => ($late = $due->where('status', 'overdue')->count()) ? '<span class="text-danger">' . $late . ' late</span>' : 'none late', 'icon' => 'ri-syringe-line', 'tone' => $late ? 'danger' : 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Flocks under withdrawal', 'value' => $withheld->count(), 'sub' => $withheld->isNotEmpty() ? 'eggs being thrown away' : 'all eggs saleable', 'icon' => 'ri-capsule-line', 'tone' => $withheld->isNotEmpty() ? 'danger' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Disease cases (30 days)', 'value' => $kpi['disease'], 'sub' => $kpi['month'] . ' health records this month', 'icon' => 'ri-virus-line', 'tone' => $kpi['disease'] ? 'warning' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Drug & vaccine cost this month', 'value' => '₦' . number_format($kpi['cost']), 'sub' => 'issued from the store', 'icon' => 'ri-money-dollar-circle-line'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-5">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Vaccinations due this week</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($due as $d)
                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <span><span class="badge bg-{{ $d['status'] === 'overdue' ? 'danger' : 'warning' }}-subtle text-{{ $d['status'] === 'overdue' ? 'danger' : 'warning' }} me-1">{{ $d['status'] === 'overdue' ? 'late' : $d['due']->format('D j M') }}</span>
                                <a href="{{ route('health.flock', $d['flock']) }}">{{ $d['flock']->display_name }}</a> · {{ $d['item']->vaccine }} <span class="text-muted">({{ \App\Models\VaccinationProgrammeItem::ROUTES[$d['item']->route] ?? $d['item']->route }})</span></span>
                            @can('Record health')<a href="{{ route('health.create', ['flock' => $d['flock']->id, 'item' => $d['item']->id, 'due' => $d['due']->toDateString()]) }}" class="btn btn-sm btn-soft-primary text-nowrap">Record</a>@endcan
                        </li>
                    @empty
                        <li class="list-group-item text-muted">Nothing due.{{ $kpi['no_programme'] ? ' ' . $kpi['no_programme'] . ' active flock(s) have no vaccination programme set.' : '' }}</li>
                    @endforelse
                </ul>
            </div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Active flocks</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @foreach ($flocks as $f)
                        <li class="list-group-item d-flex justify-content-between"><a href="{{ route('health.flock', $f) }}">{{ $f->display_name }}</a>
                            <span class="text-muted">{{ $f->age_weeks_now !== null ? 'week ' . $f->age_weeks_now : 'age unknown' }} · {{ $f->vaccinationProgramme?->name ?? 'no programme' }}</span></li>
                    @endforeach
                </ul>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><form method="GET" class="d-flex flex-wrap gap-1 align-items-center"><h5 class="card-title mb-0 me-auto">Health records</h5>
                    <select name="flock" class="form-select form-select-sm w-auto" onchange="this.form.submit()"><option value="">All flocks</option>@foreach ($allFlocks as $f)<option value="{{ $f->id }}" @selected(request('flock') == $f->id)>{{ $f->name }}</option>@endforeach</select>
                    <select name="kind" class="form-select form-select-sm w-auto" onchange="this.form.submit()"><option value="">All kinds</option>@foreach (HealthEvent::KINDS as $k => [$l])<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $l }}</option>@endforeach</select></form></div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Date</th><th>Flock</th><th>What</th><th>Product</th><th>Eggs OK from</th></tr></thead>
                        <tbody>
                            @forelse ($events as $e)
                                <tr><td class="text-nowrap"><a href="{{ route('health.show', $e) }}">{{ $e->event_date->format('j M Y') }}</a></td><td>{{ $e->flock->display_name }}</td>
                                    <td><i class="{{ $e->icon() }} text-{{ $e->badge() }}"></i> {{ $e->kindLabel() }}@if ($e->reason)<div class="fs-11 text-muted">{{ $e->reason }}</div>@endif</td>
                                    <td>{{ $e->productLabel() }}</td>
                                    <td class="text-nowrap">@if ($e->eggs_ok_from)<span class="{{ $e->eggsWithheld($today) ? 'text-danger fw-medium' : 'text-muted' }}">{{ $e->eggs_ok_from->format('j M') }}</span>@else — @endif</td></tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">No health records yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($events->hasPages())<div class="card-footer">{{ $events->links() }}</div>@endif
            </div>
        </div>
    </div>
@endsection
