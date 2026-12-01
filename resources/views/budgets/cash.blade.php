@extends('layouts.page')
@php $n = fn ($v) => '₦' . number_format((float) $v); $can = auth()->user()->can('Manage budgets'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-funds-line', 'title' => 'Cash-flow forecast, 13 weeks',
        'subtitle' => 'Starts from today\'s cash and bank balances, adds the farm\'s usual weekly cash in and out (average of the last 8 weeks) and the one-off items you expect.',
        'crumbs' => ['Budgets' => route('budgets.index'), 'Cash-flow forecast' => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    @if ($f['short'])<div class="alert alert-danger fs-13">Cash could fall below zero in the week of {{ $f['short']['start']->format('j M') }} ({{ $n($f['short']['closing']) }}).</div>@endif
    <div class="row g-3 mb-3">
        <div class="col-md-3">@include('partials.kpi', ['label' => 'Cash and bank now', 'value' => $n($f['opening']), 'sub' => 'from the accounts', 'icon' => 'ri-bank-line'])</div>
        <div class="col-md-3">@include('partials.kpi', ['label' => 'Usual cash in a week', 'value' => $n($f['rhythm']['in']), 'sub' => 'last 8 weeks', 'icon' => 'ri-arrow-down-circle-line', 'tone' => 'success'])</div>
        <div class="col-md-3">@include('partials.kpi', ['label' => 'Usual cash out a week', 'value' => $n($f['rhythm']['out']), 'sub' => 'last 8 weeks', 'icon' => 'ri-arrow-up-circle-line', 'tone' => 'warning'])</div>
        <div class="col-md-3">@include('partials.kpi', ['label' => 'Lowest point', 'value' => $f['lowest'] ? $n($f['lowest']['closing']) : '—', 'sub' => $f['lowest'] ? 'week of ' . $f['lowest']['start']->format('j M') : '', 'icon' => 'ri-arrow-down-line', 'tone' => ($f['lowest']['closing'] ?? 0) < 0 ? 'danger' : 'info'])</div>
    </div>
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0 fs-13">
                <thead class="table-light"><tr><th>Week</th><th class="text-end">Opening</th><th class="text-end">In</th><th class="text-end">Out</th><th class="text-end">Closing</th><th>One-off items</th></tr></thead>
                @foreach ($f['rows'] as $r)<tr class="{{ $r['closing'] < 0 ? 'table-danger' : '' }}"><td class="text-nowrap">{{ $r['start']->format('j M') }} – {{ $r['end']->format('j M') }}</td><td class="text-end">{{ $n($r['opening']) }}</td><td class="text-end text-success">{{ $n($r['in']) }}</td><td class="text-end text-danger">{{ $n($r['out']) }}</td><td class="text-end fw-semibold">{{ $n($r['closing']) }}</td>
                    <td class="fs-12">{{ $r['items']->map(fn ($i) => ($i->direction === 'in' ? '+' : '−') . $n($i->amount) . ' ' . $i->description)->implode('; ') }}</td></tr>@endforeach
            </table></div></div>
            <div class="row g-3">
                <div class="col-md-6"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">Customers owe us ({{ $n($f['owed_to_us']->sum('amount')) }})</h5></div>
                    <ul class="list-group list-group-flush fs-13">@forelse ($f['owed_to_us']->take(12) as $x)<li class="list-group-item d-flex justify-content-between"><span>{{ $x['what'] }}<div class="fs-11 {{ $x['due'] && $x['due']->lt(\Carbon\Carbon::parse($today)) ? 'text-danger' : 'text-muted' }}">due {{ $x['due']?->format('j M') ?? '—' }}</div></span><span>{{ $n($x['amount']) }}</span></li>@empty<li class="list-group-item text-muted">Nothing owed.</li>@endforelse</ul></div></div>
                <div class="col-md-6"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">We owe suppliers ({{ $n($f['we_owe']->sum('amount')) }})</h5></div>
                    <ul class="list-group list-group-flush fs-13">@forelse ($f['we_owe']->take(12) as $x)<li class="list-group-item d-flex justify-content-between"><span>{{ $x['what'] }}<div class="fs-11 text-muted">due {{ $x['due']?->format('j M') ?? '—' }}</div></span><span>{{ $n($x['amount']) }}</span></li>@empty<li class="list-group-item text-muted">Nothing owed.</li>@endforelse</ul></div></div>
            </div>
            <p class="fs-12 text-muted mt-2">These amounts are part of the farm's usual weekly rhythm. Add large or unusual ones as one-off items so the forecast shows when they land.</p>
        </div>
        <div class="col-xl-4">
            @if ($can)<div class="card"><div class="card-header"><h5 class="card-title mb-0">One-off item</h5></div>
                <form method="POST" action="{{ route('budgets.items.store') }}" class="card-body row g-2">@csrf
                    <div class="col-6"><input type="date" name="expected_on" value="{{ $today }}" class="form-control form-control-sm"></div>
                    <div class="col-6"><select name="direction" class="form-select form-select-sm"><option value="out">Money out</option><option value="in">Money in</option></select></div>
                    <div class="col-12"><input type="number" step="any" min="1" name="amount" class="form-control form-control-sm" placeholder="₦" required></div>
                    <div class="col-12"><input name="description" class="form-control form-control-sm" placeholder="e.g. 2,000 point-of-lay pullets; loan repayment" required></div>
                    <div class="col-12"><button class="btn btn-sm btn-success">Add</button></div>
                </form></div>@endif
            <div class="card"><div class="card-header"><h5 class="card-title mb-0">Expected one-off items</h5></div>
                <ul class="list-group list-group-flush fs-13">@forelse ($f['items'] as $i)<li class="list-group-item"><div class="d-flex justify-content-between"><span>{{ $i->expected_on->format('j M') }} · {{ $i->description }}</span><span class="{{ $i->direction === 'in' ? 'text-success' : 'text-danger' }}">{{ $i->direction === 'in' ? '+' : '−' }}{{ $n($i->amount) }}</span></div>
                    @if ($can)<div class="d-flex gap-1 mt-1"><form method="POST" action="{{ route('budgets.items.done', $i) }}">@csrf<button class="btn btn-sm btn-light py-0">Happened</button></form><form method="POST" action="{{ route('budgets.items.destroy', $i) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-light py-0 text-danger">Remove</button></form></div>@endif</li>@empty<li class="list-group-item text-muted">None.</li>@endforelse</ul></div>
        </div>
    </div>
@endsection
