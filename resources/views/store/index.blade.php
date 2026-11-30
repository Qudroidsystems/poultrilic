@extends('layouts.page')
@php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-archive-drawer-line', 'title' => 'Input store',
        'subtitle' => 'Seeds, fertiliser, chemicals, drugs and vaccines, packaging, fuel and spares. Stock is issued first-to-expire; each issue is charged to the flock, crop season or enterprise it was used for.',
        'crumbs' => ['Purchasing' => route('purchases.index'), 'Input store' => null]])
    @include('purchases._nav')

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Value in store', 'value' => '₦' . number_format($value), 'sub' => 'at cost; feed is in the feed register', 'icon' => 'ri-archive-drawer-line', 'tone' => 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Issued this month', 'value' => '₦' . number_format($issuedMonth), 'sub' => 'charged to enterprises', 'icon' => 'ri-logout-box-r-line', 'tone' => 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Running low', 'value' => number_format($low->count()), 'sub' => $low->isNotEmpty() ? e($low->pluck('name')->take(3)->implode(', ')) : 'none at reorder level', 'icon' => 'ri-alarm-warning-line', 'tone' => $low->isNotEmpty() ? 'danger' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Expired / expiring', 'value' => $expired->count() . ' / ' . $expiring->count(), 'sub' => 'batches expired · within 30 days', 'icon' => 'ri-time-line', 'tone' => $expired->isNotEmpty() ? 'danger' : 'warning'])</div>
    </div>

    @if ($expired->isNotEmpty())
        <div class="alert alert-danger fs-13"><strong>Expired stock still in the store:</strong>
            {{ $expired->map(fn ($b) => $q($b->remaining) . ' ' . $b->item->unit . ' ' . $b->item->name . ' (' . $b->label() . ')')->implode('; ') }}. It cannot be issued; write it off on the item's page.</div>
    @endif

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex gap-2"><h5 class="card-title mb-0 flex-grow-1">Items</h5>
                    <form method="GET"><select name="category" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All categories</option>@foreach ($categories as $k => $c)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $c }}</option>@endforeach</select></form>
                    @if ($low->isNotEmpty())@can('Create purchases')<a href="{{ route('purchases.orders.create', ['low' => 1]) }}" class="btn btn-sm btn-soft-warning text-nowrap">Order what is low</a>@endcan @endif</div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Item</th><th>Category</th><th class="text-end">In store</th><th class="text-end">Value</th><th>Next expiry</th></tr></thead>
                        <tbody>
                            @forelse ($items as $it)
                                @php $bs = $batches->get($it->id, collect()); $next = $bs->whereNotNull('expires_on')->sortBy('expires_on')->first(); @endphp
                                <tr class="{{ $it->active ? '' : 'text-muted' }}">
                                    <td><a href="{{ route('store.show', $it) }}" class="fw-medium">{{ $it->name }}</a>@if ($it->is_feed)<span class="badge bg-info-subtle text-info ms-1">feed register</span>@endif</td>
                                    <td class="fs-13">{{ $it->categoryLabel() }}</td>
                                    <td class="text-end text-nowrap {{ $it->isLow() ? 'text-danger fw-medium' : '' }}">{{ $q($it->onHand()) }} {{ $it->unit }}@if ($it->isLow())<div class="fs-11">reorder{{ $it->reorder_level !== null ? ' at ' . $q($it->reorder_level) : '' }}</div>@endif</td>
                                    <td class="text-end">{{ $it->is_feed ? '—' : '₦' . number_format($it->value()) }}</td>
                                    <td class="fs-13 {{ $next && $next->isExpired($today) ? 'text-danger' : ($next && $next->expires_on->toDateString() <= $soon ? 'text-warning' : '') }}">{{ $next?->expires_on->format('j M Y') ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">No store items yet. Add the inputs the farm buys.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Recently issued</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 fs-13">
                        <thead class="table-light"><tr><th>Date</th><th>Item</th><th class="text-end">Qty</th><th>Used for</th><th>Area</th><th>By</th><th class="text-end">Cost</th></tr></thead>
                        <tbody>
                            @forelse ($recent as $m)
                                <tr><td>{{ $m->moved_on->format('j M') }}</td><td>{{ $m->item->name }}</td><td class="text-end">{{ $q(-$m->quantity) }} {{ $m->item->unit }}</td><td>{{ $m->usedFor() }}{{ $m->reason ? ' · ' . $m->reason : '' }}</td>
                                    <td>{{ $m->area_m2 ? \App\Support\Area::summary($m->area_m2) : '—' }}</td><td>{{ $m->issued_to ?? $m->user?->name }}</td><td class="text-end">₦{{ number_format(-$m->quantity * $m->unit_cost) }}</td></tr>
                            @empty
                                <tr><td colspan="7" class="text-muted text-center">Nothing issued yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            @can('Issue from store')
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Issue from store</h5></div>@include('store._issue-form')</div>
            @endcan
            @can('Manage store')
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Add a store item</h5></div>
                    <form method="POST" action="{{ route('store.items.store') }}" class="card-body row g-2">@csrf @include('store._item-fields', ['it' => null])
                        <div class="col-12"><button class="btn btn-success btn-sm">Add item</button></div></form></div>
            @endcan
        </div>
    </div>
@endsection
