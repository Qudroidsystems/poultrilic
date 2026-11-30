@extends('layouts.page')
@php
    use App\Models\Order;
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $actions = '';
    if (auth()->user()->can('Create orders')) {
        $actions .= '<a href="' . route('orders.create') . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> New order</a> ';
    }
    $actions .= '<a href="' . route('orders.standing.index') . '" class="btn btn-sm btn-light"><i class="ri-repeat-line"></i> Standing orders</a> '
        . '<a href="' . route('orders.prices.index') . '" class="btn btn-sm btn-light"><i class="ri-price-tag-3-line"></i> Price list</a>';
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-shopping-basket-2-line', 'title' => 'Order book',
        'subtitle' => 'Wholesale and retail orders for farm produce. Confirming an order reserves stock from the oldest usable lots; dispatch takes it out of the produce register and issues the invoice.',
        'crumbs' => ['Sales' => route('orders.index'), 'Order book' => null], 'actions' => $actions])

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Open orders', 'value' => number_format($kpi['open']), 'sub' => '₦' . number_format($kpi['open_value']) . ' to fill', 'icon' => 'ri-inbox-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Due within 7 days', 'value' => number_format($kpi['due_week']), 'sub' => $kpi['late'] ? '<span class="text-danger">' . $kpi['late'] . ' past the date asked for</span>' : 'none late', 'icon' => 'ri-calendar-event-line', 'tone' => $kpi['late'] ? 'danger' : 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'On the road', 'value' => number_format($kpi['dispatched']), 'sub' => 'dispatched, delivery not yet confirmed', 'icon' => 'ri-truck-line', 'tone' => 'warning'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Owed on order invoices', 'value' => '₦' . number_format($kpi['owed']), 'sub' => $kpi['overdue_n'] ? '<span class="text-danger">₦' . number_format($kpi['overdue']) . ' overdue on ' . $kpi['overdue_n'] . ' invoice(s)</span>' : 'nothing overdue', 'icon' => 'ri-money-dollar-circle-line', 'tone' => $kpi['overdue_n'] ? 'danger' : 'success'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header">
                    <form method="GET" class="row g-2 align-items-end">
                        <div class="col-6 col-md-3"><label class="form-label fs-12 mb-1">Show</label>
                            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="open" @selected($status === 'open')>Open (to fill)</option>
                                <option value="unpaid" @selected($status === 'unpaid')>Invoiced, not fully paid</option>
                                @foreach (Order::STATUSES as $k => [$label])<option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>@endforeach
                                <option value="all" @selected($status === 'all')>All orders</option>
                            </select></div>
                        <div class="col-6 col-md-3"><label class="form-label fs-12 mb-1">Customer</label>
                            <select name="customer" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All</option>@foreach ($customers as $c)<option value="{{ $c->id }}" @selected(request('customer') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                        <div class="col-6 col-md-2"><label class="form-label fs-12 mb-1">Type</label>
                            <select name="kind" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All</option>@foreach (\App\Models\Customer::KINDS as $k => $l)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ strtok($l, ' ') }}</option>@endforeach</select></div>
                        <div class="col-6 col-md-2"><label class="form-label fs-12 mb-1">Wanted from</label><input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm"></div>
                        <div class="col-6 col-md-2"><label class="form-label fs-12 mb-1">to</label><div class="d-flex gap-1"><input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm"><button class="btn btn-sm btn-light"><i class="ri-search-line"></i></button></div></div>
                    </form>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Order</th><th>Customer</th><th>Products</th><th>Wanted</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Balance</th></tr></thead>
                        <tbody>
                            @forelse ($orders as $o)
                                @php $late = $o->isOpen() && $o->wanted_on && $o->wanted_on->toDateString() < $today; @endphp
                                <tr>
                                    <td class="text-nowrap"><a href="{{ route('orders.show', $o) }}" class="fw-medium">{{ $o->order_number }}</a>
                                        @if ($o->standing_order_id)<i class="ri-repeat-line text-muted" title="From a standing order"></i>@endif
                                        <div class="fs-11 text-muted">{{ $o->ordered_on->format('j M') }}{{ $o->invoice_number ? ' · ' . $o->invoice_number : '' }}</div></td>
                                    <td><a href="{{ route('customers.show', $o->customer) }}" class="text-body">{{ $o->customer->name }}</a><div class="fs-11 text-muted">{{ $o->customer->shortKind() }}</div></td>
                                    <td class="fs-13">{{ $o->lines->map(fn ($l) => $q($l->packed_quantity ?? $l->quantity) . ' ' . $l->product->unit . ' ' . strtolower($l->product->name) . ($l->grade ? ' (' . $l->grade . ')' : ''))->implode(', ') }}</td>
                                    <td class="text-nowrap {{ $late ? 'text-danger fw-medium' : '' }}">{{ $o->wanted_on?->format('D j M') ?? '—' }}<div class="fs-11 text-muted">{{ $o->delivery_method === 'pickup' ? 'pick-up' : 'delivery' }}</div></td>
                                    <td><span class="badge bg-{{ $o->statusBadge() }}-subtle text-{{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span></td>
                                    <td class="text-end text-nowrap">₦{{ number_format($o->total) }}</td>
                                    <td class="text-end text-nowrap">
                                        @if ($o->isInvoiced())
                                            @if ($o->balance > 0.004)<span class="{{ $o->isOverdue() ? 'text-danger fw-medium' : '' }}">₦{{ number_format($o->balance) }}</span>@if ($o->isOverdue())<div class="fs-11 text-danger">overdue</div>@endif
                                            @elseif ($o->balance < -0.004)<span class="text-info">₦{{ number_format(-$o->balance) }} credit</span>
                                            @else <span class="text-success">paid</span>@endif
                                        @else <span class="text-muted">—</span>@endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">No orders here.@can('Create orders') <a href="{{ route('orders.create') }}">Take an order</a>.@endcan</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($orders->hasPages())<div class="card-footer">{{ $orders->links() }}</div>@endif
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Stock against orders</h5>
                    <p class="text-muted fs-12 mb-0">"Still to reserve" is open order quantity with no stock set aside yet. Short means harvest or buy more, or tell the customer.</p></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Product</th><th class="text-end">In store</th><th class="text-end">Reserved</th><th class="text-end">Free</th><th class="text-end">Still to reserve</th></tr></thead>
                        <tbody>
                            @forelse ($demand as $d)
                                <tr class="{{ $d['short'] > 0 ? 'table-warning' : '' }}">
                                    <td>{{ $d['product']->name }} <span class="text-muted fs-11">{{ $d['product']->unit }}</span>
                                        @if ($d['grades']->count() > 1 || $d['grades']->keys()->filter()->isNotEmpty())<div class="fs-11 text-muted">{{ $d['grades']->map(fn ($v, $g) => ($g ?: 'ungraded') . ' ' . $q($v))->implode(' · ') }}</div>@endif</td>
                                    <td class="text-end">{{ $q($d['on_hand']) }}</td>
                                    <td class="text-end">{{ $q($d['reserved']) }}</td>
                                    <td class="text-end fw-medium">{{ $q($d['free']) }}</td>
                                    <td class="text-end">{{ $q($d['to_reserve']) }}@if ($d['short'] > 0)<div class="fs-11 text-danger">short {{ $q($d['short']) }}</div>@endif</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-3">No stock and no open orders.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card">
                <div class="card-body fs-13">
                    <h6 class="mb-2">How an order moves</h6>
                    <ol class="ps-3 mb-0 text-muted">
                        <li><strong>Draft / quote</strong> – taken by phone, WhatsApp or at the gate. Print it as a quotation.</li>
                        <li><strong>Confirm</strong> – checks the customer's credit limit and reserves stock, first-to-expire lots first.</li>
                        <li><strong>Pack</strong> – the store records which lots and how much actually went in; print the pick list and delivery note.</li>
                        <li><strong>Dispatch</strong> – stock leaves the produce register as sold, the invoice is issued and the diary records the trip.</li>
                        <li><strong>Delivered</strong> – enter what the buyer accepted; rejects go back to store or are written off, and the invoice follows.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
@endsection
