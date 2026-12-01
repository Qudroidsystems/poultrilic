@extends('layouts.page')
@php use App\Models\Sop; use App\Models\DiaryEntry; use App\Models\TrainingRecord as TR; $u = auth()->user(); $badge = ['valid' => 'success', 'expiring' => 'warning', 'expired' => 'danger', 'failed' => 'danger', 'none' => 'secondary']; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-book-open-line', 'title' => $sop->code . ' · ' . $sop->title,
        'subtitle' => (Sop::CATEGORIES[$sop->category] ?? '') . ($sop->activity_types ? ' · covers ' . collect($sop->activity_types)->map(fn ($a) => strtolower(DiaryEntry::TYPES[$a] ?? $a))->implode(', ') : '') . ($sop->high_risk ? ' · training required' : '') . ' · refresher every ' . $sop->refresh_months . ' months',
        'crumbs' => ['Procedures' => route('sops.index'), $sop->code => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">{{ $current ? 'Version ' . $current->version . ' (in force since ' . $current->approved_on?->format('j M Y') . ', approved by ' . $current->approver?->name . ')' : 'No approved version yet' }}</h5></div>
                @if ($current)
                    <ul class="nav nav-tabs px-3 pt-2 fs-13">
                        <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#lang-en">English</a></li>
                        @foreach ($current->translations as $t)<li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#lang-{{ $t->language }}">{{ Sop::LANGUAGES[$t->language] }}{{ $t->checked_by ? '' : ' (unchecked)' }}</a></li>@endforeach
                    </ul>
                    <div class="tab-content card-body">
                        <div class="tab-pane active" id="lang-en" style="white-space:pre-line">{{ $current->body }}</div>
                        @foreach ($current->translations as $t)<div class="tab-pane" id="lang-{{ $t->language }}"><div style="white-space:pre-line">{{ $t->body }}</div><p class="fs-12 text-muted mt-2">Translated by {{ $t->translated_by ?: '—' }}{{ $t->checked_by ? ' · checked by ' . $t->checked_by . ' on ' . $t->checked_on?->format('j M Y') : ' · not yet checked by a native speaker' }}</p></div>@endforeach
                    </div>
                @endif
            </div>
            @if ($draft)
                <div class="card border-warning">
                    <div class="card-header d-flex justify-content-between align-items-center"><h5 class="card-title mb-0">Draft version {{ $draft->version }}{{ $draft->changes ? ': ' . $draft->changes : '' }}</h5>
                        @can('Approve SOPs')<form method="POST" action="{{ route('sops.approve', $draft) }}">@csrf<button class="btn btn-sm btn-success">Approve and put in force</button></form>@endcan</div>
                    <div class="card-body" style="white-space:pre-line">{{ $draft->body }}</div>
                </div>
            @endif
            @can('Manage SOPs')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">{{ $draft ? 'Edit the draft' : 'Write a new version' }}</h5></div>
                    <form method="POST" action="{{ route('sops.versions.store', $sop) }}" class="card-body row g-2">@csrf
                        <div class="col-12"><textarea name="body" rows="10" class="form-control form-control-sm" required>{{ ($draft ?? $current)?->body }}</textarea></div>
                        <div class="col-12"><input name="changes" value="{{ $draft?->changes }}" class="form-control form-control-sm" placeholder="What changed"></div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">Save draft</button> <span class="fs-11 text-muted">Staff keep seeing the version in force until the draft is approved.</span></div>
                    </form>
                </div>
                @if ($current)
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Translation of version {{ $current->version }}</h5><p class="fs-12 text-muted mb-0">Have a native speaker check every translation before staff rely on it.</p></div>
                        <form method="POST" action="{{ route('sops.translate', $current) }}" class="card-body row g-2">@csrf
                            <div class="col-4"><select name="language" class="form-select form-select-sm">@foreach (Sop::LANGUAGES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                            <div class="col-4"><input name="translated_by" class="form-control form-control-sm" placeholder="Translated by"></div>
                            <div class="col-4"><input name="checked_by" class="form-control form-control-sm" placeholder="Checked by"></div>
                            <div class="col-12"><textarea name="body" rows="6" class="form-control form-control-sm" required></textarea></div>
                            <div class="col-12"><button class="btn btn-sm btn-light">Save translation</button></div>
                        </form>
                    </div>
                @endif
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Details</h5></div>
                    <form method="POST" action="{{ route('sops.update', $sop) }}" class="card-body row g-2">@csrf @method('PUT') @include('sops._fields', ['s' => $sop])
                        <div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check form-check-inline fs-12"><input type="checkbox" name="active" value="1" class="form-check-input" @checked($sop->active)> in use</label><button class="btn btn-sm btn-light">Save</button></div></form>
                </div>
            @endcan
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Version history</h5></div>
                <ul class="list-group list-group-flush fs-13">@foreach ($sop->versions as $v)<li class="list-group-item">v{{ $v->version }} · {{ $v->status }}{{ $v->approved_on ? ' · approved ' . $v->approved_on->format('j M Y') . ' by ' . $v->approver?->name : '' }}{{ $v->changes ? ' · ' . $v->changes : '' }}</li>@endforeach</ul>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Who is trained</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($workers as $w)
                        @php $st = $statuses[$w->id]; @endphp
                        <li class="list-group-item d-flex justify-content-between"><span>{{ $w->name }} <span class="text-muted fs-12">{{ $w->job_title }}</span></span>
                            <span><span class="badge bg-{{ $badge[$st['status']] }}-subtle text-{{ $badge[$st['status']] }}">{{ $st['status'] === 'none' ? 'not trained' : $st['status'] }}</span>{{ $st['record']?->valid_until ? ' to ' . $st['record']->valid_until->format('j M Y') : '' }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">Add staff on the <a href="{{ route('staff.index') }}">staff list</a> first.</li>
                    @endforelse
                </ul>
            </div>
            @can('Record training')
                @if ($workers->isNotEmpty())
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Record training</h5></div>
                        <form method="POST" action="{{ route('sops.train') }}" class="card-body row g-2">@csrf <input type="hidden" name="sop_id" value="{{ $sop->id }}">
                            <div class="col-12"><select name="worker_ids[]" multiple size="5" class="form-select form-select-sm" required>@foreach ($workers as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select></div>
                            <div class="col-6"><input type="date" name="trained_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                            <div class="col-6"><input name="trainer" class="form-control form-control-sm" placeholder="Trainer"></div>
                            <div class="col-12"><select name="method" class="form-select form-select-sm">@foreach (TR::METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                            <div class="col-12"><input type="hidden" name="passed" value="0"><label class="form-check fs-12"><input type="checkbox" name="passed" value="1" class="form-check-input" checked> Passed (can now do the work)</label></div>
                            <div class="col-12"><input name="notes" class="form-control form-control-sm" placeholder="Notes"></div>
                            <div class="col-12"><button class="btn btn-sm btn-success">Save</button>@unless ($current)<span class="fs-11 text-warning ms-1">No approved version yet.</span>@endunless</div>
                        </form>
                    </div>
                @endif
            @endcan
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Training history</h5></div>
                <ul class="list-group list-group-flush fs-13">@forelse ($records as $r)<li class="list-group-item">{{ $r->trained_on->format('j M Y') }} · {{ $r->worker->name }} · {{ $r->passed ? 'passed' : 'not passed' }}{{ $r->version ? ' · v' . $r->version->version : '' }}{{ $r->trainer ? ' · by ' . $r->trainer : '' }}</li>@empty<li class="list-group-item text-muted">None yet.</li>@endforelse</ul>
            </div>
        </div>
    </div>
@endsection
