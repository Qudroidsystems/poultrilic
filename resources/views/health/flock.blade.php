@extends('layouts.page')
@php
    use App\Models\VaccinationProgrammeItem;
    $u = auth()->user();
    $badge = ['done' => ['success', 'done'], 'overdue' => ['danger', 'late'], 'due' => ['warning', 'due'], 'upcoming' => ['light text-muted', 'coming'], 'before_arrival' => ['light text-muted', 'before arrival']];
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-heart-pulse-line', 'title' => 'Health · ' . $flock->display_name,
        'subtitle' => ($flock->breed ? $flock->breed . ' · ' : '') . ($flock->age_weeks_now !== null ? 'week ' . $flock->age_weeks_now . ' of age' : 'age unknown') . ($hatch ? ' · hatched about ' . $hatch->format('j M Y') : '') . ' · ' . number_format($flock->current_bird_count) . ' birds',
        'crumbs' => ['Poultry health' => route('health.index'), $flock->display_name => null],
        'actions' => ($u->can('Record health') ? '<a href="' . route('health.create', ['flock' => $flock->id]) . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> Record health work</a> ' : '')
            . '<a href="' . route('poultry.flocks.show', $flock) . '" class="btn btn-sm btn-light">Flock performance</a>'])

    @if ($eggs)<div class="alert alert-danger"><i class="ri-capsule-line"></i> <strong>Eggs not for sale until {{ $eggs->eggs_ok_from->format('l j M') }}</strong> – withdrawal period of {{ $eggs->productLabel() }} (<a href="{{ route('health.show', $eggs) }}" class="alert-link">{{ $eggs->number }}</a>). Collect, count and throw them away; record them as bad eggs. Sales of this flock's eggs are blocked.</div>@endif
    @if ($meat)<div class="alert alert-warning"><i class="ri-scissors-cut-line"></i> No birds sold or slaughtered for meat until {{ $meat->meat_ok_from->format('l j M') }} ({{ $meat->productLabel() }}).</div>@endif

    <div class="row g-3">
        <div class="col-xl-6">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Vaccination calendar</h5></div>
                @can('Manage health programmes')
                    <form method="POST" action="{{ route('health.assign', $flock) }}" class="card-body pb-0 d-flex gap-1">@csrf @method('PUT')
                        <select name="vaccination_programme_id" class="form-select form-select-sm"><option value="">No programme</option>@foreach ($programmes as $p)<option value="{{ $p->id }}" @selected($flock->vaccination_programme_id === $p->id)>{{ $p->name }}</option>@endforeach</select>
                        <button class="btn btn-sm btn-light">Set</button></form>
                @endcan
                @if (! $hatch)
                    <div class="card-body text-muted fs-13">Enter the flock's arrival date and age at arrival (on the flock) to build its calendar.</div>
                @elseif (! $flock->vaccinationProgramme)
                    <div class="card-body text-muted fs-13">Choose a vaccination programme. <a href="{{ route('health.programmes') }}">Set one up</a> from the starter layer or broiler programme.</div>
                @else
                    <div class="table-responsive mt-2">
                        <table class="table table-sm align-middle mb-0 fs-13">
                            <thead class="table-light"><tr><th>Date</th><th>Age</th><th>Vaccine</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                                @php $before = $calendar->where('status', 'before_arrival')->count(); @endphp
                                @if ($before)
                                    <tr><td colspan="5" class="text-muted"><a href="#" onclick="document.querySelectorAll('.pre-arrival').forEach(r => r.classList.toggle('d-none')); return false;">{{ $before }} vaccination{{ $before === 1 ? '' : 's' }} due before the birds arrived</a> – given by the hatchery or the previous farm (record them from their certificate if you have it).</td></tr>
                                @endif
                                @foreach ($calendar as $c)
                                    <tr class="{{ $c['status'] === 'overdue' ? 'table-danger' : ($c['status'] === 'due' ? 'table-warning' : '') }} {{ $c['status'] === 'before_arrival' ? 'pre-arrival d-none' : '' }}">
                                        <td class="text-nowrap">{{ $c['due']->format('D j M Y') }}</td>
                                        <td class="text-nowrap">{{ $c['item']->ageLabel() }}{{ $c['item']->repeat_every_days ? ' +' : '' }}</td>
                                        <td>{{ $c['item']->vaccine }}<div class="fs-11 text-muted">{{ VaccinationProgrammeItem::ROUTES[$c['item']->route] ?? $c['item']->route }}{{ $c['item']->notes ? ' · ' . $c['item']->notes : '' }}</div></td>
                                        <td><span class="badge bg-{{ $badge[$c['status']][0] }}">{{ $badge[$c['status']][1] }}</span>@if ($c['event'])<div class="fs-11"><a href="{{ route('health.show', $c['event']) }}">{{ $c['event']->event_date->format('j M') }}</a></div>@endif</td>
                                        <td class="text-end">@if (! $c['event'] && $c['status'] !== 'upcoming')@can('Record health')<a href="{{ route('health.create', ['flock' => $flock->id, 'item' => $c['item']->id, 'due' => $c['due']->toDateString()]) }}" class="btn btn-sm btn-soft-primary">Record</a>@endcan @endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Health history</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($events as $e)
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between"><span><i class="{{ $e->icon() }} text-{{ $e->badge() }}"></i> <a href="{{ route('health.show', $e) }}">{{ $e->event_date->format('j M Y') }} · {{ $e->kindLabel() }}</a></span>
                                @if ($e->eggs_ok_from)<span class="{{ $e->eggsWithheld($today) ? 'text-danger' : 'text-muted' }}">eggs OK from {{ $e->eggs_ok_from->format('j M') }}</span>@endif</div>
                            <div class="text-muted">{{ $e->productLabel() }}{{ $e->reason ? ' · ' . $e->reason : '' }}{{ $e->vet_name ? ' · vet ' . $e->vet_name : '' }}{{ $e->deaths ? ' · ' . $e->deaths . ' deaths' : '' }}</div>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">Nothing recorded yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
@endsection
