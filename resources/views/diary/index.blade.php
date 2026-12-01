@extends('layouts.page')
@php use App\Models\DiaryEntry; use App\Support\Area; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-book-open-line', 'title' => 'Daily farm diary',
        'subtitle' => 'Every piece of work recorded on the day: who did it, where, on how much land, with what. The farm manager approves each day, and then it is locked.',
        'crumbs' => ['Overview' => route('poultry.overview'), 'Daily farm diary' => null],
        'actions' => auth()->user()->can('Create diary entry') && ! $locked ? '<a href="' . route('diary.create', ['date' => $day->toDateString()]) . '" class="btn btn-sm btn-primary"><i class="ri-add-line align-bottom"></i> Record work</a>' : ''])

    <div class="d-flex align-items-center gap-2 mb-3 flex-wrap">
        <a href="{{ route('diary.index', ['date' => $day->copy()->subDay()->toDateString()]) }}" class="btn btn-sm btn-light"><i class="ri-arrow-left-s-line"></i></a>
        <form method="GET" class="d-flex gap-2"><input type="date" name="date" value="{{ $day->toDateString() }}" max="{{ \App\Services\DiaryRecorder::today() }}" class="form-control form-control-sm" onchange="this.form.submit()"></form>
        @unless ($isToday)<a href="{{ route('diary.index', ['date' => $day->copy()->addDay()->toDateString()]) }}" class="btn btn-sm btn-light"><i class="ri-arrow-right-s-line"></i></a>
            <a href="{{ route('diary.index') }}" class="btn btn-sm btn-soft-primary">Today</a>@endunless
        <span class="fw-semibold ms-2">{{ $day->format('l j F Y') }}</span>
        @if ($locked)<span class="badge bg-success-subtle text-success"><i class="ri-lock-line"></i> Approved by {{ $approval->approver?->name }} {{ $approval->approved_at->format('j M H:i') }}</span>
        @else<span class="badge bg-warning-subtle text-warning">Not yet approved</span>@endif
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Entries', 'value' => $entries->count(), 'sub' => $entries->pluck('activity_type')->unique()->count() . ' kinds of work', 'icon' => 'ri-book-open-line', 'tone' => 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Labour', 'value' => rtrim(rtrim(number_format($hours, 1), '0'), '.') . ' hours', 'sub' => $entries->flatMap->workers->pluck('name')->unique()->count() . ' people', 'icon' => 'ri-team-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Area worked', 'value' => Area::label($entries->sum('area_m2'), 'm2'), 'sub' => 'all entries added together', 'icon' => 'ri-map-2-line', 'tone' => 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'To check', 'value' => $entries->filter(fn ($e) => $e->review_flags)->count(), 'sub' => 'entries flagged for the supervisor', 'icon' => 'ri-flag-line', 'tone' => 'warning'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-4">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Planned work</h5><p class="text-muted fs-12 mb-0">From the crop profiles: what each running crop needs this week.</p></div>
                <div class="list-group list-group-flush">
                    @forelse ($plan as $p)
                        <div class="list-group-item bg-light-subtle"><a href="{{ route('crops.seasons.show', $p['season']) }}" class="fw-semibold">{{ $p['season']->name }}</a>
                            <div class="text-muted fs-12">{{ app(\App\Services\CropCalendar::class)->headline($p['status']) }}</div></div>
                        @foreach ($p['items'] as $it)
                            <div class="list-group-item d-flex align-items-center gap-2">
                                <i class="{{ $it['complete'] ? 'ri-checkbox-circle-fill text-success' : ($it['done'] ? 'ri-contrast-2-line text-warning' : 'ri-checkbox-blank-circle-line text-muted') }} fs-18"></i>
                                <div class="flex-grow-1"><div class="fs-13">{{ $it['activity']->name }}</div>
                                    <div class="text-muted fs-12">{{ $it['done'] }} of {{ $it['required'] }} this week{{ $it['done_today'] ? ' · done today' : '' }}</div></div>
                                @if (! $locked && ! $it['done_today'])@can('Create diary entry')<a class="btn btn-sm btn-soft-primary" href="{{ route('diary.create', ['date' => $day->toDateString(), 'season' => $p['season']->id, 'template' => $it['activity']->id]) }}">Record</a>@endcan @endif
                            </div>
                        @endforeach
                    @empty
                        <div class="list-group-item text-muted">No crop work planned for this day.</div>
                    @endforelse
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Last 14 days</h5></div>
                <div class="card-body d-flex flex-wrap gap-1">
                    @foreach ($recent as $r)
                        <a href="{{ route('diary.index', ['date' => $r['date']]) }}" class="text-center rounded border px-2 py-1 fs-12 {{ $r['date'] === $day->toDateString() ? 'border-primary' : '' }} {{ $r['approved'] ? 'bg-success-subtle' : ($r['entries'] ? 'bg-warning-subtle' : 'bg-danger-subtle') }}" style="min-width:52px" title="{{ $r['entries'] }} entries{{ $r['approved'] ? ', approved' : '' }}">
                            <div class="fw-semibold">{{ \Carbon\Carbon::parse($r['date'])->format('j M') }}</div><div>{{ $r['entries'] }}{!! $r['approved'] ? ' <i class="ri-lock-line"></i>' : '' !!}</div></a>
                    @endforeach
                    <div class="w-100 text-muted fs-12 mt-1">Green: approved · amber: entries waiting for approval · red: nothing recorded.</div>
                </div>
            </div>

            @can('Approve diary')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">{{ $locked ? 'Day approved' : 'Approve this day' }}</h5></div>
                    <div class="card-body">
                        @if ($locked)
                            <p class="fs-13">Approved by {{ $approval->approver?->name }} on {{ $approval->approved_at->format('j M Y H:i') }}. Changes to locked entries need a reason and are logged.</p>
                            <form method="POST" action="{{ route('diary.reopen') }}" class="d-flex gap-2">@csrf<input type="hidden" name="date" value="{{ $day->toDateString() }}">
                                <input name="reason" class="form-control form-control-sm" placeholder="Reason to reopen" required><button class="btn btn-sm btn-light">Reopen</button></form>
                        @else
                            <form method="POST" action="{{ route('diary.approve') }}">@csrf<input type="hidden" name="date" value="{{ $day->toDateString() }}">
                                <textarea name="notes" rows="2" class="form-control form-control-sm mb-2" placeholder="Supervisor's note (optional)"></textarea>
                                <button class="btn btn-sm btn-success">Approve and lock {{ $day->format('j M') }}</button></form>
                            @if ($entries->filter(fn ($e) => $e->review_flags)->isNotEmpty())<div class="text-warning fs-12 mt-2">{{ trans_choice('{1} 1 entry is flagged|[2,*] :count entries are flagged', $entries->filter(fn ($e) => $e->review_flags)->count()) }}; check before approving.</div>@endif
                        @endif
                    </div>
                </div>
            @endcan
        </div>

        <div class="col-xl-8">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Work recorded</h5></div>
                <div class="list-group list-group-flush">
                    @forelse ($entries as $e)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-2">
                                <div>
                                    <div class="fw-semibold">{{ $e->title }} <span class="badge bg-light text-muted">{{ $e->typeLabel() }}</span>
                                        @if ($e->is_late)<span class="badge bg-warning-subtle text-warning" title="{{ $e->late_reason }}">late</span>@endif</div>
                                    <div class="text-muted fs-12">{{ $e->start_time ? substr($e->start_time, 0, 5) . ($e->end_time ? '–' . substr($e->end_time, 0, 5) : '') . ' · ' : '' }}{{ $e->whereLabel() }}
                                        @if ($e->area_m2) · {{ $e->area_unit && $e->area_unit !== 'm2' ? Area::label($e->area_value, $e->area_unit) . ' (' . Area::label($e->area_m2, 'm2') . ')' : Area::label($e->area_m2, 'm2') }}@endif
                                        @if ($e->quantity !== null) · {{ rtrim(rtrim(number_format($e->quantity, 2), '0'), '.') }} {{ $e->quantity_unit }}@endif
                                        @if ($e->water_litres) · {{ number_format($e->water_litres) }} L water @endif</div>
                                </div>
                                <div class="text-nowrap">
                                    @can('Update diary entry')@if (! $locked || auth()->user()->can('Approve diary'))<a href="{{ route('diary.edit', $e) }}" class="btn btn-sm btn-light"><i class="ri-pencil-line"></i></a>@endif @endcan
                                </div>
                            </div>
                            @if ($e->workers->isNotEmpty())<div class="fs-13 mt-1"><i class="ri-user-line text-muted"></i> {{ $e->workers->map(fn ($w) => $w->name . ($w->hours !== null ? ' ' . rtrim(rtrim(number_format($w->hours, 1), '0'), '.') . 'h' : '') . ($w->units !== null ? ' · ' . rtrim(rtrim(number_format($w->units, 2), '0'), '.') . ' units' : ''))->implode(', ') }}</div>@endif
                            @if ($e->inputs->isNotEmpty())<div class="fs-13"><i class="ri-flask-line text-muted"></i> {{ $e->inputs->map(fn ($i) => trim($i->item . ' ' . ($i->quantity !== null ? rtrim(rtrim(number_format($i->quantity, 3), '0'), '.') : '') . ' ' . $i->unit . ($i->batch ? ' (batch ' . $i->batch . ')' : '')))->implode(', ') }}</div>@endif
                            @if ($e->notes)<div class="fs-13 text-muted">{{ $e->notes }}</div>@endif
                            @if ($e->photos->isNotEmpty())<div class="d-flex gap-1 mt-1">@foreach ($e->photos as $ph)<a href="{{ asset('storage/' . $ph->path) }}" target="_blank"><img src="{{ asset('storage/' . $ph->path) }}" alt="Photo" class="rounded" style="width:48px;height:48px;object-fit:cover"></a>@endforeach</div>@endif
                            @foreach ($e->voiceNotes as $vn)
                                <div class="mt-1 fs-12"><audio controls preload="none" src="{{ asset('storage/' . $vn->path) }}" style="height:28px;max-width:240px"></audio>
                                    @if ($vn->transcript)<div class="text-muted">“{{ $vn->transcript }}” @if ($vn->transcript_checked)<span class="text-success">· checked</span>@else<span class="text-warning">· typed by the phone, not yet checked</span>
                                        @can('Approve diary')<form method="POST" action="{{ route('diary.voice.check', $vn) }}" class="d-inline">@csrf<button class="btn btn-link btn-sm p-0 fs-12">Mark checked</button></form>@endcan @endif</div>@endif</div>
                            @endforeach
                            @if ($e->review_flags)<div class="fs-12 text-warning mt-1"><i class="ri-flag-line"></i> {{ collect($e->review_flags)->map(fn ($f) => DiaryEntry::FLAGS[$f] ?? $f)->implode(' · ') }}{{ $e->is_late && $e->late_reason ? ' — ' . $e->late_reason : '' }}</div>@endif
                            <div class="fs-11 text-muted mt-1">Recorded by {{ $e->recorder?->name ?? '—' }} at {{ $e->created_at->timezone(config('poultrilic.timezone'))->format('j M H:i') }}</div>
                        </div>
                    @empty
                        <div class="list-group-item text-muted py-4 text-center">Nothing recorded for {{ $day->format('j M Y') }} yet.</div>
                    @endforelse
                </div>
            </div>

            @if ($changes->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Changes to this day's entries</h5></div>
                    <div class="list-group list-group-flush">
                        @foreach ($changes as $c)
                            <div class="list-group-item fs-13"><span class="text-muted">{{ $c->created_at->timezone(config('poultrilic.timezone'))->format('j M H:i') }} · {{ $c->user?->name }} · {{ $c->action }}</span>
                                @if ($c->reason)<div>Reason: {{ $c->reason }}</div>@endif
                                @if ($c->action === 'updated')<div class="text-muted">{{ collect($c->changes)->map(fn ($v, $k) => str_replace('_', ' ', $k) . ': ' . ($v[0] ?? '—') . ' → ' . ($v[1] ?? '—'))->implode('; ') }}</div>
                                @else<div class="text-muted">Deleted: {{ $c->changes['title'] ?? '' }}</div>@endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
