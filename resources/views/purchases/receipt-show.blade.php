@extends('layouts.page')
@php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-inbox-archive-line', 'title' => $grn->grn_number . ' · ' . $grn->supplier->name,
        'subtitle' => 'Received ' . $grn->received_on->format('j M Y') . ($grn->delivery_ref ? ' · waybill ' . $grn->delivery_ref : '') . ($grn->vehicle ? ' · vehicle ' . $grn->vehicle : '') . ($grn->creator ? ' · recorded by ' . $grn->creator->name : ''),
        'crumbs' => ['Purchasing' => route('purchases.index'), 'Goods received' => route('purchases.receipts.index'), $grn->grn_number => null],
        'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>',
        'pills' => [$grn->order ? '<a class="text-white" href="' . route('purchases.orders.show', $grn->order) . '">' . e($grn->order->po_number) . '</a>' : 'no purchase order']])
    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Item</th><th class="text-end">Accepted</th><th class="text-end">Turned back</th><th>Batch</th><th>Expiry</th><th class="text-end">Cost each</th><th class="text-end">Value</th><th>Went to</th></tr></thead>
                <tbody>
                    @foreach ($grn->lines as $l)
                        <tr><td>{{ $l->description }}</td><td class="text-end">{{ $q($l->quantity) }} {{ $l->item?->unit ?? $l->poLine?->unit }}</td>
                            <td class="text-end">@if ($l->rejected_quantity > 0)<span class="text-danger">{{ $q($l->rejected_quantity) }}</span><div class="fs-11 text-muted">{{ $l->reject_reason }}</div>@else — @endif</td>
                            <td>{{ $l->batch_no ?? '—' }}</td><td>{{ $l->expires_on?->format('j M Y') ?? '—' }}</td>
                            <td class="text-end">₦{{ number_format($l->unit_cost, 2) }}</td><td class="text-end">₦{{ number_format($l->quantity * $l->unit_cost, 2) }}</td>
                            <td class="fs-13">@if ($l->feedPurchase)<a href="{{ route('feed.index') }}">feed register</a>@elseif ($l->item)<a href="{{ route('store.show', $l->item) }}">store</a>@else — @endif</td></tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="fw-semibold"><td colspan="6" class="text-end">Total</td><td class="text-end">₦{{ number_format($grn->value(), 2) }}</td><td></td></tr></tfoot>
            </table>
        </div>
        @if ($grn->notes)<div class="card-body fs-13 text-muted">{{ $grn->notes }}</div>@endif
        <div class="card-body pt-0 fs-13 d-none d-print-block"><br>Received by: ____________________ &nbsp; Checked by: ____________________ &nbsp; Driver: ____________________</div>
    </div>
@endsection
