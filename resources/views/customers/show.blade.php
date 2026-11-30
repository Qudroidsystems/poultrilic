@extends('layouts.page')
@php
    use App\Services\CustomerStatement;
    $st = $statement;
    $actions = '<a href="' . route('customers.statement', [$customer, 'from' => $from, 'to' => $to]) . '" target="_blank" class="btn btn-sm btn-light"><i class="ri-file-pdf-line"></i> Statement PDF</a>';
    if (auth()->user()->can('Create orders')) {
        $actions = '<a href="' . route('orders.create', ['customer' => $customer->id]) . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> New order</a> ' . $actions;
    }
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-user-star-line', 'title' => $customer->name,
        'subtitle' => $customer->kindLabel() . ($customer->contact_person ? ' · ' . $customer->contact_person : '') . ($customer->phone ? ' · ' . $customer->phone : '') . ($customer->address ? ' · ' . $customer->address : ''),
        'crumbs' => ['Customers' => route('customers.index'), $customer->name => null], 'actions' => $actions,
        'pills' => array_filter([e($customer->termsLabel()), $customer->active ? null : '<span class="text-danger">inactive</span>'])])

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Owes now', 'value' => '₦' . number_format($credit['owed']), 'sub' => $credit['overdue'] > 0 ? '<span class="text-danger">₦' . number_format($credit['overdue']) . ' overdue</span>' : 'nothing overdue', 'icon' => 'ri-money-dollar-circle-line', 'tone' => $credit['overdue'] > 0 ? 'danger' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Credit limit', 'value' => $credit['limit'] === null ? 'None' : '₦' . number_format($credit['limit']), 'sub' => $credit['limit'] === null ? 'orders are not checked' : ($credit['available'] >= 0 ? '₦' . number_format($credit['available']) . ' still available' : '<span class="text-danger">₦' . number_format(-$credit['available']) . ' over</span>'), 'icon' => 'ri-shield-check-line', 'tone' => 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Confirmed, not yet sent', 'value' => '₦' . number_format($credit['committed']), 'sub' => 'counts against the limit', 'icon' => 'ri-inbox-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Billed in period', 'value' => '₦' . number_format($st['invoiced']), 'sub' => '₦' . number_format($st['paid']) . ' received', 'icon' => 'ri-bill-line', 'tone' => 'warning'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center gap-2"><h5 class="card-title mb-0 flex-grow-1">Statement</h5>
                    <form method="GET" class="d-flex gap-1"><input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm"><input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm"><button class="btn btn-sm btn-light"><i class="ri-search-line"></i></button></form></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Date</th><th>Reference</th><th>Details</th><th class="text-end">Invoiced</th><th class="text-end">Paid</th><th class="text-end">Balance</th></tr></thead>
                        <tbody>
                            <tr class="table-light"><td colspan="5">Balance brought forward at {{ \Carbon\Carbon::parse($from)->format('j M Y') }}</td><td class="text-end fw-medium">₦{{ number_format($st['opening'], 2) }}</td></tr>
                            @forelse ($st['rows'] as $r)
                                <tr><td class="text-nowrap">{{ $r['date']->format('j M Y') }}</td><td class="text-nowrap"><a href="{{ $r['url'] }}">{{ $r['ref'] }}</a></td><td>{{ $r['detail'] }}</td>
                                    <td class="text-end">{{ $r['debit'] ? number_format($r['debit'], 2) : '' }}</td><td class="text-end text-success">{{ $r['credit'] ? number_format($r['credit'], 2) : '' }}</td>
                                    <td class="text-end">{{ number_format($r['balance'], 2) }}</td></tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-3">Nothing in this period.</td></tr>
                            @endforelse
                            <tr class="fw-semibold"><td colspan="5">Balance at {{ \Carbon\Carbon::parse($to)->format('j M Y') }}</td><td class="text-end">₦{{ number_format($st['closing'], 2) }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Recent orders</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Order</th><th>Date</th><th>Products</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Balance</th></tr></thead>
                        <tbody>
                            @forelse ($orders as $o)
                                <tr><td><a href="{{ route('orders.show', $o) }}">{{ $o->order_number }}</a></td><td>{{ $o->ordered_on->format('j M') }}</td>
                                    <td>{{ $o->lines->map(fn ($l) => $l->product->name)->unique()->implode(', ') }}</td>
                                    <td><span class="badge bg-{{ $o->statusBadge() }}-subtle text-{{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span></td>
                                    <td class="text-end">₦{{ number_format($o->total) }}</td><td class="text-end">{{ $o->isInvoiced() ? '₦' . number_format($o->balance) : '—' }}</td></tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-3">No orders yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Unpaid invoices by age</h5></div>
                <div class="card-body fs-13">
                    @foreach (CustomerStatement::BUCKETS as $k => $label)
                        <div class="d-flex justify-content-between {{ $k !== 'current' && $st['ageing'][$k] > 0 ? 'text-danger' : '' }}"><span>{{ $label }}</span><span>₦{{ number_format($st['ageing'][$k], 2) }}</span></div>
                    @endforeach
                    @if ($st['ageing']['credit'] > 0)<div class="d-flex justify-content-between text-info border-top mt-1 pt-1"><span>Paid in advance / credit</span><span>₦{{ number_format($st['ageing']['credit'], 2) }}</span></div>@endif
                    @if ($st['open']->isNotEmpty())
                        <hr class="my-2">
                        @foreach ($st['open'] as $i)
                            <div class="d-flex justify-content-between"><a href="{{ $i['url'] }}">{{ $i['ref'] }}</a><span>₦{{ number_format($i['balance'], 2) }} <span class="fs-11 {{ $i['days_late'] ? 'text-danger' : 'text-muted' }}">{{ $i['days_late'] ? $i['days_late'] . 'd late' : 'due ' . $i['due']->format('j M') }}</span></span></div>
                        @endforeach
                    @endif
                </div>
            </div>
            @if ($customer->standingOrders->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Standing orders</h5></div>
                    <ul class="list-group list-group-flush fs-13">
                        @foreach ($customer->standingOrders as $so)
                            <li class="list-group-item">{{ $so->frequencyLabel() }} · next {{ $so->next_on->format('D j M') }}{{ $so->active ? '' : ' · paused' }}</li>
                        @endforeach
                    </ul>
                    <div class="card-footer"><a href="{{ route('orders.standing.index') }}" class="fs-13">Manage standing orders</a></div>
                </div>
            @endif
            @can('Update customer')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Account details</h5></div>
                    <form method="POST" action="{{ route('customers.update', $customer) }}" class="card-body row g-2">@csrf @method('PUT')
                        @include('customers._fields', ['c' => $customer])
                        <div class="col-12"><button class="btn btn-primary btn-sm">Save</button></div>
                    </form>
                </div>
            @endcan
        </div>
    </div>
@endsection
