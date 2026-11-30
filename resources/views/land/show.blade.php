@extends('layouts.page')
@php use App\Support\Area; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-map-2-line', 'title' => $unit->name,
        'subtitle' => $unit->kindLabel() . ' · ' . $unit->sizeLabel() . ($unit->location ? ' · ' . $unit->location : ''),
        'crumbs' => ['Land register' => route('land.index'), $unit->name => null],
        'pills' => [Area::summary($unit->area_m2), \App\Models\LandUnit::TENURES[$unit->tenure] ?? $unit->tenure]])

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Land use over time</h5></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th>Season</th><th>Crop (family)</th><th>Planted</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse ($unit->seasons as $s)
                                <tr><td><a href="{{ route('crops.seasons.show', $s) }}">{{ $s->name }}</a></td>
                                    <td>{{ $s->crop->name }}@if ($s->crop->family)<div class="text-muted fs-12">{{ $s->crop->family }}</div>@endif</td>
                                    <td>{{ ($s->transplant_date ?? $s->sowing_date)?->format('j M Y') ?? '—' }}</td>
                                    <td>{{ $s->closed ? 'Closed' : 'Running' }}</td></tr>
                            @empty
                                <tr><td colspan="4" class="text-muted text-center py-3">No crop seasons on this land yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($unit->seasons->count() > 1)
                    @php($families = $unit->seasons->pluck('crop.family')->filter())
                    @if ($families->count() !== $families->unique()->count())
                        <div class="card-footer text-warning fs-13"><i class="ri-alert-line"></i> The same crop family has been grown here more than once. Consider rotating to a different family next season.</div>
                    @endif
                @endif
            </div>
            @if ($unit->children->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Inside {{ $unit->name }}</h5></div>
                    <div class="list-group list-group-flush">
                        @foreach ($unit->children as $c)
                            <a href="{{ route('land.show', $c) }}" class="list-group-item list-group-item-action d-flex justify-content-between"><span>{{ $c->name }} <span class="text-muted fs-12">{{ $c->kindLabel() }}</span></span><span>{{ $c->sizeLabel() }}</span></a>
                        @endforeach
                        <div class="list-group-item text-muted fs-12">Together: {{ Area::summary($unit->children->sum('area_m2')) }}</div>
                    </div>
                </div>
            @endif
        </div>
        <div class="col-xl-5">
            @can('Manage land')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Details</h5></div>
                    <form method="POST" action="{{ route('land.update', $unit) }}">@csrf @method('PUT')
                        <div class="card-body">@include('land._form', ['u' => $unit])<button class="btn btn-success btn-sm mt-3">Save</button></div>
                    </form>
                    <div class="card-footer text-end">
                        <form method="POST" action="{{ route('land.destroy', $unit) }}" onsubmit="return confirm('Remove {{ $unit->name }} from the land register?')">@csrf @method('DELETE')<button class="btn btn-sm btn-soft-danger">Remove</button></form>
                    </div>
                </div>
            @endcan
        </div>
    </div>
@endsection
