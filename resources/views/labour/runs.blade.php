@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-wallet-3-line', 'title' => 'Pay runs', 'subtitle' => 'Work out everyone\'s pay for a period, check it, approve it, then record each payment.', 'crumbs' => ['Labour' => route('labour.index'), 'Pay runs' => null]])
    @include('labour._nav')
    <div class="row g-3">
        <div class="col-xl-8"><div class="card"><div class="table-responsive">
            <table class="table table-sm align-middle mb-0 fs-13">
                <thead class="table-light"><tr><th>Pay run</th><th>Period</th><th>Status</th><th class="text-end">Gross</th><th class="text-end">Net</th></tr></thead>
                @forelse ($runs as $r)<tr><td><a href="{{ route('labour.run', $r) }}" class="fw-medium">{{ $r->number }}</a></td><td>{{ $r->period_from->format('j M') }} – {{ $r->period_to->format('j M Y') }}</td><td>{{ $r->status }}</td><td class="text-end">₦{{ number_format($r->lines_sum_gross) }}</td><td class="text-end">₦{{ number_format($r->lines_sum_net) }}</td></tr>
                @empty<tr><td colspan="5" class="text-muted text-center">No pay runs yet.</td></tr>@endforelse
            </table></div></div></div>
        <div class="col-xl-4"><div class="card"><div class="card-header"><h5 class="card-title mb-0">New pay run</h5></div>
            <form method="POST" action="{{ route('labour.runs.store') }}" class="card-body row g-2">@csrf
                <div class="col-6"><label class="form-label">From</label><input type="date" name="period_from" value="{{ $suggestFrom }}" class="form-control form-control-sm"></div>
                <div class="col-6"><label class="form-label">To</label><input type="date" name="period_to" value="{{ $suggestTo }}" class="form-control form-control-sm"></div>
                <div class="col-12"><button class="btn btn-sm btn-primary">Work out pay</button></div>
                <div class="col-12 fs-11 text-muted">Monthly salaries pro rata for the days in the period; daily staff from attendance; task staff from approved tickets; less advances and the deductions on each person's record.</div>
            </form></div></div>
    </div>
@endsection
