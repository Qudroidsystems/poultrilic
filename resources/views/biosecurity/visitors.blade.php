@extends('layouts.page')
@php use App\Models\BiosecurityVisit as BV; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-user-follow-line', 'title' => 'Visitor log',
        'subtitle' => 'Everyone who comes onto the farm. Anyone who has touched other poultry in the last ' . $contactHours . ' hours stays out of the bird houses. If disease breaks out, this log shows who came in, when and where they went.',
        'crumbs' => ['Biosecurity' => route('biosecurity.index'), 'Visitors' => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center"><h5 class="card-title mb-0">Visitors since {{ \Carbon\Carbon::parse($from)->format('j M Y') }}</h5>
                    <form class="d-flex gap-1"><input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm"><button class="btn btn-sm btn-light">Show</button></form></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Date</th><th>In–out</th><th>Visitor</th><th>Purpose</th><th>Vehicle</th><th>Bird areas</th><th>Other poultry</th><th>Checks</th></tr></thead>
                        <tbody>
                            @forelse ($visits as $v)
                                <tr class="{{ $v->flags ? 'table-warning' : '' }}"><td class="text-nowrap">{{ $v->visited_on->format('j M') }}</td><td class="text-nowrap">{{ $v->time_in ? substr($v->time_in, 0, 5) : '' }}–{{ $v->time_out ? substr($v->time_out, 0, 5) : '' }}</td>
                                    <td>{{ $v->name }}<div class="fs-11 text-muted">{{ collect([$v->organisation, $v->phone])->filter()->implode(' · ') }}</div></td>
                                    <td>{{ BV::PURPOSES[$v->purpose] ?? $v->purpose }}</td>
                                    <td>{{ $v->vehicle_reg }}{{ $v->vehicle_reg ? ($v->vehicle_disinfected ? ' ✓' : ' ✗') : '' }}</td>
                                    <td>{{ $v->entered_bird_areas ? ($v->areas()->pluck('name')->implode(', ') ?: 'yes') : 'no' }}</td>
                                    <td>{{ $v->other_poultry_contact ? $v->last_contact_on?->format('j M') . ($v->contact_where ? ' · ' . $v->contact_where : '') : 'none' }}</td>
                                    <td class="fs-12">@foreach ($v->flags ?? [] as $f)<div class="text-warning">{{ BV::FLAGS[$f] }}</div>@endforeach
                                        @if ($v->override_reason)<div>Let in by {{ $v->approver?->name }}: {{ $v->override_reason }}</div>@endif
                                        @if (! $v->flags && $v->entered_bird_areas)<span class="text-success">footbath, farm clothing</span>@endif</td></tr>
                            @empty
                                <tr><td colspan="8" class="text-muted text-center">No visitors logged.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer">{{ $visits->links() }}</div>
            </div>
        </div>
        <div class="col-xl-4">
            @can('Record biosecurity')<div class="card"><div class="card-header"><h5 class="card-title mb-0">Sign in a visitor</h5></div>@include('biosecurity._visit-form')</div>@endcan
        </div>
    </div>
@endsection
