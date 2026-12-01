@extends('layouts.page')
@php use App\Models\InsuranceClaim as IC; $can = auth()->user()->can('Manage risk and insurance'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-file-shield-2-line', 'title' => $c->number . ' · ' . $c->policy->label(), 'subtitle' => 'Incident ' . $c->incident_on->format('j M Y') . ' · ' . IC::STATUSES[$c->status],
        'crumbs' => ['Risk' => route('risk.index'), $c->number => null], 'actions' => '<a href="' . route('risk.evidence', $c) . '" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Evidence pack</a>'])
    <form method="POST" action="{{ route('risk.claims.update', $c) }}" class="card">@csrf @method('PUT')
        <div class="card-body row g-2">
            <div class="col-md-6"><label class="form-label">Policy</label><select name="insurance_policy_id" class="form-select form-select-sm" @disabled(! $can)>@foreach ($policies as $p)<option value="{{ $p->id }}" @selected($p->id === $c->insurance_policy_id)>{{ $p->label() }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Incident</label><input type="date" name="incident_on" value="{{ $c->incident_on->toDateString() }}" max="{{ $today }}" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select form-select-sm">@foreach (IC::STATUSES as $k => $l)<option value="{{ $k }}" @selected($c->status === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-4"><select name="loss_event_id" class="form-select form-select-sm"><option value="">Loss case…</option>@foreach ($losses as $l)<option value="{{ $l->id }}" @selected($l->id === $c->loss_event_id)>{{ $l->number }} · {{ $l->label() }}</option>@endforeach</select></div>
            <div class="col-md-4"><select name="flock_id" class="form-select form-select-sm"><option value="">Flock…</option>@foreach ($flocks as $f)<option value="{{ $f->id }}" @selected($f->id === $c->flock_id)>{{ $f->display_name }}</option>@endforeach</select></div>
            <div class="col-md-4"><select name="crop_season_id" class="form-select form-select-sm"><option value="">Crop season…</option>@foreach ($seasons as $s)<option value="{{ $s->id }}" @selected($s->id === $c->crop_season_id)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-12"><textarea name="description" rows="3" class="form-control form-control-sm" required>{{ $c->description }}</textarea></div>
            <div class="col-md-3"><label class="form-label">Claimed ₦</label><input type="number" step="any" min="0" name="amount_claimed" value="{{ $c->amount_claimed }}" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label">Submitted on</label><input type="date" name="submitted_on" value="{{ $c->submitted_on?->toDateString() }}" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label">Paid ₦</label><input type="number" step="any" min="0" name="amount_paid" value="{{ $c->amount_paid }}" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label">Paid on</label><input type="date" name="paid_on" value="{{ $c->paid_on?->toDateString() }}" class="form-control form-control-sm"></div>
            <div class="col-md-4"><select name="paid_into_account_id" class="form-select form-select-sm"><option value="">Paid into…</option>@foreach ($money as $a)<option value="{{ $a->id }}" @selected($a->id === $c->paid_into_account_id)>{{ $a->code }} {{ $a->name }}</option>@endforeach</select></div>
            <div class="col-md-4"><input name="reference" value="{{ $c->reference }}" class="form-control form-control-sm" placeholder="Insurer's claim reference"></div>
            <div class="col-12"><textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="Notes: loss adjuster visit, documents sent…">{{ $c->notes }}</textarea></div>
        </div>
        @if ($can)<div class="card-footer"><button class="btn btn-sm btn-primary">Save</button> <span class="fs-11 text-muted">When marked paid, the money is posted to the accounts as other income.</span></div>@endif
    </form>
@endsection
