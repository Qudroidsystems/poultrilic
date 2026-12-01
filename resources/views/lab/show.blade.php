@extends('layouts.page')
@php
    use App\Support\Area;
    $f = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format($v, 4), '0'), '.');
    $res = $s->results->keyBy('lab_parameter_id');
    $can = auth()->user()->can('Record lab tests');
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-test-tube-line', 'title' => $s->number . ' · ' . $s->type->name,
        'subtitle' => collect([$s->subject(), $s->area_m2 ? Area::summary($s->area_m2) : null, 'taken ' . $s->sampled_on->format('j M Y') . ($s->sampled_by ? ' by ' . $s->sampled_by : ''), $s->lab_name])->filter()->implode(' · '),
        'crumbs' => ['Lab tests' => route('lab.index'), $s->number => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'
            . ($s->report_path ? ' <a href="' . route('lab.report', $s) . '" class="btn btn-sm btn-light"><i class="ri-file-download-line"></i> Lab report</a>' : '')])
    @if ($s->type->notes)<p class="fs-13 text-muted">{{ $s->type->notes }}</p>@endif
    <div class="row g-3">
        <div class="col-xl-8">
            <form method="POST" action="{{ route('lab.results', $s) }}" enctype="multipart/form-data" class="card">@csrf
                <div class="card-header"><h5 class="card-title mb-0">Results</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Parameter</th><th style="width:170px">Result</th><th>Unit</th><th>Usual range</th><th></th>@foreach ($history as $h)<th class="text-end text-muted">{{ $h->sampled_on->format('M Y') }}</th>@endforeach</tr></thead>
                        @foreach ($s->type->parameters as $p)
                            @php $r = $res[$p->id] ?? null; @endphp
                            <tr><td>{{ $p->name }}@if ($p->notes)<div class="fs-11 text-muted">{{ $p->notes }}</div>@endif</td>
                                <td><input name="values[{{ $p->id }}]" value="{{ $r ? ($r->text_value ?? $f($r->value)) : '' }}" class="form-control form-control-sm" @disabled(! $can) {{ $p->is_text ? '' : 'inputmode=decimal' }}></td>
                                <td>{{ $p->unit }}</td><td>{{ $p->range() }}</td>
                                <td>@if ($r?->flag)<span class="badge bg-{{ ['low' => 'primary', 'high' => 'danger', 'ok' => 'success'][$r->flag] }}-subtle text-{{ ['low' => 'primary', 'high' => 'danger', 'ok' => 'success'][$r->flag] }}">{{ $r->flag }}</span>@endif</td>
                                @foreach ($history as $h)@php $hr = $h->results->firstWhere('lab_parameter_id', $p->id); @endphp<td class="text-end text-muted">{{ $hr ? ($hr->text_value ?? $f($hr->value)) : '' }}</td>@endforeach</tr>
                        @endforeach
                    </table>
                </div>
                @if ($can)
                    <div class="card-body row g-2 border-top">
                        <div class="col-md-4"><label class="form-label">Results received</label><input type="date" name="results_on" value="{{ $s->results_on?->toDateString() ?? $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-md-8"><label class="form-label">Lab report (PDF or photo)</label><input type="file" name="report" accept=".pdf,image/*" class="form-control form-control-sm"></div>
                        <div class="col-12"><label class="form-label">What it means / advice given</label><textarea name="interpretation" rows="3" class="form-control form-control-sm" placeholder="e.g. Lime 1 t/ha before planting; agronomist's fertiliser plan">{{ $s->interpretation }}</textarea></div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">Save results</button></div>
                    </div>
                @elseif ($s->interpretation)<div class="card-body border-top">{{ $s->interpretation }}</div>@endif
            </form>
        </div>
        <div class="col-xl-4">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Sample</h5></div>
                @if ($can)
                    <form method="POST" action="{{ route('lab.update', $s) }}" class="card-body row g-2">@csrf @method('PUT')
                        <div class="col-6"><label class="form-label">Taken</label><input type="date" name="sampled_on" value="{{ $s->sampled_on->toDateString() }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label">Sent</label><input type="date" name="sent_on" value="{{ $s->sent_on?->toDateString() }}" class="form-control form-control-sm"></div>
                        <div class="col-6"><input name="lab_name" value="{{ $s->lab_name }}" class="form-control form-control-sm" placeholder="Laboratory"></div>
                        <div class="col-6"><input name="lab_reference" value="{{ $s->lab_reference }}" class="form-control form-control-sm" placeholder="Lab ref."></div>
                        <div class="col-12"><select name="land_unit_id" class="form-select form-select-sm"><option value="">Field / plot / house…</option>@foreach ($lands as $l)<option value="{{ $l->id }}" @selected($s->land_unit_id === $l->id)>{{ $l->name }}</option>@endforeach</select></div>
                        <div class="col-6"><select name="crop_season_id" class="form-select form-select-sm"><option value="">Crop season…</option>@foreach ($seasons as $c)<option value="{{ $c->id }}" @selected($s->crop_season_id === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                        <div class="col-6"><select name="water_source_id" class="form-select form-select-sm"><option value="">Water source…</option>@foreach ($sources as $w)<option value="{{ $w->id }}" @selected($s->water_source_id === $w->id)>{{ $w->name }}</option>@endforeach</select></div>
                        <div class="col-6"><select name="flock_id" class="form-select form-select-sm"><option value="">Flock…</option>@foreach ($flocks as $fl)<option value="{{ $fl->id }}" @selected($s->flock_id === $fl->id)>{{ $fl->display_name }}</option>@endforeach</select></div>
                        <div class="col-6"><select name="feed_type_id" class="form-select form-select-sm"><option value="">Feed…</option>@foreach ($feedTypes as $ft)<option value="{{ $ft->id }}" @selected($s->feed_type_id === $ft->id)>{{ $ft->name }}</option>@endforeach</select></div>
                        <div class="col-8"><input name="description" value="{{ $s->description }}" class="form-control form-control-sm" placeholder="Sample"></div>
                        <div class="col-4"><input name="depth" value="{{ $s->depth }}" class="form-control form-control-sm" placeholder="Depth"></div>
                        <div class="col-6"><input type="number" step="any" min="0" name="cost" value="{{ $s->cost }}" class="form-control form-control-sm" placeholder="Fee ₦"></div>
                        <div class="col-6"><input name="sampled_by" value="{{ $s->sampled_by }}" class="form-control form-control-sm" placeholder="Taken by"></div>
                        <div class="col-12"><button class="btn btn-sm btn-light">Save</button></div>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endsection
