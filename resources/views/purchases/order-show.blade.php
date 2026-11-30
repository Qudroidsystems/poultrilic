@extends('layouts.page')
@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $u = auth()->user();
    $actions = '<a href="' . route('purchases.orders.pdf', $po) . '" target="_blank" class="btn btn-sm btn-light"><i class="ri-file-pdf-line"></i> Purchase order PDF</a>';
    if (in_array($po->status, ['ordered', 'part_received', 'received', 'closed'], true) && $u->can('Create purchases')) {
        $actions .= ' <a href="' . route('purchases.bills.create', ['order' => $po->id]) . '" class="btn btn-sm btn-light"><i class="ri-bill-line"></i> Enter their bill</a>';
    }
    $open = in_array($po->status, \App\Models\PurchaseOrder::OPEN, true);
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-shopping-cart-2-line', 'title' => $po->po_number . ' · ' . $po->supplier->name,
        'subtitle' => 'Ordered ' . $po->ordered_on->format('j M Y') . ($po->expected_on ? ' · expected ' . $po->expected_on->format('D j M') : '') . ($po->deliver_to ? ' · deliver to ' . $po->deliver_to : ''),
        'crumbs' => ['Purchasing' => route('purchases.index'), $po->po_number => null], 'actions' => $actions,
        'pills' => array_filter(['<span class="badge bg-' . $po->statusBadge() . '">' . e($po->statusLabel()) . '</span>',
            $po->approver ? 'placed by ' . e($po->approver->name) : null, $po->isLate($today) ? '<span class="text-warning">late</span>' : null])])

    @if ($po->status === 'cancelled')<div class="alert alert-danger">Cancelled: {{ $po->cancel_reason }}</div>@endif
    @if ($po->status === 'closed')<div class="alert alert-secondary">Closed without the rest: {{ $po->cancel_reason }}</div>@endif

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex"><h5 class="card-title mb-0 flex-grow-1">Items</h5>
                    @if ($po->status === 'draft')@can('Create purchases')<a href="{{ route('purchases.orders.edit', $po) }}" class="btn btn-sm btn-soft-primary"><i class="ri-edit-line"></i> Edit</a>@endcan @endif</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Item</th><th class="text-end">Ordered</th><th class="text-end">Received</th><th class="text-end">Billed</th><th class="text-end">Price</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            @foreach ($po->lines as $l)
                                <tr><td>{{ $l->description }}@if ($l->item)<div class="fs-11 text-muted">store item{{ $l->item->is_feed ? ' · feed register' : '' }}</div>@else<div class="fs-11 text-muted">{{ \App\Models\Expense::CATEGORIES[$l->category] ?? $l->category }} · {{ \App\Models\Expense::ENTERPRISES[$l->enterprise] ?? $l->enterprise }}</div>@endif</td>
                                    <td class="text-end text-nowrap">{{ $q($l->quantity) }} {{ $l->unit }}</td>
                                    <td class="text-end">@if ($l->isStock()){{ $q($l->received_quantity) }}@if ($l->outstanding() > 0 && $po->status !== 'draft')<div class="fs-11 text-warning">{{ $q($l->outstanding()) }} to come</div>@endif @else<span class="text-muted">service</span>@endif</td>
                                    <td class="text-end">{{ $q($l->billed_quantity) }}</td>
                                    <td class="text-end text-nowrap">₦{{ number_format($l->unit_price, 2) }}</td>
                                    <td class="text-end text-nowrap">₦{{ number_format($l->line_total, 2) }}</td></tr>
                            @endforeach
                        </tbody>
                        <tfoot class="fs-13">
                            @if ($po->delivery_cost > 0)<tr><td colspan="5" class="text-end">Delivery</td><td class="text-end">₦{{ number_format($po->delivery_cost, 2) }}</td></tr>@endif
                            <tr class="fw-semibold"><td colspan="5" class="text-end">Total</td><td class="text-end">₦{{ number_format($po->total, 2) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            @if ($po->status === 'draft')
                @can('Create purchases')
                    <div class="card border-primary"><div class="card-body">
                        <h5 class="card-title">Place the order</h5>
                        <p class="fs-13 mb-2">Send the PDF to the supplier (WhatsApp or email), then mark it placed.
                            @if ($needsApproval)<strong>This order is above ₦{{ number_format($limit) }}, so it needs someone who can approve purchases.</strong>@endif</p>
                        @if (! $needsApproval || $u->can('Approve purchases'))
                            <form method="POST" action="{{ route('purchases.orders.place', $po) }}">@csrf<button class="btn btn-primary btn-sm"><i class="ri-send-plane-line"></i> {{ $needsApproval ? 'Approve and place' : 'Mark as placed' }}</button></form>
                        @else
                            <div class="alert alert-warning py-2 mb-0 fs-13">Waiting for approval by the farm manager or accountant.</div>
                        @endif
                    </div></div>
                @endcan
            @endif

            @if ($open && $po->lines->contains(fn ($l) => $l->isStock() && $l->outstanding() > 0))
                @can('Receive goods')
                    <div class="card border-primary">
                        <div class="card-header"><h5 class="card-title mb-0">Record a delivery</h5><p class="text-muted fs-12 mb-0">Count what arrived. Turn back anything damaged, short-dated or wrong, and say why. Read the batch number and expiry date off the pack.</p></div>
                        <form method="POST" action="{{ route('purchases.receipts.store') }}">@csrf
                            <input type="hidden" name="purchase_order_id" value="{{ $po->id }}">
                            <div class="card-body row g-2 pb-1">
                                <div class="col-md-3"><label class="form-label">Received on</label><input type="date" name="received_on" class="form-control form-control-sm" value="{{ $today }}" max="{{ $today }}" required></div>
                                <div class="col-md-3"><label class="form-label">Their waybill no.</label><input name="delivery_ref" class="form-control form-control-sm"></div>
                                <div class="col-md-3"><label class="form-label">Vehicle</label><input name="vehicle" class="form-control form-control-sm"></div>
                                <div class="col-md-3"><label class="form-label">Notes</label><input name="notes" class="form-control form-control-sm"></div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0 fs-13">
                                    <thead class="table-light"><tr><th>Item</th><th class="text-end">Due</th><th style="width:95px">Accepted</th><th style="width:85px">Turned back</th><th>Why</th><th style="width:110px">Cost (₦)</th><th style="width:110px">Batch no.</th><th style="width:140px">Expiry</th></tr></thead>
                                    <tbody>
                                        @foreach ($po->lines->filter(fn ($l) => $l->isStock() && $l->outstanding() > 0) as $i => $l)
                                            <tr><td>{{ $l->description }}<input type="hidden" name="lines[{{ $i }}][purchase_order_line_id]" value="{{ $l->id }}"></td>
                                                <td class="text-end text-nowrap">{{ $q($l->outstanding()) }} {{ $l->unit }}</td>
                                                <td><input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" value="{{ $q($l->outstanding()) }}" class="form-control form-control-sm"></td>
                                                <td><input type="number" step="any" min="0" name="lines[{{ $i }}][rejected_quantity]" class="form-control form-control-sm"></td>
                                                <td><input name="lines[{{ $i }}][reject_reason]" class="form-control form-control-sm" placeholder="if turned back"></td>
                                                <td><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_cost]" value="{{ $l->unit_price + 0 }}" class="form-control form-control-sm"></td>
                                                @if ($l->item?->is_feed)
                                                    <td colspan="2" class="fs-11 text-muted">goes into the feed register</td>
                                                @else
                                                    <td><input name="lines[{{ $i }}][batch_no]" class="form-control form-control-sm"></td>
                                                    <td><input type="date" name="lines[{{ $i }}][expires_on]" class="form-control form-control-sm"></td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="card-footer"><button class="btn btn-primary btn-sm"><i class="ri-inbox-archive-line"></i> Receive into store</button></div>
                        </form>
                    </div>
                @endcan
            @endif

            @if ($po->receipts->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Deliveries</h5></div>
                    <ul class="list-group list-group-flush fs-13">
                        @foreach ($po->receipts as $g)
                            <li class="list-group-item d-flex justify-content-between"><span><a href="{{ route('purchases.receipts.show', $g) }}">{{ $g->grn_number }}</a> · {{ $g->received_on->format('j M Y') }}{{ $g->delivery_ref ? ' · waybill ' . $g->delivery_ref : '' }}</span>
                                <span>{{ $g->lines->map(fn ($l) => $q($l->quantity) . ' ' . $l->description . ($l->rejected_quantity > 0 ? ' (' . $q($l->rejected_quantity) . ' turned back)' : ''))->implode(', ') }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <div class="col-xl-4">
            <div class="card"><div class="card-body fs-13">
                <h6><a href="{{ route('suppliers.show', $po->supplier) }}">{{ $po->supplier->name }}</a></h6>
                <div>{{ $po->supplier->kindLabel() }}</div>
                @if ($po->supplier->phone)<div><i class="ri-phone-line"></i> {{ $po->supplier->phone }}</div>@endif
                <div>{{ $po->supplier->termsLabel() }}</div>
                @if ($po->notes)<div class="mt-2 text-muted">{{ $po->notes }}</div>@endif
            </div></div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Bills</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($po->bills as $b)
                        <li class="list-group-item d-flex justify-content-between"><a href="{{ route('purchases.bills.show', $b) }}">{{ $b->bill_number }}{{ $b->supplier_invoice_no ? ' · ' . $b->supplier_invoice_no : '' }}</a><span>₦{{ number_format($b->total) }} · {{ $b->paymentStatus() }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">No bill entered yet.</li>
                    @endforelse
                </ul>
            </div>
            @can('Create purchases')
                @if (in_array($po->status, ['draft', 'ordered'], true) && $po->receipts->isEmpty())
                    <form method="POST" action="{{ route('purchases.orders.cancel', $po) }}" class="card card-body">@csrf
                        <label class="form-label fs-13">Cancel this order</label>
                        <div class="d-flex gap-1"><input name="reason" class="form-control form-control-sm" placeholder="Why?" required><button class="btn btn-sm btn-soft-danger">Cancel</button></div></form>
                @elseif ($po->status === 'part_received')
                    <form method="POST" action="{{ route('purchases.orders.close', $po) }}" class="card card-body">@csrf
                        <label class="form-label fs-13">Not expecting the rest?</label>
                        <div class="d-flex gap-1"><input name="reason" class="form-control form-control-sm" placeholder="e.g. supplier out of stock" required><button class="btn btn-sm btn-light">Close order</button></div></form>
                @endif
            @endcan
        </div>
    </div>
@endsection
