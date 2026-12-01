@extends('layouts.page')
@php use App\Models\Worker; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-hand-coin-line', 'title' => 'Pay advances', 'subtitle' => 'Money given before payday. It is charged to labour when given and taken off the next pay run (as much as the pay allows; the rest the time after).',
        'crumbs' => ['Labour' => route('labour.index'), 'Advances' => null]])
    @include('labour._nav')
    <div class="row g-3">
        <div class="col-xl-8"><div class="card"><div class="table-responsive">
            <table class="table table-sm align-middle mb-0 fs-13">
                <thead class="table-light"><tr><th>Date</th><th>Worker</th><th class="text-end">Given</th><th class="text-end">Deducted</th><th class="text-end">Still owed</th><th>How</th></tr></thead>
                @forelse ($advances as $a)<tr><td>{{ $a->given_on->format('j M Y') }}</td><td>{{ $a->worker->name }}</td><td class="text-end">₦{{ number_format($a->amount) }}</td><td class="text-end">₦{{ number_format($a->deducted) }}</td><td class="text-end fw-medium">₦{{ number_format($a->amount - $a->deducted) }}</td><td>{{ Worker::PAY_METHODS[$a->method] ?? $a->method }}{{ $a->reference ? ' · ' . $a->reference : '' }}</td></tr>
                @empty<tr><td colspan="6" class="text-muted text-center">No advances.</td></tr>@endforelse
            </table></div></div></div>
        <div class="col-xl-4"><div class="card"><div class="card-header"><h5 class="card-title mb-0">Give an advance</h5></div>
            <form method="POST" action="{{ route('labour.advances.store') }}" class="card-body row g-2">@csrf
                <div class="col-12"><select name="worker_id" class="form-select form-select-sm">@foreach ($workers as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select></div>
                <div class="col-6"><input type="date" name="given_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                <div class="col-6"><input type="number" step="any" min="1" name="amount" class="form-control form-control-sm" placeholder="₦" required></div>
                <div class="col-6"><select name="method" class="form-select form-select-sm">@foreach (Worker::PAY_METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div class="col-6"><input name="reference" class="form-control form-control-sm" placeholder="Reference"></div>
                <div class="col-12"><input name="notes" class="form-control form-control-sm" placeholder="Reason"></div>
                <div class="col-12"><button class="btn btn-sm btn-success">Save</button></div>
            </form></div></div>
    </div>
@endsection
