@extends('layouts.page')
@php $n = fn ($v) => ($v < -0.004 ? '−' : '') . number_format(abs($v), 2); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-scales-line', 'title' => 'Balance sheet', 'subtitle' => 'What the farm has, what it owes, and the owner\'s stake, at a date.',
        'crumbs' => ['Accounts' => route('accounts.index'), 'Balance sheet' => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    @include('accounts._nav')
    <form method="GET" class="d-flex gap-1 mb-3 d-print-none"><label class="align-self-center fs-13 me-1">As at</label><input type="date" name="as_at" value="{{ $asAt }}" class="form-control form-control-sm w-auto"><button class="btn btn-sm btn-light"><i class="ri-search-line"></i></button></form>
    @unless ($bs['balanced'])<div class="alert alert-danger">The balance sheet does not balance. Use "Re-check postings" on the Accounts page.</div>@endunless
    <div class="row g-3">
        @foreach (['assets' => 'What the farm has', 'liabilities' => 'What the farm owes'] as $part => $title)
            <div class="col-xl-6">
                <div class="card h-100">
                    <div class="card-header"><h5 class="card-title mb-0">{{ $title }}</h5></div>
                    <table class="table table-sm mb-0">
                        @forelse ($bs[$part] as $r)
                            <tr><td><a href="{{ route('accounts.ledger', [$r['account'], 'to' => $asAt]) }}" class="text-body">{{ $r['account']->name }}</a></td><td class="text-end">{{ $n($r['balance']) }}</td></tr>
                        @empty
                            <tr><td class="text-muted">Nothing.</td><td></td></tr>
                        @endforelse
                        <tr class="fw-semibold"><td>Total</td><td class="text-end">₦{{ $n($bs['total_' . $part]) }}</td></tr>
                        @if ($part === 'liabilities')
                            <tr class="table-light"><td colspan="2" class="fw-semibold">Owner's stake</td></tr>
                            @foreach ($bs['equity'] as $r)
                                <tr><td><a href="{{ route('accounts.ledger', [$r['account'], 'to' => $asAt]) }}" class="text-body">{{ $r['account']->name }}</a></td><td class="text-end">{{ $n($r['balance']) }}</td></tr>
                            @endforeach
                            <tr><td>Profit of earlier years</td><td class="text-end">{{ $n($bs['profit_earlier']) }}</td></tr>
                            <tr><td>Profit this year</td><td class="text-end">{{ $n($bs['profit_year']) }}</td></tr>
                            <tr class="fw-semibold"><td>Total owner's stake</td><td class="text-end">₦{{ $n($bs['total_equity']) }}</td></tr>
                            <tr class="fw-bold"><td>Owes + owner's stake</td><td class="text-end">₦{{ $n($bs['total_liabilities'] + $bs['total_equity']) }}</td></tr>
                        @endif
                    </table>
                </div>
            </div>
        @endforeach
    </div>
    <div class="card mt-3"><div class="card-body fs-13">
        <h6>Checked against the farm records</h6>
        @foreach ($checks as $c)<div>{{ $c['label'] }}: ₦{{ $n($c['ledger']) }} @if ($c['ok'])<span class="text-success">agrees</span>@else<span class="text-danger">records say ₦{{ $n($c['records']) }}</span>@endif</div>@endforeach
    </div></div>
@endsection
