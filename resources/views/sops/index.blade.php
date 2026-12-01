@extends('layouts.page')
@php use App\Models\Sop; use App\Models\DiaryEntry; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-book-open-line', 'title' => 'Procedures (SOPs)',
        'subtitle' => 'How each job is done on this farm, version by version, with translations and who has been trained. High-risk work (spraying, vaccinating, treating birds) can only be recorded for staff trained on the procedure in force.',
        'crumbs' => ['Procedures' => null],
        'actions' => auth()->user()->can('Manage SOPs') ? '<form method="POST" action="' . route('sops.starter') . '" class="d-inline">' . csrf_field() . '<button class="btn btn-sm btn-success"><i class="ri-magic-line"></i> Add starter drafts</button></form>' : ''])
    @include('sops._nav')
    <div class="alert alert-{{ $rule === 2 ? 'info' : 'warning' }} fs-13">Competency rule: {{ [2 => 'work covered by a high-risk procedure is refused for anyone not trained on it', 1 => 'untrained staff on high-risk work are flagged for the supervisor', 0 => 'off'][$rule] }} (change it in Prices & Costs).</div>
    @foreach ($refresh as $r)<div class="alert alert-warning fs-13 py-2 mb-2">{{ $r->worker->name }}: training on {{ $r->sop->code }} {{ $r->sop->title }} {{ $r->valid_until->isPast() ? 'ran out' : 'runs out' }} {{ $r->valid_until->format('j M Y') }}. Arrange a refresher.</div>@endforeach
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Code</th><th>Procedure</th><th>Covers</th><th>In force</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($sops as $s)
                                @php $cur = $s->versions->firstWhere('status', 'approved'); $draft = $s->versions->firstWhere('status', 'draft'); @endphp
                                <tr class="{{ $s->active ? '' : 'text-muted' }}"><td>{{ $s->code }}</td><td><a href="{{ route('sops.show', $s) }}" class="fw-medium">{{ $s->title }}</a><div class="fs-11 text-muted">{{ Sop::CATEGORIES[$s->category] ?? $s->category }}</div></td>
                                    <td class="fs-12">{{ collect($s->activity_types)->map(fn ($a) => DiaryEntry::TYPES[$a] ?? $a)->implode(', ') }}</td>
                                    <td>{{ $cur ? 'v' . $cur->version . ' · ' . $cur->approved_on?->format('j M Y') : '—' }}@if ($draft)<div class="fs-11 text-warning">draft v{{ $draft->version }} waiting for approval</div>@endif</td>
                                    <td>@if ($s->high_risk)<span class="badge bg-danger-subtle text-danger">training required</span>@endif</td></tr>
                            @empty
                                <tr><td colspan="5" class="text-muted text-center">No procedures yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            @can('Manage SOPs')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">New procedure</h5></div>
                    <form method="POST" action="{{ route('sops.store') }}" class="card-body row g-2">@csrf
                        @include('sops._fields', ['s' => null])
                        <div class="col-12"><textarea name="body" rows="8" class="form-control form-control-sm" placeholder="Steps, one per line" required></textarea></div>
                        <div class="col-12"><button class="btn btn-sm btn-success">Save as draft</button></div>
                    </form>
                </div>
            @endcan
        </div>
    </div>
@endsection
