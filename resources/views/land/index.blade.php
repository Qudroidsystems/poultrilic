@extends('layouts.page')
@php use App\Support\Area; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-map-2-line', 'title' => 'Land register',
        'subtitle' => 'Every field, plot, greenhouse, house, pen, pond and store with its size. Every operation records its area against this register.',
        'crumbs' => ['Overview' => route('poultry.overview'), 'Land register' => null]])

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Farm land', 'value' => number_format(Area::fromM2($totalM2, 'acre'), 2) . ' acres', 'sub' => Area::summary($totalM2), 'icon' => 'ri-map-2-line', 'tone' => 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'In use by crops', 'value' => number_format(Area::fromM2($inUseM2, 'acre'), 2) . ' acres', 'sub' => Area::summary($inUseM2), 'icon' => 'ri-plant-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Not under a crop now', 'value' => number_format(Area::fromM2(max(0, $totalM2 - $inUseM2), 'acre'), 2) . ' acres', 'sub' => 'top-level land with no running season', 'icon' => 'ri-landscape-line', 'tone' => 'warning'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Units recorded', 'value' => number_format($byKind->sum('count')), 'sub' => $byKind->map(fn ($v, $k) => $v['count'] . ' ' . strtolower(\App\Models\LandUnit::KINDS[$k] ?? $k))->implode(', '), 'icon' => 'ri-layout-grid-line', 'tone' => 'info'])</div>
    </div>

    @can('Manage land')
        <div class="card">
            <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Add land or a farm unit</h5>
                <button class="btn btn-sm btn-primary" data-bs-toggle="collapse" data-bs-target="#newLand"><i class="ri-add-line align-bottom"></i> Add</button></div>
            <form method="POST" action="{{ route('land.store') }}" class="collapse {{ $units->isEmpty() || $errors->any() ? 'show' : '' }}" id="newLand">
                @csrf
                <div class="card-body">@include('land._form', ['u' => null])<button class="btn btn-success btn-sm mt-3">Save</button></div>
            </form>
        </div>
    @endcan

    <div class="card">
        <div class="card-header d-flex align-items-center gap-2 flex-wrap"><h5 class="card-title mb-0 flex-grow-1">Register</h5>
            <form method="GET" class="d-flex gap-2"><select name="kind" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All kinds</option>
                @foreach (\App\Models\LandUnit::KINDS as $k => $label)<option value="{{ $k }}" @selected($kind === $k)>{{ $label }}</option>@endforeach</select></form></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Name</th><th>Kind</th><th>Size</th><th class="text-end">m²</th><th>Tenure</th><th>Current use</th></tr></thead>
                <tbody>
                    @forelse ($units as $u)
                        @php($active = $u->activeSeason())
                        <tr>
                            <td><a href="{{ route('land.show', $u) }}" class="fw-medium">{{ $u->name }}</a>
                                @if ($u->parent)<div class="text-muted fs-12">in {{ $u->parent->name }}</div>@endif
                                @if ($u->status === 'retired')<span class="badge bg-light text-muted">Retired</span>@endif</td>
                            <td>{{ $u->kindLabel() }}</td>
                            <td>{{ $u->sizeLabel() }}</td>
                            <td class="text-end">{{ number_format($u->area_m2) }}</td>
                            <td>{{ \App\Models\LandUnit::TENURES[$u->tenure] ?? $u->tenure }}@if ($u->lease_ends)<div class="text-muted fs-12">to {{ $u->lease_ends->format('M Y') }}</div>@endif</td>
                            <td>@if ($active)<a href="{{ route('crops.seasons.show', $active) }}">{{ $active->name }}</a>@elseif ($u->status === 'retired') — @else <span class="text-muted">Available</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">No land recorded yet. Start with the farm's fields, then add houses, ponds and stores.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
