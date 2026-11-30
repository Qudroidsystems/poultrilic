@extends('layouts.page')
@php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-inbox-archive-line', 'title' => 'Goods received',
        'subtitle' => 'Every delivery to the farm: what was accepted into the store, what was turned back and why.',
        'crumbs' => ['Purchasing' => route('purchases.index'), 'Goods received' => null],
        'actions' => auth()->user()->can('Receive goods') ? '<a href="' . route('purchases.receipts.create') . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> Delivery with no order</a>' : ''])
    @include('purchases._nav')
    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>GRN</th><th>Date</th><th>Supplier</th><th>Order</th><th>Goods</th><th class="text-end">Value</th></tr></thead>
                <tbody>
                    @forelse ($receipts as $g)
                        <tr><td><a href="{{ route('purchases.receipts.show', $g) }}" class="fw-medium">{{ $g->grn_number }}</a></td><td>{{ $g->received_on->format('j M Y') }}</td><td>{{ $g->supplier->name }}</td>
                            <td>@if ($g->order)<a href="{{ route('purchases.orders.show', $g->order) }}">{{ $g->order->po_number }}</a>@else<span class="text-muted">direct</span>@endif</td>
                            <td class="fs-13">{{ $g->lines->map(fn ($l) => $q($l->quantity) . ' ' . $l->description)->implode(', ') }}@if ($g->lines->sum('rejected_quantity') > 0)<span class="text-danger fs-11"> · some turned back</span>@endif</td>
                            <td class="text-end">₦{{ number_format($g->value()) }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">No deliveries recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($receipts->hasPages())<div class="card-footer">{{ $receipts->links() }}</div>@endif
    </div>
@endsection
