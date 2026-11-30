@extends('layouts.page')
@php use App\Support\Area; $crop = $season->crop; @endphp
@section('page')
    @include('partials.page-header', ['icon' => $crop->icon, 'title' => $season->name,
        'subtitle' => $crop->name . ' · ' . ucfirst($season->type) . ' · ' . ($season->land?->name ?? 'no land set') . ' · weeks from ' . $status['reference_label'],
        'crumbs' => ['Crops' => route('crops.index'), $season->name => null],
        'pills' => array_filter([$headline,
            $season->sowing_date ? 'Sown ' . $season->sowing_date->format('j M Y') : null,
            $status['reference'] ? ($status['reference_estimated'] ? 'Transplant expected ' : ucfirst($status['reference_label']) . ' ') . $status['reference']->format('j M Y') : null])])

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Week', 'value' => $status['week'] === null ? '—' : ($status['week'] === 0 ? 'Nursery' : $status['week'] . ' of ' . $status['cycle_weeks']), 'sub' => $status['stage']?->name ?? ucfirst($status['phase']), 'icon' => 'ri-calendar-2-line', 'tone' => 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'First harvest', 'value' => $season->actual_first_harvest?->format('j M') ?? $status['expected_harvest']?->format('j M') ?? '—',
            'sub' => $season->actual_first_harvest ? 'actual' : ($status['days_to_harvest'] !== null ? 'expected · in ' . $status['days_to_harvest'] . ' days' : 'expected, week ' . ($status['first_harvest_week'] ?? '—')), 'icon' => 'ri-shopping-basket-2-line', 'tone' => 'warning'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Plants', 'value' => number_format($season->plots->sum('planted_stands')), 'sub' => $season->plots->whereNotNull('established_stands')->isNotEmpty() ? number_format($season->plots->sum('established_stands')) . ' established' : $season->plots->count() . ' plots', 'icon' => 'ri-seedling-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Area', 'value' => number_format($season->areaM2()) . ' m²', 'sub' => $area, 'icon' => 'ri-map-2-line', 'tone' => 'info'])</div>
    </div>

    <div class="card"><div class="card-body">@include('crops._status', ['season' => $season, 'status' => $status, 'calendar' => app(\App\Services\CropCalendar::class)])
        @if ($status['stage']?->watch_for)<div class="mt-2"><i class="ri-eye-line text-warning"></i> <strong>Watch for at this stage:</strong> {{ $status['stage']->watch_for }}</div>@endif
        @if ($status['next_stage'])<div class="text-muted fs-13 mt-1">Next: {{ $status['next_stage']->name }}{{ $status['next_stage_on'] ? ' from ' . $status['next_stage_on']->format('j M') : '' }}{{ $status['next_stage']->signs ? ' — look for: ' . $status['next_stage']->signs : '' }}</div>@endif
    </div></div>

    <div class="card">
        <div class="card-header d-flex align-items-center"><div class="flex-grow-1"><h5 class="card-title mb-0">Harvest results by variety</h5>
            <p class="text-muted fs-12 mb-0">{{ $harvest['picks'] }} picks so far · marketable = all grades except Reject · crates at {{ rtrim(rtrim(number_format($harvest['crate_kg'], 2), '0'), '.') }} kg · per plant uses established stands where entered</p></div>
            <a href="{{ route('crops.scorecard', $season) }}" class="btn btn-sm btn-light me-1"><i class="ri-trophy-line"></i> Scorecard, costs &amp; counts</a>
            @can('Record harvest')<a href="{{ route('harvests.create', $season) }}" class="btn btn-sm btn-primary"><i class="ri-shopping-basket-2-line"></i> Record harvest</a>@endcan</div>
        @if ($harvest['picks'])
            @php $f = fn ($v, $d = 1) => $v === null ? '—' : rtrim(rtrim(number_format($v, $d), '0'), '.'); @endphp
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Variety</th>@foreach ($harvest['grades'] as $g)<th class="text-end">{{ $g }} kg</th>@endforeach<th class="text-end">Marketable kg</th><th class="text-end">Grade A share</th><th class="text-end">Crates</th><th class="text-end">kg / plant</th><th class="text-end">kg / m²</th><th class="text-end">Avg fruit</th><th class="text-end">Sold kg</th><th class="text-end">₦ / kg</th></tr></thead>
                    <tbody>
                        @foreach ($harvest['varieties']->concat([$harvest['total']]) as $r)
                            <tr class="{{ $r['label'] === 'All' ? 'table-light fw-semibold' : '' }}"><td>{{ $r['label'] }}</td>
                                @foreach ($harvest['grades'] as $g)<td class="text-end">{{ $f($r['by_grade'][$g] ?? 0) }}</td>@endforeach
                                <td class="text-end fw-semibold">{{ $f($r['marketable_kg']) }}</td><td class="text-end">{{ $r['grade_a_share'] !== null ? $f($r['grade_a_share']) . '%' : '—' }}</td>
                                <td class="text-end">{{ $f($r['crates']) }}</td><td class="text-end">{{ $f($r['kg_per_plant'], 3) }}</td><td class="text-end">{{ $f($r['kg_per_m2'], 2) }}</td>
                                <td class="text-end">{{ $r['avg_fruit_g'] !== null ? $f($r['avg_fruit_g']) . ' g' : '—' }}</td><td class="text-end">{{ $f($r['sold_kg']) }}</td><td class="text-end">{{ $r['avg_price'] !== null ? number_format($r['avg_price']) : '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <details class="card-body border-top"><summary class="fs-13 fw-medium">By plot (check that one block is not driving the result)</summary>
                <div class="table-responsive mt-2"><table class="table table-sm mb-0"><thead><tr><th>Plot</th><th class="text-end">Marketable kg</th><th class="text-end">Reject kg</th><th class="text-end">Grade A</th><th class="text-end">kg / plant</th><th class="text-end">kg / m²</th></tr></thead><tbody>
                    @foreach ($harvest['plots'] as $r)<tr><td>{{ $r['label'] }}</td><td class="text-end">{{ $f($r['marketable_kg']) }}</td><td class="text-end">{{ $f($r['reject_kg']) }}</td><td class="text-end">{{ $r['grade_a_share'] !== null ? $f($r['grade_a_share']) . '%' : '—' }}</td><td class="text-end">{{ $f($r['kg_per_plant'], 3) }}</td><td class="text-end">{{ $f($r['kg_per_m2'], 2) }}</td></tr>@endforeach
                </tbody></table></div></details>
            <div class="list-group list-group-flush border-top">
                @foreach ($picks as $entryId => $group)
                    <div class="list-group-item d-flex align-items-center gap-2 fs-13">
                        <div class="flex-grow-1"><span class="fw-medium">{{ $group->first()->harvest_date->format('j M Y') }}</span> · {{ $group->count() }} plots · {{ rtrim(rtrim(number_format($group->sum('total_kg'), 2), '0'), '.') }} kg
                            <span class="text-muted">({{ $group->map(fn ($h) => $h->plot->label)->implode(', ') }})</span></div>
                        @if ($entryId)<a href="{{ route('produce.labels', ['entry' => $entryId]) }}" target="_blank" class="btn btn-sm btn-light"><i class="ri-qr-code-line"></i> Labels</a>@endif
                    </div>
                @endforeach
            </div>
        @else
            <div class="card-body text-muted">No harvest recorded yet{{ $status['expected_harvest'] ? '; first pick expected ' . $status['expected_harvest']->format('j M Y') : '' }}.</div>
        @endif
    </div>

    @if ($sprayStatus->isNotEmpty())
        <div class="alert alert-warning fs-13 mb-3"><i class="ri-timer-line"></i> <strong>Spray waiting periods:</strong>
            @foreach ($sprayStatus as $st)
                {{ $st['plot']->label }}@if ($st['phi']) – no harvest before {{ $st['phi']->harvest_allowed_from->format('D j M') }}@endif @if ($st['rei']) – keep out until {{ $st['rei']->reentry_after->timezone(config('poultrilic.timezone'))->format('j M H:i') }}@endif{{ $loop->last ? '.' : ';' }}
            @endforeach
        </div>
    @endif

    <div class="row g-3">
        <div class="col-xl-5">
            <div class="card">
                <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Sprays</h5>
                    @can('Record sprays')<a href="{{ route('sprays.create', $season) }}" class="btn btn-sm btn-soft-primary"><i class="ri-drop-line"></i> Record a spray</a>@endcan</div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($sprays as $sp)
                        <li class="list-group-item d-flex justify-content-between"><span><a href="{{ route('sprays.show', $sp) }}">{{ $sp->applied_on->format('j M') }} · {{ $sp->item->name }}</a> <span class="text-muted">{{ $sp->target }} · {{ $sp->plots->count() }} plots</span></span>
                            <span class="text-nowrap {{ $sp->phiActive() ? 'text-warning' : 'text-muted' }}">harvest {{ $sp->harvest_allowed_from->format('j M') }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">No sprays recorded.</li>
                    @endforelse
                </ul>
                @can('View sprays')<div class="card-footer py-2"><a href="{{ route('sprays.index', ['season' => $season->id]) }}" class="fs-13">Spray register</a></div>@endcan
            </div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Due this week</h5></div>
                <div class="list-group list-group-flush">
                    @forelse ($weekPlan['items'] as $it)
                        @php($a = $it['activity'])
                        <div class="list-group-item d-flex align-items-start gap-2">
                            <i class="{{ $it['complete'] ? 'ri-checkbox-circle-fill text-success' : ($it['done'] ? 'ri-contrast-2-line text-warning' : 'ri-checkbox-blank-circle-line text-muted') }} fs-18"></i>
                            <div class="flex-grow-1"><div class="fw-medium">{{ $a->name }} <span class="badge bg-light text-muted">{{ $a->frequencyLabel() }}</span></div>
                                <div class="text-muted fs-12">{{ $it['done'] }} of {{ $it['required'] }} done this week{{ $a->notes ? ' · ' . $a->notes : '' }}</div></div>
                            @can('Create diary entry')@unless ($it['done_today'])<a class="btn btn-sm btn-soft-primary" href="{{ route('diary.create', ['season' => $season->id, 'template' => $a->id]) }}">Record</a>@endunless @endcan
                        </div>
                    @empty
                        <div class="list-group-item text-muted">{{ $status['week'] === null ? 'The season has not started.' : 'Nothing scheduled in the profile for this week.' }}</div>
                    @endforelse
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Growth stages: planned and actual</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Stage</th><th>Planned</th><th>Seen</th></tr></thead>
                        <tbody>
                            @foreach ($status['timeline'] as $t)
                                <tr class="{{ $t['state'] === 'current' ? 'table-success' : '' }}">
                                    <td>{{ $t['stage']->name }}<div class="text-muted fs-12">{{ $t['stage']->weeksLabel() }}</div></td>
                                    <td class="fs-13">{{ $t['from'] ? $t['from']->format('j M') . ($t['to'] ? ' – ' . $t['to']->format('j M') : '') : ($t['to'] ? 'until ' . $t['to']->format('j M') : '—') }}</td>
                                    <td class="fs-13">{!! $t['observed'] ? \Carbon\Carbon::parse($t['observed'])->format('j M') : ($t['state'] === 'done' ? '<span class="text-warning">not recorded</span>' : '—') !!}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @can('Record crop observations')
                    <form method="POST" action="{{ route('crops.observations.store', $season) }}" enctype="multipart/form-data" class="card-body border-top row g-2">@csrf
                        <div class="col-12 fw-medium">Confirm a stage seen in the field</div>
                        <div class="col-6"><select name="crop_stage_id" class="form-select form-select-sm">@foreach ($crop->stages as $st)<option value="{{ $st->id }}" @selected($status['stage']?->id === $st->id)>{{ $st->name }}</option>@endforeach</select></div>
                        <div class="col-6"><select name="crop_plot_id" class="form-select form-select-sm"><option value="">Whole season</option>@foreach ($season->plots as $p)<option value="{{ $p->id }}">{{ $p->label }}</option>@endforeach</select></div>
                        <div class="col-6"><input type="date" name="observed_on" class="form-control form-control-sm" value="{{ \App\Services\DiaryRecorder::today() }}" max="{{ \App\Services\DiaryRecorder::today() }}"></div>
                        <div class="col-6"><input type="file" name="photo" accept="image/*" class="form-control form-control-sm"></div>
                        <div class="col-12"><input name="notes" class="form-control form-control-sm" placeholder="What you saw, e.g. first open flowers on most plants"></div>
                        <div class="col-12"><button class="btn btn-sm btn-success">Record</button></div>
                    </form>
                @endcan
            </div>
        </div>

        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Plots</h5><p class="text-muted fs-12 mb-0">{{ $season->blocks }} blocks. Enter established stands after gap-filling; profit per plant uses them.</p></div>
                <form method="POST" action="{{ route('crops.seasons.plots', $season) }}">@csrf @method('PUT')
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Plot</th><th>Variety</th><th>Block · strip</th><th style="width:100px">Planted</th><th style="width:110px">Established</th><th style="width:150px">Area</th><th>1st harvest</th></tr></thead>
                            <tbody>
                                @foreach ($season->plots as $p)
                                    @php($fhw = app(\App\Services\CropCalendar::class)->firstHarvestWeek($season, $p))
                                    <tr>
                                        <td><input name="plots[{{ $p->id }}][label]" class="form-control form-control-sm" value="{{ $p->label }}" @cannot('Manage crop seasons') disabled @endcannot></td>
                                        <td>{{ $p->variety?->name ?? '—' }}</td>
                                        <td>B{{ $p->block_no }} · {{ $p->strip_order }}</td>
                                        <td><input type="number" min="0" name="plots[{{ $p->id }}][planted_stands]" class="form-control form-control-sm" value="{{ $p->planted_stands }}" @cannot('Manage crop seasons') disabled @endcannot></td>
                                        <td><input type="number" min="0" name="plots[{{ $p->id }}][established_stands]" class="form-control form-control-sm" value="{{ $p->established_stands }}" @cannot('Manage crop seasons') disabled @endcannot></td>
                                        <td><div class="input-group input-group-sm"><input type="number" step="any" min="0" name="plots[{{ $p->id }}][area_value]" class="form-control" value="{{ rtrim(rtrim(number_format($p->area_value, 2, '.', ''), '0'), '.') }}" @cannot('Manage crop seasons') disabled @endcannot>
                                            <select name="plots[{{ $p->id }}][area_unit]" class="form-select" @cannot('Manage crop seasons') disabled @endcannot>@foreach (Area::UNITS as $k => $label)<option value="{{ $k }}" @selected($p->area_unit === $k)>{{ $label }}</option>@endforeach</select></div></td>
                                        <td class="fs-12">{{ $fhw && $status['reference'] ? 'wk ' . $fhw . ' · ' . app(\App\Services\CropCalendar::class)->weekStart($status['reference'], $fhw)->format('j M') : '—' }}</td>
                                    </tr>
                                @endforeach
                                <tr class="table-light fw-semibold"><td colspan="3">Total</td><td>{{ number_format($season->plots->sum('planted_stands')) }}</td><td>{{ $season->plots->whereNotNull('established_stands')->isNotEmpty() ? number_format($season->plots->sum('established_stands')) : '—' }}</td><td colspan="2">{{ number_format($season->areaM2()) }} m²</td></tr>
                            </tbody>
                        </table>
                    </div>
                    @can('Manage crop seasons')<div class="card-footer text-end"><button class="btn btn-sm btn-success">Save plots</button></div>@endcan
                </form>
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Week-by-week plan</h5></div>
                <div class="table-responsive" style="max-height: 420px">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Week</th><th>Stage</th><th>Activities</th></tr></thead>
                        <tbody>
                            @foreach ($plan as $w => $p)
                                <tr class="{{ $status['week'] === $w ? 'table-success' : '' }}">
                                    <td class="text-nowrap">{{ $w === 0 ? 'Nursery' : 'Week ' . $w }}@if ($p['starts'])<div class="text-muted fs-12">{{ $p['starts']->format('j M') }}</div>@endif</td>
                                    <td>{{ $p['stage']?->name ?? '—' }}</td>
                                    <td class="fs-13">{{ $p['activities']->map(fn ($a) => $a->name . ' (' . $a->frequencyLabel() . ')')->implode('; ') ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Work recorded in the diary</h5>
                    @can('Create diary entry')<a href="{{ route('diary.create', ['season' => $season->id]) }}" class="btn btn-sm btn-soft-primary">Record work</a>@endcan</div>
                <div class="list-group list-group-flush">
                    @forelse ($diary as $e)
                        <div class="list-group-item fs-13"><span class="text-muted">{{ $e->entry_date->format('j M') }}</span> · {{ $e->title }}
                            <span class="text-muted">{{ $e->area_m2 ? '· ' . number_format($e->area_m2) . ' m²' : '' }} {{ $e->workers->isNotEmpty() ? '· ' . $e->workers->count() . ' people' : '' }}</span></div>
                    @empty
                        <div class="list-group-item text-muted">No diary entries for this season yet.</div>
                    @endforelse
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Field observations</h5></div>
                <div class="list-group list-group-flush">
                    @forelse ($season->observations as $o)
                        <div class="list-group-item d-flex gap-3 align-items-start">
                            @if ($o->photo_path)<a href="{{ asset('storage/' . $o->photo_path) }}" target="_blank"><img src="{{ asset('storage/' . $o->photo_path) }}" alt="Photo" class="rounded" style="width:56px;height:56px;object-fit:cover"></a>@endif
                            <div class="flex-grow-1"><div class="fw-medium">{{ $o->stage->name }} · {{ $o->plot?->label ?? 'whole season' }}</div>
                                <div class="text-muted fs-12">{{ $o->observed_on->format('j M Y') }} · {{ $o->user?->name }}</div>@if ($o->notes)<div class="fs-13">{{ $o->notes }}</div>@endif</div>
                            @can('Record crop observations')<form method="POST" action="{{ route('crops.observations.destroy', [$season, $o]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0" title="Remove"><i class="ri-delete-bin-line"></i></button></form>@endcan
                        </div>
                    @empty
                        <div class="list-group-item text-muted">No stages confirmed yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @can('Manage crop seasons')
        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Season details</h5></div>
            <form method="POST" action="{{ route('crops.seasons.update', $season) }}" class="card-body row g-2">@csrf @method('PUT')
                <div class="col-md-4"><label class="form-label">Name</label><input name="name" class="form-control" value="{{ $season->name }}" required></div>
                <div class="col-md-2"><label class="form-label">Type</label><select name="type" class="form-select"><option value="trial">Trial</option><option value="production" @selected($season->type === 'production')>Production</option></select></div>
                <div class="col-md-3"><label class="form-label">Land</label><select name="land_unit_id" class="form-select"><option value="">—</option>@foreach ($land as $l)<option value="{{ $l->id }}" @selected((int) $season->land_unit_id === $l->id)>{{ $l->name }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label">Manager</label><select name="manager_id" class="form-select"><option value="">—</option>@foreach ($managers as $m)<option value="{{ $m->id }}" @selected((int) $season->manager_id === $m->id)>{{ $m->name }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><label class="form-label">Sown</label><input type="date" name="sowing_date" class="form-control" value="{{ $season->sowing_date?->toDateString() }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">Transplanted</label><input type="date" name="transplant_date" class="form-control" value="{{ $season->transplant_date?->toDateString() }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">First harvest</label><input type="date" name="actual_first_harvest" class="form-control" value="{{ $season->actual_first_harvest?->toDateString() }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">Final harvest</label><input type="date" name="final_harvest" class="form-control" value="{{ $season->final_harvest?->toDateString() }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">Crate net kg</label><input type="number" step="any" name="crate_kg" class="form-control" value="{{ $season->crate_kg }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">Shared costs by</label><select name="cost_allocation" class="form-select">@foreach (['plants' => 'Plant count', 'area' => 'Area', 'use' => 'Measured use', 'manual' => 'Manual %'] as $k => $label)<option value="{{ $k }}" @selected($season->cost_allocation === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><label class="form-label">Row spacing (m)</label><input type="number" step="any" name="row_spacing_m" class="form-control" value="{{ $season->row_spacing_m }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">Plant spacing (m)</label><input type="number" step="any" name="plant_spacing_m" class="form-control" value="{{ $season->plant_spacing_m }}"></div>
                <div class="col-md-6"><label class="form-label">Notes</label><input name="notes" class="form-control" value="{{ $season->notes }}"></div>
                <div class="col-md-2 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="closed" value="1" id="closed" @checked($season->closed)><label class="form-check-label" for="closed">Season closed</label></div></div>
                <div class="col-12 d-flex justify-content-between"><button class="btn btn-success btn-sm">Save</button></div>
            </form>
            <div class="card-footer text-end"><form method="POST" action="{{ route('crops.seasons.destroy', $season) }}" onsubmit="return confirm('Delete {{ $season->name }} and all its plots and observations?')">@csrf @method('DELETE')<button class="btn btn-sm btn-soft-danger">Delete season</button></form></div>
        </div>
    @endcan
@endsection
