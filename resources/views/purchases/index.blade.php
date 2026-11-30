@extends('layouts.page')
@php
    use App\Models\PurchaseOrder;
    $u = auth()->user();
    $actions = ($u->can('Create purchases') ? '<a href="' . route('purchases.orders.create') . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> New purchase order</a> ' : '')
        . ($u->can('Receive goods') ? '<a href="' . route('purchases.receipts.create') . '" class="btn btn-sm btn-light"><i class="ri-truck-line"></i> Delivery with no order</a> ' : '')
        . ($u->can('Create purchases') ? '<a href="' . route('purchases.bills.create') . '" class="btn btn-sm btn-light"><i class="ri-bill-line"></i> Enter a bill</a>' : '');
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-shopping-cart-2-line', 'title' => 'Purchasing',
        'subtitle' => 'Buying for the farm: order from suppliers, check what arrives, enter their bills and pay them. Goods go into the input store and are charged to a flock, crop or enterprise when they are issued.',
        'crumbs' => ['Purchasing' => null], 'actions' => $actions])
    @include('purchases._nav')

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Orders awaiting delivery', 'value' => number_format($kpi['open']), 'sub' => '₦' . number_format($kpi['open_value']) . ($kpi['late'] ? ' · <span class="text-danger">' . $kpi['late'] . ' late</span>' : '') . ($kpi['drafts'] ? ' · ' . $kpi['drafts'] . ' draft' : ''), 'icon' => 'ri-truck-line', 'tone' => $kpi['late'] ? 'danger' : 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Owed to suppliers', 'value' => '₦' . number_format($kpi['owed']), 'sub' => $kpi['overdue'] > 0 ? '<span class="text-danger">₦' . number_format($kpi['overdue']) . ' overdue</span>' : '₦' . number_format($kpi['due_week']) . ' due within 7 days', 'icon' => 'ri-bill-line', 'tone' => $kpi['overdue'] > 0 ? 'danger' : 'warning'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Value in the store', 'value' => '₦' . number_format($kpi['store_value']), 'sub' => 'at cost, feed excluded' . ($kpi['advances'] > 0 ? ' · ₦' . number_format($kpi['advances']) . ' paid in advance' : ''), 'icon' => 'ri-archive-drawer-line', 'tone' => 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Running low', 'value' => number_format($kpi['low']->count()), 'sub' => $kpi['low']->isNotEmpty() ? e($kpi['low']->pluck('name')->take(3)->implode(', ')) : 'nothing at its reorder level', 'icon' => 'ri-alarm-warning-line', 'tone' => $kpi['low']->isNotEmpty() ? 'danger' : 'success'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex flex-wrap gap-2 align-items-center"><h5 class="card-title mb-0 flex-grow-1">Purchase orders</h5>
                    <form method="GET" class="d-flex gap-1">
                        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="open" @selected($status === 'open')>Open</option>@foreach (PurchaseOrder::STATUSES as $k => [$l])<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach<option value="all" @selected($status === 'all')>All</option></select>
                        <select name="supplier" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All suppliers</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select>
                    </form>
                    @if ($kpi['low']->isNotEmpty() && $u->can('Create purchases'))<a href="{{ route('purchases.orders.create', ['low' => 1]) }}" class="btn btn-sm btn-soft-warning"><i class="ri-refresh-line"></i> Order what is low</a>@endif
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Order</th><th>Supplier</th><th>Items</th><th>Expected</th><th>Status</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            @forelse ($orders as $o)
                                <tr>
                                    <td class="text-nowrap"><a href="{{ route('purchases.orders.show', $o) }}" class="fw-medium">{{ $o->po_number }}</a><div class="fs-11 text-muted">{{ $o->ordered_on->format('j M') }}</div></td>
                                    <td>{{ $o->supplier->name }}</td>
                                    <td class="fs-13">{{ $o->lines->pluck('description')->take(3)->implode(', ') }}{{ $o->lines->count() > 3 ? ' +' . ($o->lines->count() - 3) : '' }}</td>
                                    <td class="text-nowrap {{ $o->isLate($today) ? 'text-danger fw-medium' : '' }}">{{ $o->expected_on?->format('D j M') ?? '—' }}</td>
                                    <td><span class="badge bg-{{ $o->statusBadge() }}-subtle text-{{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span></td>
                                    <td class="text-end text-nowrap">₦{{ number_format($o->total) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">No purchase orders here.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($orders->hasPages())<div class="card-footer">{{ $orders->links() }}</div>@endif
            </div>
            @if ($awaitingBill->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Received, waiting for the supplier's bill</h5></div>
                    <ul class="list-group list-group-flush fs-13">
                        @foreach ($awaitingBill as $g)
                            <li class="list-group-item d-flex justify-content-between"><span><a href="{{ route('purchases.receipts.show', $g) }}">{{ $g->grn_number }}</a> · {{ $g->supplier->name }} · {{ $g->received_on->format('j M') }}</span>
                                @if ($g->order)@can('Create purchases')<a href="{{ route('purchases.bills.create', ['order' => $g->order->id]) }}">Enter bill for {{ $g->order->po_number }}</a>@endcan @endif</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
        <div class="col-xl-4">
            <div class="card">
                <div class="card-header d-flex"><h5 class="card-title mb-0 flex-grow-1">Bills to pay</h5><a href="{{ route('purchases.bills.index') }}" class="fs-13">All bills</a></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($billsDue as $b)
                        <li class="list-group-item d-flex justify-content-between"><span><a href="{{ route('purchases.bills.show', $b) }}">{{ $b->supplier->name }}</a><div class="fs-11 {{ $b->isOverdue($today) ? 'text-danger' : 'text-muted' }}">{{ $b->bill_number }} · due {{ $b->due_on?->format('j M') ?? '—' }}</div></span><span class="text-nowrap">₦{{ number_format($b->balance) }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">Nothing owed.</li>
                    @endforelse
                </ul>
            </div>
            <div class="card">
                <div class="card-header d-flex"><h5 class="card-title mb-0 flex-grow-1">Expiring within 30 days</h5><a href="{{ route('store.index') }}" class="fs-13">Store</a></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($expiring as $b)
                        <li class="list-group-item d-flex justify-content-between {{ $b->isExpired($today) ? 'text-danger' : '' }}"><span><a href="{{ route('store.show', $b->item) }}">{{ $b->item->name }}</a> <span class="text-muted">{{ $b->batch_no }}</span></span><span class="text-nowrap">{{ rtrim(rtrim(number_format($b->remaining, 3), '0'), '.') }} {{ $b->item->unit }} · {{ $b->isExpired($today) ? 'expired' : 'exp' }} {{ $b->expires_on->format('j M') }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">Nothing expiring soon.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
@endsection
