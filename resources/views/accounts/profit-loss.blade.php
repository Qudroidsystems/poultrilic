@extends('layouts.page')
@php
    $n = fn ($v) => abs($v) < 0.005 ? '—' : (($v < 0 ? '−' : '') . number_format(abs($v)));
    $cols = $pl['columns'];
    $used = collect($cols)->keys()->filter(fn ($k) => abs($pl['totals'][$k]['income']) + abs($pl['totals'][$k]['expense']) >= 0.005)->values();
    $used = $used->isEmpty() ? collect(['general']) : $used;
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-line-chart-line', 'title' => 'Profit and loss',
        'subtitle' => 'Income less expenses for the period, by enterprise. Costs are counted when they are used: store goods when issued, feed when it arrives, services when billed.',
        'crumbs' => ['Accounts' => route('accounts.index'), 'Profit and loss' => null],
        'actions' => '<a href="' . route('accounts.profit-loss', ['from' => $from, 'to' => $to, 'format' => 'csv']) . '" class="btn btn-sm btn-light"><i class="ri-file-excel-2-line"></i> CSV</a> <button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    @include('accounts._nav')
    <div class="card">
        <div class="card-header d-print-none"><form method="GET" class="d-flex flex-wrap gap-1">
            <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm w-auto"><input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm w-auto"><button class="btn btn-sm btn-light"><i class="ri-search-line"></i></button>
            @php $t = \Carbon\Carbon::parse($to); @endphp
            <a class="btn btn-sm btn-link" href="?from={{ $t->copy()->startOfMonth()->toDateString() }}&to={{ $t->copy()->endOfMonth()->toDateString() }}">This month</a>
            <a class="btn btn-sm btn-link" href="?from={{ $t->copy()->subMonthNoOverflow()->startOfMonth()->toDateString() }}&to={{ $t->copy()->subMonthNoOverflow()->endOfMonth()->toDateString() }}">Last month</a>
            <a class="btn btn-sm btn-link" href="?from={{ $t->copy()->startOfYear()->toDateString() }}&to={{ $to }}">Year to date</a>
        </form></div>
        <div class="card-body pb-0 d-none d-print-block"><h5>Profit and loss, {{ \Carbon\Carbon::parse($from)->format('j M Y') }} – {{ \Carbon\Carbon::parse($to)->format('j M Y') }}</h5></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Account</th>@foreach ($used as $k)<th class="text-end">{{ $cols[$k] }}</th>@endforeach<th class="text-end">Total (₦)</th></tr></thead>
                <tbody>
                    <tr class="table-light"><td colspan="{{ $used->count() + 2 }}" class="fw-semibold">Income</td></tr>
                    @forelse ($pl['income'] as $r)
                        <tr><td><a href="{{ route('accounts.ledger', [$r['account'], 'from' => $from, 'to' => $to]) }}" class="text-body">{{ $r['account']->name }}</a></td>@foreach ($used as $k)<td class="text-end">{{ $n($r['by'][$k]) }}</td>@endforeach<td class="text-end">{{ $n($r['total']) }}</td></tr>
                    @empty
                        <tr><td colspan="{{ $used->count() + 2 }}" class="text-muted">No income in this period.</td></tr>
                    @endforelse
                    <tr class="fw-semibold"><td>Total income</td>@foreach ($used as $k)<td class="text-end">{{ $n($pl['totals'][$k]['income']) }}</td>@endforeach<td class="text-end">{{ $n($pl['totals']['all']['income']) }}</td></tr>
                    <tr class="table-light"><td colspan="{{ $used->count() + 2 }}" class="fw-semibold">Expenses</td></tr>
                    @forelse ($pl['expense'] as $r)
                        <tr><td><a href="{{ route('accounts.ledger', [$r['account'], 'from' => $from, 'to' => $to]) }}" class="text-body">{{ $r['account']->name }}</a></td>@foreach ($used as $k)<td class="text-end">{{ $n($r['by'][$k]) }}</td>@endforeach<td class="text-end">{{ $n($r['total']) }}</td></tr>
                    @empty
                        <tr><td colspan="{{ $used->count() + 2 }}" class="text-muted">No expenses in this period.</td></tr>
                    @endforelse
                    <tr class="fw-semibold"><td>Total expenses</td>@foreach ($used as $k)<td class="text-end">{{ $n($pl['totals'][$k]['expense']) }}</td>@endforeach<td class="text-end">{{ $n($pl['totals']['all']['expense']) }}</td></tr>
                </tbody>
                <tfoot><tr class="fw-bold fs-15"><td>{{ $pl['totals']['all']['profit'] < 0 ? 'Loss' : 'Profit' }}</td>
                    @foreach ($used as $k)<td class="text-end {{ $pl['totals'][$k]['profit'] < 0 ? 'text-danger' : 'text-success' }}">{{ $n($pl['totals'][$k]['profit']) }}</td>@endforeach
                    <td class="text-end {{ $pl['totals']['all']['profit'] < 0 ? 'text-danger' : 'text-success' }}">{{ $n($pl['totals']['all']['profit']) }}</td></tr></tfoot>
            </table>
        </div>
        <div class="card-footer fs-12 text-muted">"General farm" holds costs shared by the whole farm (security, office, transport, repairs) and anything not tagged to an enterprise. Profit by enterprise is before those shared costs.</div>
    </div>
@endsection
