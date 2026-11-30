@extends('layouts.page')
@php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-archive-drawer-line', 'title' => $item->name,
        'subtitle' => $item->categoryLabel() . ' · counted in ' . $item->unit . ' · mostly for ' . (\App\Models\Expense::ENTERPRISES[$item->enterprise] ?? $item->enterprise) . ($item->preferredSupplier ? ' · usually from ' . $item->preferredSupplier->name : ''),
        'crumbs' => ['Input store' => route('store.index'), $item->name => null],
        'actions' => auth()->user()->can('Create purchases') ? '<a href="' . route('purchases.orders.create', $item->preferred_supplier_id ? ['supplier' => $item->preferred_supplier_id] : []) . '" class="btn btn-sm btn-light"><i class="ri-shopping-cart-2-line"></i> Order more</a>' : ''])

    @if ($item->is_feed)<div class="alert alert-info">Feed is received into the <a href="{{ route('feed.index') }}">feed register</a>, where its stock and daily use are tracked.</div>@endif
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'In store', 'value' => $q($item->onHand()) . ' ' . $item->unit, 'sub' => $item->reorder_level !== null ? 'reorder at ' . $q($item->reorder_level) : 'no reorder level set', 'icon' => 'ri-archive-drawer-line', 'tone' => $item->isLow() ? 'danger' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Value', 'value' => '₦' . number_format($item->value()), 'sub' => $item->lastCost() ? 'last bought at ₦' . number_format($item->lastCost(), 2) : '', 'icon' => 'ri-money-dollar-circle-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Batches in store', 'value' => $batches->count(), 'sub' => ($e = $batches->filter->isExpired($today)->count()) ? '<span class="text-danger">' . $e . ' expired</span>' : 'none expired', 'icon' => 'ri-stack-line', 'tone' => 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Withdrawal / PHI', 'value' => $item->withdrawal_days !== null ? $item->withdrawal_days . ' days' : '—', 'sub' => 'from the label', 'icon' => 'ri-shield-check-line', 'tone' => 'warning'])</div>
    </div>
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Batches (used in this order)</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Batch</th><th>Received</th><th>Supplier</th><th>Expiry</th><th class="text-end">Left</th><th class="text-end">Cost each</th>@can('Manage store')<th>Write off</th>@endcan</tr></thead>
                        <tbody>
                            @forelse ($batches as $b)
                                <tr class="{{ $b->isExpired($today) ? 'table-danger' : '' }}"><td>{{ $b->batch_no ?? '—' }}</td><td>{{ $b->received_on->format('j M Y') }}</td><td>{{ $b->supplier?->name ?? '—' }}</td>
                                    <td>{{ $b->expires_on?->format('j M Y') ?? '—' }}{{ $b->isExpired($today) ? ' · expired' : '' }}</td><td class="text-end">{{ $q($b->remaining) }} / {{ $q($b->quantity) }}</td><td class="text-end">₦{{ number_format($b->unit_cost, 2) }}</td>
                                    @can('Manage store')<td><form method="POST" action="{{ route('store.write-off', $b) }}" class="d-flex gap-1">@csrf<input type="hidden" name="moved_on" value="{{ $today }}">
                                        <input type="number" step="any" min="0" max="{{ $b->remaining }}" name="quantity" class="form-control form-control-sm" style="width:70px" value="{{ $b->isExpired($today) ? $q($b->remaining) : '' }}" placeholder="qty">
                                        <input name="reason" class="form-control form-control-sm" style="width:110px" value="{{ $b->isExpired($today) ? 'Expired' : '' }}" placeholder="why" required><button class="btn btn-sm btn-soft-danger">Go</button></form></td>@endcan</tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-3">Nothing in store.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Movements</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 fs-13">
                        <thead class="table-light"><tr><th>Date</th><th>What</th><th class="text-end">Qty</th><th>Batch</th><th>For / why</th><th>Area</th><th>By</th></tr></thead>
                        <tbody>
                            @forelse ($movements as $m)
                                <tr><td>{{ $m->moved_on->format('j M Y') }}</td><td>{{ $m->typeLabel() }}</td><td class="text-end {{ $m->quantity < 0 ? 'text-danger' : 'text-success' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ $q($m->quantity) }}</td>
                                    <td>{{ $m->batch?->batch_no ?? '—' }}</td><td>{{ trim($m->usedFor() . ($m->reason ? ' · ' . $m->reason : '') . ($m->reference ? ' · ' . $m->reference : ''), ' ·') }}</td>
                                    <td>{{ $m->area_m2 ? \App\Support\Area::summary($m->area_m2) : '' }}</td><td>{{ $m->issued_to ?? $m->user?->name }}</td></tr>
                            @empty
                                <tr><td colspan="7" class="text-muted text-center">No movements yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($movements->hasPages())<div class="card-footer">{{ $movements->links() }}</div>@endif
            </div>
            <div class="row g-3">
                <div class="col-md-6"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">Where it went</h5></div>
                    <ul class="list-group list-group-flush fs-13">@forelse ($used as $for => $u)<li class="list-group-item d-flex justify-content-between"><span>{{ $for }}</span><span>{{ $q($u['qty']) }} {{ $item->unit }} · ₦{{ number_format($u['cost']) }}</span></li>@empty<li class="list-group-item text-muted">Not issued yet.</li>@endforelse</ul></div></div>
                <div class="col-md-6"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">Prices paid</h5></div>
                    <ul class="list-group list-group-flush fs-13">@forelse ($prices as $p)<li class="list-group-item d-flex justify-content-between"><span>{{ $p->receipt->received_on->format('j M Y') }} · {{ $p->receipt->supplier->name }}</span><span>₦{{ number_format($p->unit_cost, 2) }}</span></li>@empty<li class="list-group-item text-muted">No deliveries yet.</li>@endforelse</ul></div></div>
            </div>
        </div>
        <div class="col-xl-4">
            @if (! $item->is_feed)
                @can('Issue from store')<div class="card"><div class="card-header"><h5 class="card-title mb-0">Issue</h5></div>@include('store._issue-form', ['fixed' => $item])</div>@endcan
                @can('Manage store')
                    <div class="card"><div class="card-header"><h5 class="card-title mb-0">Stock count</h5></div>
                        <form method="POST" action="{{ route('store.count', $item) }}" class="card-body row g-2">@csrf
                            <div class="col-6"><input type="date" name="moved_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                            <div class="col-6"><input type="number" step="any" min="0" name="counted" class="form-control form-control-sm" placeholder="Counted ({{ $item->unit }})" required></div>
                            <div class="col-12"><input name="reason" class="form-control form-control-sm" placeholder="e.g. month-end count" required></div>
                            <div class="col-12 fs-11 text-muted">A shortfall is charged as a loss; a surplus is added at the last price paid.</div>
                            <div class="col-12"><button class="btn btn-light btn-sm">Save count</button></div></form></div>
                @endcan
            @endif
            @can('Manage store')
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Item details</h5></div>
                    <form method="POST" action="{{ route('store.items.update', $item) }}" class="card-body row g-2">@csrf @method('PUT') @include('store._item-fields', ['it' => $item])
                        <div class="col-12"><button class="btn btn-primary btn-sm">Save</button></div></form></div>
            @endcan
        </div>
    </div>
@endsection
