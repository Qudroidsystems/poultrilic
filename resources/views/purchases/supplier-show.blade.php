@extends('layouts.page')
@php
    use App\Models\SalePayment;
    $st = $statement;
    $u = auth()->user();
    $actions = $u->can('Create purchases') ? '<a href="' . route('purchases.orders.create', ['supplier' => $supplier->id]) . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> New purchase order</a> <a href="' . route('purchases.bills.create', ['supplier' => $supplier->id]) . '" class="btn btn-sm btn-light">Enter a bill</a>' : '';
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-store-2-line', 'title' => $supplier->name,
        'subtitle' => $supplier->kindLabel() . ($supplier->contact_person ? ' · ' . $supplier->contact_person : '') . ($supplier->phone ? ' · ' . $supplier->phone : '') . ($supplier->address ? ' · ' . $supplier->address : ''),
        'crumbs' => ['Purchasing' => route('purchases.index'), 'Suppliers' => route('suppliers.index'), $supplier->name => null], 'actions' => $actions,
        'pills' => array_filter([e($supplier->termsLabel()), $supplier->active ? null : 'inactive'])])

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Owed to them', 'value' => '₦' . number_format(max($st['closing'], 0)), 'sub' => $st['overdue'] > 0 ? '<span class="text-danger">₦' . number_format($st['overdue']) . ' overdue</span>' : 'nothing overdue', 'icon' => 'ri-bill-line', 'tone' => $st['overdue'] > 0 ? 'danger' : 'warning'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Paid in advance', 'value' => '₦' . number_format($st['advances']), 'sub' => 'not yet set against a bill', 'icon' => 'ri-hand-coin-line', 'tone' => 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Billed in period', 'value' => '₦' . number_format($st['rows']->sum('billed')), 'sub' => '₦' . number_format($st['rows']->sum('paid')) . ' paid', 'icon' => 'ri-exchange-funds-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Purchase orders', 'value' => number_format($orders->count()), 'sub' => 'most recent shown below', 'icon' => 'ri-shopping-cart-2-line', 'tone' => 'success'])</div>
    </div>
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex gap-2"><h5 class="card-title mb-0 flex-grow-1">Statement</h5>
                    <form method="GET" class="d-flex gap-1"><input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm"><input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm"><button class="btn btn-sm btn-light"><i class="ri-search-line"></i></button></form></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Date</th><th>Ref</th><th>Details</th><th class="text-end">Billed</th><th class="text-end">Paid</th><th class="text-end">We owe</th></tr></thead>
                        <tbody>
                            <tr class="table-light"><td colspan="5">Brought forward</td><td class="text-end">₦{{ number_format($st['opening'], 2) }}</td></tr>
                            @forelse ($st['rows'] as $r)
                                <tr><td>{{ $r['date']->format('j M Y') }}</td><td><a href="{{ $r['url'] }}">{{ $r['ref'] }}</a></td><td>{{ $r['detail'] }}</td>
                                    <td class="text-end">{{ $r['billed'] ? number_format($r['billed'], 2) : '' }}</td><td class="text-end text-success">{{ $r['paid'] ? number_format($r['paid'], 2) : '' }}</td><td class="text-end">{{ number_format($r['balance'], 2) }}</td></tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-3">Nothing in this period.</td></tr>
                            @endforelse
                            <tr class="fw-semibold"><td colspan="5">{{ $st['closing'] < 0 ? 'In advance with them' : 'Owed at ' . \Carbon\Carbon::parse($to)->format('j M Y') }}</td><td class="text-end">₦{{ number_format(abs($st['closing']), 2) }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Prices paid</h5></div>
                <div class="table-responsive"><table class="table table-sm mb-0 fs-13"><thead class="table-light"><tr><th>Item</th><th>Recent deliveries (date · price)</th></tr></thead><tbody>
                    @forelse ($prices as $lines)
                        <tr><td>{{ $lines->first()->item->name }}</td><td>{{ $lines->take(5)->map(fn ($l) => $l->receipt->received_on->format('j M') . ' · ₦' . number_format($l->unit_cost, 2))->implode('  |  ') }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="text-muted text-center">No deliveries yet.</td></tr>
                    @endforelse
                </tbody></table></div>
            </div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Purchase orders</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($orders as $o)
                        <li class="list-group-item d-flex justify-content-between"><a href="{{ route('purchases.orders.show', $o) }}">{{ $o->po_number }} · {{ $o->ordered_on->format('j M Y') }}</a><span>₦{{ number_format($o->total) }} · {{ $o->statusLabel() }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">None yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-xl-4">
            @can('Record supplier payment')
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Pay {{ $supplier->name }}</h5></div>
                    <form method="POST" action="{{ route('suppliers.payments.store', $supplier) }}" class="card-body row g-2">@csrf
                        <div class="col-12"><select name="supplier_bill_id" class="form-select form-select-sm"><option value="">Advance (no bill yet, e.g. paying before feed is loaded)</option>
                            @foreach ($bills as $b)<option value="{{ $b->id }}">{{ $b->bill_number }}{{ $b->supplier_invoice_no ? ' (' . $b->supplier_invoice_no . ')' : '' }} · ₦{{ number_format($b->balance) }} owed</option>@endforeach</select></div>
                        <div class="col-6"><input type="date" name="paid_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-6"><input type="number" step="any" min="0" name="amount" class="form-control form-control-sm" placeholder="Amount (₦)" required></div>
                        <div class="col-6"><select name="method" class="form-select form-select-sm">@foreach (SalePayment::METHODS as $k => $l)<option value="{{ $k }}" @selected($k === 'transfer')>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-6"><input name="reference" class="form-control form-control-sm" placeholder="Reference"></div>
                        <div class="col-12"><button class="btn btn-success btn-sm">Record payment</button></div>
                        @if ($supplier->bank_name)<div class="col-12 fs-12 text-muted">{{ $supplier->bank_name }} · {{ $supplier->account_name }} · <span class="font-monospace">{{ $supplier->account_number }}</span></div>@endif
                    </form></div>
            @endcan
            @can('Create purchases')
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Supplier details</h5></div>
                    <form method="POST" action="{{ route('suppliers.update', $supplier) }}" class="card-body row g-2">@csrf @method('PUT') @include('purchases._supplier-fields', ['s' => $supplier])
                        <div class="col-12"><button class="btn btn-primary btn-sm">Save</button></div></form></div>
            @endcan
        </div>
    </div>
@endsection
