@extends('layouts.page')
@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $actions = '';
    if (auth()->user()->can('Record sprays') && $openSeasons->isNotEmpty()) {
        $actions = '<div class="dropdown d-inline"><button class="btn btn-sm btn-success dropdown-toggle" data-bs-toggle="dropdown"><i class="ri-add-line"></i> Record a spray</button><ul class="dropdown-menu">'
            . $openSeasons->map(fn ($s) => '<li><a class="dropdown-item" href="' . route('sprays.create', $s) . '">' . e($s->name) . '</a></li>')->implode('') . '</ul></div>';
    }
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-drop-line', 'title' => 'Spray register',
        'subtitle' => 'Every pesticide, fungicide and herbicide application: product, dose against the label, plots and area, who sprayed, protective gear and weather, and when harvest and re-entry are allowed again.',
        'crumbs' => ['Crops' => route('crops.index'), 'Spray register' => null], 'actions' => $actions])

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Sprays this month', 'value' => $kpi['month'], 'sub' => $kpi['flagged'] ? $kpi['flagged'] . ' flagged in the last 30 days' : 'none flagged in 30 days', 'icon' => 'ri-drop-line', 'tone' => $kpi['flagged'] ? 'warning' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Plots waiting to harvest', 'value' => $kpi['plots_waiting'], 'sub' => $kpi['next_clear'] ? 'first clears ' . \Carbon\Carbon::parse($kpi['next_clear'])->format('D j M') : 'none in a waiting period', 'icon' => 'ri-timer-line', 'tone' => 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Produce on hold', 'value' => $kpi['held']->count() . ' lots', 'sub' => $kpi['held']->isNotEmpty() ? $q($kpi['held']->sum('on_hand')) . ' kg cannot be sold' : 'nothing held', 'icon' => 'ri-lock-line', 'tone' => $kpi['held']->isNotEmpty() ? 'danger' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Products', 'value' => $items->count(), 'sub' => 'crop-protection products in the store', 'icon' => 'ri-flask-line'])</div>
    </div>

    @if ($kpi['held']->isNotEmpty())
        <div class="alert alert-danger fs-13"><strong>On hold:</strong> @foreach ($kpi['held'] as $l)<a href="{{ route('produce.show', $l) }}" class="alert-link">{{ $l->lot_code }}</a> ({{ $q($l->on_hand) }} kg){{ $loop->last ? '' : ', ' }}@endforeach. These cannot be sold or sent out until released (e.g. after a residue test) or destroyed.</div>
    @endif

    <div class="card">
        <div class="card-header"><form method="GET" class="d-flex flex-wrap gap-1">
            <select name="season" class="form-select form-select-sm w-auto" onchange="this.form.submit()"><option value="">All seasons</option>@foreach ($seasons as $s)<option value="{{ $s->id }}" @selected(request('season') == $s->id)>{{ $s->name }}</option>@endforeach</select>
            <select name="item" class="form-select form-select-sm w-auto" onchange="this.form.submit()"><option value="">All products</option>@foreach ($items as $i)<option value="{{ $i->id }}" @selected(request('item') == $i->id)>{{ $i->name }}</option>@endforeach</select>
            <select name="show" class="form-select form-select-sm w-auto" onchange="this.form.submit()"><option value="">All sprays</option><option value="active" @selected(request('show') === 'active')>Waiting period still running</option></select>
        </form></div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Spray</th><th>Date</th><th>Season · plots</th><th>Product · against</th><th class="text-end">Rate / ha</th><th>Harvest from</th><th>By</th></tr></thead>
                <tbody>
                    @forelse ($sprays as $s)
                        <tr>
                            <td class="text-nowrap"><a href="{{ route('sprays.show', $s) }}" class="fw-medium">{{ $s->number }}</a>@if ($s->flags)<i class="ri-error-warning-line text-warning ms-1" title="{{ collect($s->flags)->map(fn ($f) => \App\Models\SprayApplication::FLAGS[$f] ?? $f)->implode('; ') }}"></i>@endif</td>
                            <td class="text-nowrap">{{ $s->applied_on->format('j M Y') }}</td>
                            <td class="fs-13">{{ $s->season->name }}<div class="fs-11 text-muted">{{ $s->plots->pluck('label')->implode(', ') }} · {{ number_format($s->area_m2) }} m²</div></td>
                            <td class="fs-13">{{ $s->item->name }}<div class="fs-11 text-muted">{{ $s->target }}</div></td>
                            <td class="text-end text-nowrap fs-13">{{ $q($s->rate_per_ha) }} {{ $s->item->unit }}@if ($s->label_rate_per_ha)<div class="fs-11 text-muted">label {{ $q($s->label_rate_per_ha) }}</div>@endif</td>
                            <td class="text-nowrap">@if ($s->phiActive($today))<span class="badge bg-warning-subtle text-warning">{{ $s->harvest_allowed_from->format('D j M') }}</span>@else<span class="text-muted fs-13">{{ $s->harvest_allowed_from->format('j M') }}</span>@endif</td>
                            <td class="fs-13">{{ $s->operator_name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No sprays recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($sprays->hasPages())<div class="card-footer">{{ $sprays->links() }}</div>@endif
    </div>
@endsection
