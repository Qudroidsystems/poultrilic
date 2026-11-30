@extends('layouts.page')
@php use App\Models\VaccinationProgrammeItem; $can = auth()->user()->can('Manage health programmes'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-calendar-check-line', 'title' => 'Vaccination programmes',
        'subtitle' => 'Vaccines by age (days from hatch). Each flock gets its calendar from the programme set on it. Boosters can repeat, e.g. Newcastle every 8 weeks in lay.',
        'crumbs' => ['Poultry health' => route('health.index'), 'Programmes' => null]])
    <div class="alert alert-info fs-13">The starter programmes are common Nigerian schedules, not a prescription. Vaccines, strains, routes and ages depend on the hatchery, local outbreaks and your vet: check every line with your vet before you use one.</div>
    <div class="row g-3">
        <div class="col-xl-8">
            @forelse ($programmes as $p)
                <div class="card">
                    <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">{{ $p->name }}@unless ($p->active)<span class="badge bg-light text-muted ms-1">inactive</span>@endunless</h5><span class="fs-12 text-muted">{{ $p->flocks_count }} flock(s)</span></div>
                    @if ($p->notes)<div class="card-body py-2 fs-13 text-muted">{{ $p->notes }}</div>@endif
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 fs-13">
                            <thead class="table-light"><tr><th style="width:90px">Age</th><th>Vaccine</th><th>Route</th><th>Repeat</th><th>Store item</th>@if ($can)<th></th>@endif</tr></thead>
                            <tbody>
                                @foreach ($p->items as $it)
                                    <tr><td>{{ $it->ageLabel() }}<div class="fs-11 text-muted">day {{ $it->age_days }}</div></td><td>{{ $it->vaccine }}@if ($it->notes)<div class="fs-11 text-muted">{{ $it->notes }}</div>@endif</td>
                                        <td>{{ VaccinationProgrammeItem::ROUTES[$it->route] ?? $it->route }}</td><td>{{ $it->repeat_every_days ? 'every ' . $it->repeat_every_days . ' days' : '—' }}</td><td>{{ $it->item?->name ?? '—' }}</td>
                                        @if ($can)<td class="text-end text-nowrap"><a href="#e{{ $it->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a>
                                            <form method="POST" action="{{ route('health.programme-items.destroy', $it) }}" class="d-inline" onsubmit="return confirm('Remove this vaccination from the programme?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm p-0 text-danger"><i class="ri-delete-bin-line"></i></button></form></td>@endif</tr>
                                    @if ($can)
                                        <tr class="collapse" id="e{{ $it->id }}"><td colspan="6"><form method="POST" action="{{ route('health.programme-items.update', $it) }}" class="row g-1">@csrf @method('PUT') @include('health._item-fields', ['it' => $it])<div class="col-12"><button class="btn btn-sm btn-primary">Save</button></div></form></td></tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($can)
                        <form method="POST" action="{{ route('health.programme-items.store', $p) }}" class="card-footer row g-1">@csrf @include('health._item-fields', ['it' => null])<div class="col-12"><button class="btn btn-sm btn-success">Add vaccination</button></div></form>
                    @endif
                </div>
            @empty
                <div class="card card-body text-muted">No programmes yet. Start from a starter programme on the right.</div>
            @endforelse
        </div>
        <div class="col-xl-4">
            @if ($can)
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Start from a starter programme</h5></div>
                    <div class="card-body d-grid gap-2">@foreach ($templates as $k => $t)<form method="POST" action="{{ route('health.programmes.store') }}">@csrf<input type="hidden" name="template" value="{{ $k }}"><button class="btn btn-light w-100 text-start">{{ $t['name'] }}<div class="fs-11 text-muted">{{ count($t['items']) }} vaccinations</div></button></form>@endforeach</div></div>
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Or an empty one</h5></div>
                    <form method="POST" action="{{ route('health.programmes.store') }}" class="card-body row g-2">@csrf
                        <div class="col-12"><input name="name" class="form-control form-control-sm" placeholder="Name" required></div>
                        <div class="col-12"><select name="flock_type" class="form-select form-select-sm"><option value="">Any flock</option><option value="layer">Layers</option><option value="broiler">Broilers</option></select></div>
                        <div class="col-12"><button class="btn btn-sm btn-success">Add programme</button></div></form></div>
            @endif
        </div>
    </div>
@endsection
