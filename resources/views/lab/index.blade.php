@extends('layouts.page')
@php
    use App\Models\LabTestType as LT;
    $sm = $summary;
    $actions = auth()->user()->can('Manage lab tests') ? '<a href="' . route('lab.setup') . '" class="btn btn-sm btn-light"><i class="ri-settings-3-line"></i> Test types</a>' : '';
    $flagBadge = fn ($s) => ($n = $s->results->whereIn('flag', ['low', 'high'])->count()) ? '<span class="badge bg-warning-subtle text-warning">' . $n . ' out of range</span>' : ($s->results_on ? '<span class="badge bg-success-subtle text-success">in range</span>' : '');
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-test-tube-line', 'title' => 'Soil, water and lab tests',
        'subtitle' => 'Samples sent to the lab and their results, checked against the usual ranges: soil before planting, drinking and irrigation water, feed, and bird blood and post-mortem tests.',
        'crumbs' => ['Lab tests' => null], 'actions' => $actions])
    @if ($types->isEmpty())<div class="alert alert-info fs-13">No test types yet. @can('Manage lab tests')<a href="{{ route('lab.setup') }}" class="alert-link">Add the starter test types</a> (soil, drinking water, irrigation water, feed, blood tests, post-mortem).@endcan</div>@endif
    @foreach ($sm['late'] as $s)<div class="alert alert-warning fs-13 py-2 mb-2"><a href="{{ route('lab.show', $s) }}" class="alert-link">{{ $s->number }}</a> ({{ $s->type->name }}) has been waiting for results since {{ ($s->sent_on ?? $s->sampled_on)->format('j M') }}. Call the lab.</div>@endforeach
    @foreach ($sm['water_due'] as $w)<div class="alert alert-info fs-13 py-2 mb-2">{{ $w->name }}: no water test in the last 6 months. Test drinking water at least twice a year, and after heavy rain or changes to the borehole.</div>@endforeach

    <div class="row g-3">
        <div class="col-xl-8">
            @if ($sm['out_of_range']->isNotEmpty())
                <div class="card border-warning">
                    <div class="card-header"><h5 class="card-title mb-0">Latest results outside the usual range</h5></div>
                    <ul class="list-group list-group-flush fs-13">
                        @foreach ($sm['out_of_range'] as $s)
                            <li class="list-group-item"><a href="{{ route('lab.show', $s) }}" class="fw-medium">{{ $s->type->name }}</a> · {{ $s->subject() ?: '—' }} · {{ $s->sampled_on->format('j M Y') }}
                                <div>@foreach ($s->results->whereIn('flag', ['low', 'high']) as $r)<span class="me-2">{{ $r->parameter->name }} <strong class="text-{{ $r->flag === 'high' ? 'danger' : 'primary' }}">{{ rtrim(rtrim(number_format($r->value, 4), '0'), '.') }}</strong> {{ $r->parameter->unit }} ({{ $r->flag }}; usual {{ $r->parameter->range() }})</span>@endforeach</div></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2"><h5 class="card-title mb-0">Samples</h5>
                    <form class="d-flex gap-1"><select name="type" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All tests</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected($type == $t->id)>{{ $t->name }}</option>@endforeach</select></form></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Sample</th><th>Test</th><th>From</th><th>Taken</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse ($samples as $s)
                                <tr><td><a href="{{ route('lab.show', $s) }}" class="fw-medium">{{ $s->number }}</a></td><td>{{ $s->type->name }}</td><td>{{ $s->subject() ?: '—' }}</td><td class="text-nowrap">{{ $s->sampled_on->format('j M Y') }}</td>
                                    <td>{{ $s->status() }} {!! $flagBadge($s) !!}</td></tr>
                            @empty
                                <tr><td colspan="5" class="text-muted text-center">No samples yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($samples->hasPages())<div class="card-footer">{{ $samples->links() }}</div>@endif
            </div>
        </div>
        <div class="col-xl-4">
            @can('Record lab tests')
                @if ($types->isNotEmpty())
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">New sample</h5></div>
                        <form method="POST" action="{{ route('lab.store') }}" class="card-body row g-2">@csrf
                            <div class="col-12"><label class="form-label">Test</label><select name="lab_test_type_id" class="form-select form-select-sm">@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
                            <div class="col-6"><label class="form-label">Taken on</label><input type="date" name="sampled_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                            <div class="col-6"><label class="form-label">Sent on</label><input type="date" name="sent_on" class="form-control form-control-sm"></div>
                            <div class="col-12"><select name="land_unit_id" class="form-select form-select-sm"><option value="">Field / plot / house…</option>@foreach ($lands as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>
                            <div class="col-6"><select name="crop_season_id" class="form-select form-select-sm"><option value="">Crop season…</option>@foreach ($seasons as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
                            <div class="col-6"><select name="water_source_id" class="form-select form-select-sm"><option value="">Water source…</option>@foreach ($sources as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select></div>
                            <div class="col-6"><select name="flock_id" class="form-select form-select-sm"><option value="">Flock…</option>@foreach ($flocks as $f)<option value="{{ $f->id }}">{{ $f->display_name }}</option>@endforeach</select></div>
                            <div class="col-6"><select name="feed_type_id" class="form-select form-select-sm"><option value="">Feed…</option>@foreach ($feedTypes as $f)<option value="{{ $f->id }}">{{ $f->name }}</option>@endforeach</select></div>
                            <div class="col-8"><input name="description" class="form-control form-control-sm" placeholder="Sample, e.g. 10 cores mixed, maize batch 12"></div>
                            <div class="col-4"><input name="depth" class="form-control form-control-sm" placeholder="Depth 0–20 cm"></div>
                            <div class="col-6"><input name="lab_name" class="form-control form-control-sm" placeholder="Laboratory"></div>
                            <div class="col-6"><input type="number" step="any" min="0" name="cost" class="form-control form-control-sm" placeholder="Fee ₦ (to Expenses)"></div>
                            <div class="col-12"><input name="sampled_by" class="form-control form-control-sm" placeholder="Taken by"></div>
                            <div class="col-12"><button class="btn btn-sm btn-success">Save sample</button></div>
                        </form>
                    </div>
                @endif
            @endcan
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Waiting for results</h5></div>
                <ul class="list-group list-group-flush fs-13">@forelse ($sm['waiting'] as $s)<li class="list-group-item"><a href="{{ route('lab.show', $s) }}">{{ $s->number }}</a> · {{ $s->type->name }} · {{ $s->sent_on ? 'sent ' . $s->sent_on->format('j M') : 'taken ' . $s->sampled_on->format('j M') . ', not sent' }}</li>@empty<li class="list-group-item text-muted">Nothing waiting.</li>@endforelse</ul>
            </div>
        </div>
    </div>
@endsection
