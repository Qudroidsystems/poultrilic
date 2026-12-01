@extends('layouts.page')
@php
    use App\Models\Equipment as EQ;
    use App\Models\EquipmentLog as EL;
    $s = $summary;
    $statusTone = ['in_use' => 'success', 'idle' => 'secondary', 'broken' => 'danger', 'under_repair' => 'warning', 'sold' => 'secondary', 'written_off' => 'secondary', 'stolen' => 'danger'];
    $actions = auth()->user()->can('Manage equipment') ? '<a href="' . route('equipment.create') . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> Add equipment</a>' : '';
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-tools-line', 'title' => 'Equipment and maintenance',
        'subtitle' => 'Generators, pumps, vehicles, sprayers, cold rooms and tools: what they cost, what they are worth now, when each service is due, breakdowns, repairs and fuel.',
        'crumbs' => ['Equipment' => null], 'actions' => $actions])

    @foreach ($s['broken'] as $e)<div class="alert alert-danger fs-13 py-2 mb-2"><a href="{{ route('equipment.show', $e) }}" class="alert-link">{{ $e->label() }}</a> is {{ strtolower(EQ::STATUSES[$e->status]) }}.</div>@endforeach
    @foreach ($s['warranty'] as $e)<div class="alert alert-info fs-13 py-2 mb-2">Warranty on <a href="{{ route('equipment.show', $e) }}" class="alert-link">{{ $e->label() }}</a> ends {{ $e->warranty_until->format('j M Y') }}: get any faults seen to before then.</div>@endforeach

    <div class="row g-3 my-1">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Equipment on the farm', 'value' => $s['count'], 'sub' => $s['broken']->count() . ' broken or under repair', 'icon' => 'ri-tools-line', 'tone' => $s['broken']->isNotEmpty() ? 'danger' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Services due', 'value' => $s['overdue']->count() . ' overdue', 'sub' => $s['soon']->count() . ' due within a week', 'icon' => 'ri-calendar-check-line', 'tone' => $s['overdue']->isNotEmpty() ? 'warning' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Value now (book)', 'value' => '₦' . number_format($s['book']), 'sub' => 'cost ₦' . number_format($s['cost']) . ' less depreciation', 'icon' => 'ri-safe-2-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Maintenance and fuel (30 days)', 'value' => '₦' . number_format($s['maintenance_30'] + $s['fuel_cost_30']), 'sub' => number_format($s['fuel_30']) . ' L fuel · ' . $s['downtime_30'] . ' h down', 'icon' => 'ri-gas-station-line'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center"><h5 class="card-title mb-0">Register</h5>
                    <div class="btn-group btn-group-sm">@foreach (['here' => 'On the farm', 'gone' => 'Gone', 'all' => 'All'] as $k => $l)<a href="{{ route('equipment.index', ['show' => $k]) }}" class="btn {{ $show === $k ? 'btn-primary' : 'btn-light' }}">{{ $l }}</a>@endforeach</div></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Equipment</th><th>Where / who</th><th>Status</th><th class="text-end">Meter</th><th class="text-end">Cost</th><th class="text-end">Value now</th></tr></thead>
                        <tbody>
                            @forelse ($equipment as $e)
                                <tr><td><a href="{{ route('equipment.show', $e) }}" class="fw-medium">{{ $e->label() }}</a><div class="fs-11 text-muted">{{ EQ::CATEGORIES[$e->category] ?? $e->category }}{{ $e->make ? ' · ' . $e->make . ' ' . $e->model : '' }}</div></td>
                                    <td>{{ $e->land?->name }}{{ $e->responsible ? ($e->land ? ' · ' : '') . $e->responsible : '' }}</td>
                                    <td><span class="badge bg-{{ $statusTone[$e->status] }}-subtle text-{{ $statusTone[$e->status] }}">{{ EQ::STATUSES[$e->status] }}</span></td>
                                    <td class="text-end">{{ $e->meter !== 'none' && $e->meter_reading !== null ? number_format($e->meter_reading, 1) . ' ' . ($e->meter === 'hours' ? 'h' : 'km') : '' }}</td>
                                    <td class="text-end">{{ $e->cost ? '₦' . number_format($e->cost) : '—' }}</td><td class="text-end">{{ $e->capitalised ? '₦' . number_format($e->bookValue()) : 'expensed' }}</td></tr>
                            @empty
                                <tr><td colspan="6" class="text-muted text-center">No equipment yet. Add the generator, pumps, sprayers and other equipment worth tracking.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Latest maintenance log</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($recent as $l)
                        <li class="list-group-item d-flex justify-content-between gap-2"><span>{{ $l->logged_on->format('j M') }} · <a href="{{ route('equipment.show', $l->equipment) }}">{{ $l->equipment->label() }}</a> · {{ $l->kindLabel() }}{{ $l->fuel_litres ? ' ' . rtrim(rtrim(number_format($l->fuel_litres, 2), '0'), '.') . ' L' : '' }}{{ $l->description ? ': ' . str($l->description)->limit(70) : '' }}</span>
                            <span class="text-nowrap">{{ $l->cost ? '₦' . number_format($l->cost) : '' }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">Nothing logged yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Services due</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($due as $r)
                        <li class="list-group-item"><span class="badge bg-{{ $r['status'] === 'overdue' ? 'danger' : 'warning' }}-subtle text-{{ $r['status'] === 'overdue' ? 'danger' : 'warning' }} me-1">{{ $r['status'] === 'overdue' ? 'overdue' : 'soon' }}</span>
                            <a href="{{ route('equipment.show', $r['equipment']) }}">{{ $r['equipment']->label() }}</a>: {{ $r['schedule']->task }}
                            <div class="fs-12 text-muted">{{ collect([$r['due_on'] ? 'due ' . $r['due_on']->format('j M') : null, $r['due_at'] !== null ? 'at ' . number_format($r['due_at']) . ' ' . ($r['equipment']->meter === 'hours' ? 'h' : 'km') . ($r['left'] !== null ? ' (' . ($r['left'] > 0 ? number_format($r['left'], 1) . ' to go' : number_format(-$r['left'], 1) . ' past') . ')' : '') : null])->filter()->implode(' · ') }}</div></li>
                    @empty
                        <li class="list-group-item text-muted">Nothing due this week.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
@endsection
