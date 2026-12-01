@extends('layouts.page')
@php use App\Models\Risk; use App\Models\InsurancePolicy as IP; use App\Models\InsuranceClaim as IC; $can = auth()->user()->can('Manage risk and insurance'); $n = fn ($v) => '₦' . number_format((float) $v);
    $cell = fn ($l, $i) => ($s = $l * $i) >= 15 ? 'danger' : ($s >= 8 ? 'warning' : 'success'); $t = \Carbon\Carbon::parse($today); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-umbrella-line', 'title' => 'Risk and insurance', 'subtitle' => 'What could hurt the farm, how likely and how bad, what protects it, and the insurance behind it.',
        'crumbs' => ['Risk' => null], 'actions' => $can ? '<form method="POST" action="' . route('risk.starter') . '" class="d-inline">' . csrf_field() . '<button class="btn btn-sm btn-light"><i class="ri-magic-line"></i> Add common farm risks</button></form>' : ''])
    @include('risk._nav')
    <div class="row g-3">
        <div class="col-xl-4">
            <div class="card"><div class="card-header"><h5 class="card-title mb-0">Risk map</h5></div><div class="card-body">
                <table class="table table-bordered text-center mb-1 fs-12" style="table-layout:fixed">
                    @foreach (range(5, 1) as $l)<tr><th class="bg-light" style="width:2rem">{{ $l }}</th>@foreach (range(1, 5) as $i)<td class="bg-{{ $cell($l, $i) }}-subtle" style="height:2.6rem">@foreach ($grid[$l][$i] ?? [] as $r)<span class="badge bg-{{ $cell($l, $i) }}" title="{{ $r->title }}">{{ $r->id }}</span> @endforeach</td>@endforeach</tr>@endforeach
                    <tr><th></th>@foreach (range(1, 5) as $i)<th class="bg-light">{{ $i }}</th>@endforeach</tr>
                </table><div class="fs-11 text-muted">Up: how likely · across: how bad. Numbers are the risk numbers below.</div></div></div>
        </div>
        <div class="col-xl-8">
            <div class="card"><div class="card-header"><h5 class="card-title mb-0">Risk register</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($risks as $r)
                        <li class="list-group-item {{ $r->status === 'closed' ? 'text-muted' : '' }}"><div class="d-flex justify-content-between gap-2"><span><span class="badge bg-{{ ['high' => 'danger', 'medium' => 'warning', 'low' => 'success'][$r->band()] }} me-1">{{ $r->id }} · {{ $r->score() }}</span><strong>{{ $r->title }}</strong> <span class="text-muted">{{ Risk::CATEGORIES[$r->category] }} · {{ $r->status }}{{ $r->owner ? ' · ' . $r->owner : '' }}{{ $r->review_on ? ' · review ' . $r->review_on->format('j M') : '' }}</span></span>
                            @if ($can)<a href="#rk{{ $r->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a>@endif</div>
                            @if ($r->controls)<div class="fs-12"><span class="text-muted">Protects us:</span> {{ $r->controls }}</div>@endif @if ($r->actions)<div class="fs-12"><span class="text-muted">To do:</span> {{ $r->actions }}</div>@endif
                            @if ($can)<form method="POST" action="{{ route('risk.update', $r) }}" class="row g-1 mt-1 collapse" id="rk{{ $r->id }}">@csrf @method('PUT') @include('risk._risk-fields', ['r' => $r])<div class="col-12"><button class="btn btn-sm btn-primary">Save</button></div></form>@endif</li>
                    @empty
                        <li class="list-group-item text-muted">No risks recorded yet.</li>
                    @endforelse
                </ul>
                @if ($can)<form method="POST" action="{{ route('risk.store') }}" class="card-footer row g-1">@csrf @include('risk._risk-fields', ['r' => null])<div class="col-12"><button class="btn btn-sm btn-success">Add risk</button></div></form>@endif
            </div>
        </div>
        <div class="col-xl-7">
            <div class="card"><div class="card-header"><h5 class="card-title mb-0">Insurance policies</h5></div>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0 fs-13">
                    <thead class="table-light"><tr><th>Policy</th><th class="text-end">Sum insured</th><th class="text-end">Premium</th><th>Period</th><th></th></tr></thead>
                    @forelse ($policies as $p)
                        <tr class="{{ $p->ends_on->lt($t) ? 'text-muted' : '' }}"><td>{{ $p->label() }}@if ($p->covers)<div class="fs-11 text-muted">{{ str($p->covers)->limit(80) }}</div>@endif</td><td class="text-end">{{ $p->sum_insured ? $n($p->sum_insured) : '' }}</td><td class="text-end">{{ $p->premium ? $n($p->premium) : '' }}</td>
                            <td class="text-nowrap">{{ $p->starts_on->format('j M Y') }} – <span class="{{ $p->ends_on->lte($t->copy()->addDays(30)) && $p->ends_on->gte($t) ? 'text-warning fw-semibold' : '' }}">{{ $p->ends_on->format('j M Y') }}</span></td>
                            <td class="text-nowrap">@if ($p->document_path)<a href="{{ route('risk.policies.document', $p) }}"><i class="ri-file-download-line"></i></a>@endif @if ($can)<a href="#po{{ $p->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a>@endif</td></tr>
                        @if ($can)<tr class="collapse" id="po{{ $p->id }}"><td colspan="5"><form method="POST" action="{{ route('risk.policies.update', $p) }}" enctype="multipart/form-data" class="row g-1">@csrf @method('PUT') @include('risk._policy-fields', ['p' => $p])<div class="col-12"><button class="btn btn-sm btn-primary">Save</button></div></form></td></tr>@endif
                    @empty
                        <tr><td colspan="5" class="text-muted text-center">No policies recorded.</td></tr>
                    @endforelse
                </table></div>
                @if ($can)<form method="POST" action="{{ route('risk.policies.store') }}" enctype="multipart/form-data" class="card-footer row g-1">@csrf @include('risk._policy-fields', ['p' => null])<div class="col-12"><button class="btn btn-sm btn-success">Add policy</button></div></form>@endif
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card"><div class="card-header"><h5 class="card-title mb-0">Claims</h5></div>
                <ul class="list-group list-group-flush fs-13">@forelse ($claims as $c)<li class="list-group-item d-flex justify-content-between"><a href="{{ route('risk.claim', $c) }}">{{ $c->number }} · {{ $c->incident_on->format('j M Y') }} · {{ $c->policy->insurer }}</a><span>{{ IC::STATUSES[$c->status] }} · {{ $n($c->status === 'paid' ? $c->amount_paid : $c->amount_claimed) }}</span></li>@empty<li class="list-group-item text-muted">No claims.</li>@endforelse</ul>
                @if ($can && $policies->isNotEmpty())
                    <form method="POST" action="{{ route('risk.claims.store') }}" class="card-footer row g-1">@csrf <input type="hidden" name="status" value="draft">
                        <div class="col-12 fs-12 fw-semibold">New claim</div>
                        <div class="col-7"><select name="insurance_policy_id" class="form-select form-select-sm">@foreach ($policies as $p)<option value="{{ $p->id }}">{{ $p->label() }}</option>@endforeach</select></div>
                        <div class="col-5"><input type="date" name="incident_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-12"><select name="loss_event_id" class="form-select form-select-sm"><option value="">Loss case…</option>@foreach ($losses as $l)<option value="{{ $l->id }}">{{ $l->number }} · {{ $l->label() }} · {{ $n($l->value) }}</option>@endforeach</select></div>
                        <div class="col-6"><select name="flock_id" class="form-select form-select-sm"><option value="">Flock…</option>@foreach ($flocks as $f)<option value="{{ $f->id }}">{{ $f->display_name }}</option>@endforeach</select></div>
                        <div class="col-6"><select name="crop_season_id" class="form-select form-select-sm"><option value="">Crop season…</option>@foreach ($seasons as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                        <div class="col-12"><textarea name="description" rows="2" class="form-control form-control-sm" placeholder="What happened" required></textarea></div>
                        <div class="col-6"><input type="number" step="any" min="0" name="amount_claimed" class="form-control form-control-sm" placeholder="Claiming ₦" required></div>
                        <div class="col-6"><button class="btn btn-sm btn-success w-100">Start claim</button></div>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endsection
