@extends('layouts.page')
@php
    use App\Models\WaterSource;
    $can = auth()->user()->can('Manage water sources');
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-settings-3-line', 'title' => 'Water sources and tanks',
        'subtitle' => 'Where water comes from and how it is measured. For pump time, set the pump flow: time how long the pump takes to fill a tank of known size (1,000 litres in 10 minutes = 6,000 litres an hour).',
        'crumbs' => ['Water' => route('water.index'), 'Sources and tanks' => null]])
    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Sources</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Source</th><th>Measured by</th><th class="text-end">Pump flow</th><th class="text-end">₦ / 1,000 L</th>@if ($can)<th></th>@endif</tr></thead>
                        <tbody>
                            @forelse ($sources as $s)
                                <tr class="{{ $s->active ? '' : 'text-muted' }}"><td>{{ $s->name }}<div class="fs-11 text-muted">{{ WaterSource::KINDS[$s->kind] ?? $s->kind }}{{ $s->land ? ' · ' . $s->land->name : '' }}{{ $s->active ? '' : ' · not in use' }}</div></td>
                                    <td>{{ WaterSource::MEASURES[$s->measured_by] }}{{ $s->measured_by === 'meter' ? ' (' . ($s->meter_unit === 'm3' ? 'm³' : 'litres') . ')' : '' }}</td>
                                    <td class="text-end">{{ $s->pump_flow_lph ? number_format($s->pump_flow_lph) . ' L/h' : '—' }}</td><td class="text-end">{{ $s->cost_per_1000l ? number_format($s->cost_per_1000l) : '—' }}</td>
                                    @if ($can)<td><a href="#s{{ $s->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a></td>@endif</tr>
                                @if ($can)<tr class="collapse" id="s{{ $s->id }}"><td colspan="5"><form method="POST" action="{{ route('water.sources.update', $s) }}" class="row g-1">@csrf @method('PUT') @include('water._source-fields', ['s' => $s])
                                    <div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check form-check-inline fs-12"><input type="checkbox" name="active" value="1" class="form-check-input" @checked($s->active)> in use</label><button class="btn btn-sm btn-primary">Save</button></div></form></td></tr>@endif
                            @empty
                                <tr><td colspan="5" class="text-muted text-center">No sources yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($can)<form method="POST" action="{{ route('water.sources.store') }}" class="card-footer row g-1">@csrf @include('water._source-fields', ['s' => null])<div class="col-12"><button class="btn btn-sm btn-success">Add source</button></div></form>@endif
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Tanks</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($tanks as $t)
                        <li class="list-group-item"><div class="d-flex justify-content-between"><span>{{ $t->name }}<span class="text-muted fs-12">{{ $t->source ? ' · fed by ' . $t->source->name : '' }}{{ $t->land ? ' · ' . $t->land->name : '' }}{{ $t->active ? '' : ' · not in use' }}</span></span>
                            <span>{{ number_format($t->capacity_l) }} L @if ($can)<a href="#t{{ $t->id }}" data-bs-toggle="collapse" class="ms-1"><i class="ri-edit-line"></i></a>@endif</span></div>
                            @if ($can)<form method="POST" action="{{ route('water.tanks.update', $t) }}" class="row g-1 mt-1 collapse" id="t{{ $t->id }}">@csrf @method('PUT') @include('water._tank-fields', ['t' => $t])
                                <div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check form-check-inline fs-12"><input type="checkbox" name="active" value="1" class="form-check-input" @checked($t->active)> in use</label><button class="btn btn-sm btn-primary">Save</button></div></form>@endif</li>
                    @empty
                        <li class="list-group-item text-muted">No tanks yet.</li>
                    @endforelse
                </ul>
                @if ($can)<form method="POST" action="{{ route('water.tanks.store') }}" class="card-footer row g-1">@csrf @include('water._tank-fields', ['t' => null])<div class="col-12"><button class="btn btn-sm btn-success">Add tank</button></div></form>@endif
            </div>
        </div>
    </div>
@endsection
