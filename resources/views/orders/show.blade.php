@extends('layouts.page')
@php
    use App\Models\Order;
    use App\Models\SalePayment;
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $u = auth()->user();
    $s = $order->status;
    $docs = '<a href="' . route('orders.document', [$order, 'quote']) . '" target="_blank" class="btn btn-sm btn-light"><i class="ri-file-text-line"></i> ' . ($s === 'draft' ? 'Quotation' : 'Order') . '</a> ';
    if (in_array($s, ['confirmed', 'packed'], true)) {
        $docs .= '<a href="' . route('orders.pick-list', $order) . '" target="_blank" class="btn btn-sm btn-light"><i class="ri-list-check-2"></i> Pick list</a> ';
    }
    if (in_array($s, ['packed', 'dispatched', 'delivered'], true)) {
        $docs .= '<a href="' . route('orders.document', [$order, 'delivery-note']) . '" target="_blank" class="btn btn-sm btn-light"><i class="ri-truck-line"></i> Delivery note</a> ';
    }
    if ($order->isInvoiced()) {
        $docs .= '<a href="' . route('orders.document', [$order, 'invoice']) . '" target="_blank" class="btn btn-sm btn-light"><i class="ri-bill-line"></i> Invoice</a>';
    }
    $steps = ['draft' => 'Draft', 'confirmed' => 'Confirmed', 'packed' => 'Packed', 'dispatched' => $order->delivery_method === 'pickup' ? 'Collected' : 'Dispatched', 'delivered' => 'Delivered', 'paid' => 'Paid'];
    $reached = $s === 'cancelled' ? -1 : array_search($s, array_keys($steps), true) + ($order->isInvoiced() && $order->balance <= 0.004 && $s === 'delivered' ? 1 : 0);
    $over = $credit['limit'] !== null && $credit['exposure'] + $order->total - $credit['limit'] > 0.004;
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-shopping-basket-2-line', 'title' => $order->order_number . ' · ' . $order->customer->name,
        'subtitle' => $order->customer->kindLabel() . ' · ordered ' . $order->ordered_on->format('j M Y') . ($order->wanted_on ? ' · wanted ' . $order->wanted_on->format('D j M') : '') . ' · ' . Order::METHODS[$order->delivery_method],
        'crumbs' => ['Order book' => route('orders.index'), $order->order_number => null], 'actions' => $docs,
        'pills' => array_filter(['<span class="badge bg-' . $order->statusBadge() . '">' . e($order->statusLabel()) . '</span>',
            $order->invoice_number ? 'Invoice ' . e($order->invoice_number) : null, $order->customer_ref ? 'Their ref ' . e($order->customer_ref) : null,
            $order->standingOrder ? '<i class="ri-repeat-line"></i> standing order' : null, $order->credit_override_by ? '<i class="ri-shield-check-line"></i> approved over the credit limit' : null])])

    @if ($s === 'cancelled')
        <div class="alert alert-danger">Cancelled {{ $order->cancelled_at->format('j M Y') }}: {{ $order->cancel_reason }}</div>
    @else
        <div class="card mb-3"><div class="card-body py-2">
            <div class="d-flex flex-wrap gap-2 align-items-center fs-13">
                @foreach ($steps as $k => $label)
                    @php $i = $loop->index; @endphp
                    <span class="badge rounded-pill {{ $i < $reached ? 'bg-success' : ($i === $reached ? 'bg-primary' : 'bg-light text-muted') }} px-3 py-2">@if ($i < $reached)<i class="ri-check-line"></i>@endif {{ $label }}</span>
                    @if (! $loop->last)<i class="ri-arrow-right-s-line text-muted"></i>@endif
                @endforeach
            </div>
        </div></div>
    @endif

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Products</h5>
                    @if ($s === 'draft')@can('Create orders')<a href="{{ route('orders.edit', $order) }}" class="btn btn-sm btn-soft-primary"><i class="ri-edit-line"></i> Edit</a>@endcan @endif</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Product</th><th class="text-end">Ordered</th>
                            <th class="text-end">{{ in_array($s, ['confirmed']) ? 'Reserved' : 'Packed' }}</th>
                            @if (in_array($s, ['delivered']))<th class="text-end">Accepted</th>@endif
                            <th class="text-end">Price</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            @foreach ($order->lines as $l)
                                @php $res = $l->reserved(); $unit = $l->product->unit; @endphp
                                <tr>
                                    <td>{{ $l->label() }}@if ($l->notes)<div class="fs-11 text-muted">{{ $l->notes }}</div>@endif
                                        @if ($l->allocations->isNotEmpty() && $s !== 'draft')
                                            @php $al = $l->allocations->map(fn ($a) => $a->lot->lot_code . ' (' . $q($a->quantity) . ')'); @endphp
                                            <div class="fs-11 text-muted">from {{ $al->count() }} {{ Str::plural('lot', $al->count()) }}: {{ $al->take(3)->implode(', ') }}@if ($al->count() > 3)
                                                <a href="#lots{{ $l->id }}" data-bs-toggle="collapse">+{{ $al->count() - 3 }} more</a><span class="collapse" id="lots{{ $l->id }}">, {{ $al->slice(3)->implode(', ') }}</span>@endif</div>
                                        @endif</td>
                                    <td class="text-end text-nowrap">{{ $q($l->quantity) }} {{ $unit }}</td>
                                    <td class="text-end text-nowrap">
                                        @if ($s === 'draft' || $s === 'cancelled') <span class="text-muted">—</span>
                                        @elseif ($s === 'confirmed') <span class="{{ $res + 0.0005 < $l->quantity ? 'text-danger fw-medium' : 'text-success' }}">{{ $q($res) }}</span>@if ($res + 0.0005 < $l->quantity)<div class="fs-11 text-danger">short {{ $q($l->quantity - $res) }}</div>@endif
                                        @else {{ $q($l->packed_quantity) }} @if ($l->packed_quantity + 0.0005 < $l->quantity)<div class="fs-11 text-warning">{{ $q($l->quantity - $l->packed_quantity) }} short of order</div>@endif @endif
                                    </td>
                                    @if ($s === 'delivered')<td class="text-end">{{ $q($l->accepted_quantity) }}@if ($l->accepted_quantity + 0.0005 < $l->packed_quantity)<div class="fs-11 text-danger">{{ $q($l->packed_quantity - $l->accepted_quantity) }} rejected</div>@endif</td>@endif
                                    <td class="text-end text-nowrap">₦{{ number_format($l->unit_price, 2) }}<span class="text-muted fs-11">/{{ Str::singular($unit) }}</span></td>
                                    <td class="text-end text-nowrap">₦{{ number_format($l->line_total, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="fs-13">
                            @php $cols = $s === 'delivered' ? 5 : 4; @endphp
                            <tr><td colspan="{{ $cols }}" class="text-end">Subtotal</td><td class="text-end">₦{{ number_format($order->subtotal, 2) }}</td></tr>
                            @if ($order->delivery_fee > 0)<tr><td colspan="{{ $cols }}" class="text-end">Delivery</td><td class="text-end">₦{{ number_format($order->delivery_fee, 2) }}</td></tr>@endif
                            @if ($order->discount > 0)<tr><td colspan="{{ $cols }}" class="text-end">Discount</td><td class="text-end">−₦{{ number_format($order->discount, 2) }}</td></tr>@endif
                            <tr class="fw-semibold"><td colspan="{{ $cols }}" class="text-end">Total{{ in_array($s, ['draft', 'confirmed']) ? ' (on quantities ordered)' : '' }}</td><td class="text-end">₦{{ number_format($order->total, 2) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            {{-- The next step for this order --}}
            @if ($s === 'draft')
                @can('Confirm orders')
                    <div class="card border-primary">
                        <div class="card-header"><h5 class="card-title mb-0">Confirm the order</h5></div>
                        <form method="POST" action="{{ route('orders.confirm', $order) }}" class="card-body">@csrf
                            <p class="fs-13 mb-2">Confirming reserves stock for every line from the lots that expire first. Lines with too little stock stay short until more comes in.</p>
                            @if ($credit['limit'] !== null)
                                <div class="alert {{ $over ? 'alert-danger' : 'alert-light' }} fs-13 py-2">
                                    Credit limit ₦{{ number_format($credit['limit']) }} · owes ₦{{ number_format($credit['owed']) }} · other confirmed orders ₦{{ number_format($credit['committed']) }} · this order ₦{{ number_format($order->total) }}
                                    @if ($over)<br><strong>This order takes {{ $order->customer->name }} ₦{{ number_format($credit['exposure'] + $order->total - $credit['limit']) }} over the limit.</strong>@endif
                                </div>
                                @if ($over && $u->can('Override credit limit'))<label class="form-check mb-2"><input type="checkbox" name="override" value="1" class="form-check-input"> Approve over the limit (recorded against your name)</label>@endif
                            @endif
                            @if ($credit['overdue'] > 0)<div class="alert alert-warning fs-13 py-2">₦{{ number_format($credit['overdue']) }} of this customer's invoices are overdue.</div>@endif
                            <button class="btn btn-primary btn-sm"><i class="ri-check-double-line"></i> Confirm and reserve stock</button>
                        </form>
                    </div>
                @endcan
            @endif

            @if (in_array($s, ['confirmed', 'packed'], true))
                @can('Pack and dispatch orders')
                    <div class="card {{ $s === 'confirmed' ? 'border-primary' : '' }}">
                        <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">{{ $s === 'confirmed' ? 'Pack the order' : 'Packed – change what went in' }}</h5>
                            @if ($s === 'confirmed')@can('Confirm orders')<form method="POST" action="{{ route('orders.reserve', $order) }}">@csrf<button class="btn btn-sm btn-light"><i class="ri-refresh-line"></i> Reserve again</button></form>@endcan @endif</div>
                        <form method="POST" action="{{ route('orders.pack', $order) }}" class="{{ $s === 'packed' ? 'collapse' : '' }}" id="packForm">@csrf
                            <div class="card-body pb-0"><p class="fs-13 text-muted mb-2">Enter how much was actually taken from each lot. The reserved amounts are filled in; change them if the store picked differently or weighed short.</p></div>
                            @foreach ($order->lines as $l)
                                <div class="px-3 pb-2">
                                    <div class="fw-medium fs-13 mb-1">{{ $l->label() }} – {{ $q($l->quantity) }} {{ $l->product->unit }} ordered</div>
                                    <table class="table table-sm table-bordered mb-0 fs-13">
                                        <thead class="table-light"><tr><th>Lot</th><th>Made</th><th>Use by</th><th class="text-end">Free for this order</th><th style="width:140px">Take</th></tr></thead>
                                        <tbody>
                                            @forelse ($candidates[$l->id] ?? [] as $lot)
                                                @php $mine = $l->allocations->where('produce_lot_id', $lot->id)->sum('quantity'); @endphp
                                                <tr><td>{{ $lot->lot_code }}{{ $lot->grade && ! $l->grade ? ' · ' . $lot->grade : '' }}</td><td>{{ $lot->produced_on->format('j M') }}</td>
                                                    <td class="{{ $lot->best_before?->isPast() ? 'text-danger' : '' }}">{{ $lot->best_before?->format('j M') ?? '—' }}</td>
                                                    <td class="text-end">{{ $q($lot->available($order->id)) }}</td>
                                                    <td><input type="number" step="any" min="0" name="picks[{{ $l->id }}][{{ $lot->id }}]" value="{{ $mine ? $q($mine) : '' }}" class="form-control form-control-sm"></td></tr>
                                            @empty
                                                <tr><td colspan="5" class="text-muted text-center">No {{ strtolower($l->label()) }} in store.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            @endforeach
                            <div class="card-footer"><button class="btn btn-primary btn-sm"><i class="ri-box-3-line"></i> Save packing</button></div>
                        </form>
                        @if ($s === 'packed')<div class="card-body py-2"><a href="#packForm" data-bs-toggle="collapse" class="fs-13">Show packing</a></div>@endif
                    </div>
                @endcan
            @endif

            @if ($s === 'packed')
                @can('Pack and dispatch orders')
                    <div class="card border-primary">
                        <div class="card-header"><h5 class="card-title mb-0">{{ $order->delivery_method === 'pickup' ? 'Customer collects' : 'Dispatch' }}</h5></div>
                        <form method="POST" action="{{ route('orders.dispatch', $order) }}" class="card-body row g-2">@csrf
                            <p class="fs-13 col-12 mb-1">The packed stock leaves the produce register as sold to {{ $order->customer->name }}, the invoice is issued (payment due {{ $order->customer->payment_terms_days ? 'after ' . $order->customer->payment_terms_days . ' days' : 'on delivery' }}) and the diary records it.</p>
                            <div class="col-md-4"><label class="form-label">Date</label><input type="date" name="dispatched_on" class="form-control form-control-sm" value="{{ $today }}" max="{{ $today }}" required></div>
                            @if ($order->delivery_method === 'pickup')
                                <div class="col-md-8"><label class="form-label">Collected by</label><input name="received_by" class="form-control form-control-sm" placeholder="Name of the person who collected"></div>
                            @else
                                <div class="col-md-4"><label class="form-label">Driver / rider</label><input name="driver" class="form-control form-control-sm"></div>
                                <div class="col-md-4"><label class="form-label">Vehicle</label><input name="vehicle" class="form-control form-control-sm" placeholder="Plate number"></div>
                            @endif
                            <div class="col-12"><button class="btn btn-primary btn-sm"><i class="ri-truck-line"></i> {{ $order->delivery_method === 'pickup' ? 'Mark collected and invoice' : 'Dispatch and invoice' }}</button></div>
                        </form>
                    </div>
                @endcan
            @endif

            @if ($s === 'dispatched')
                @can('Pack and dispatch orders')
                    <div class="card border-primary">
                        <div class="card-header"><h5 class="card-title mb-0">Confirm delivery</h5></div>
                        <form method="POST" action="{{ route('orders.deliver', $order) }}" class="card-body row g-2">@csrf
                            <div class="col-md-4"><label class="form-label">Delivered on</label><input type="date" name="delivered_on" class="form-control form-control-sm" value="{{ $today }}" min="{{ $order->dispatched_on->toDateString() }}" max="{{ $today }}" required></div>
                            <div class="col-md-8"><label class="form-label">Received by</label><input name="received_by" class="form-control form-control-sm" placeholder="Name on the signed delivery note"></div>
                            <div class="col-12"><table class="table table-sm mb-0 fs-13"><thead class="table-light"><tr><th>Product</th><th class="text-end">Sent</th><th style="width:150px">Accepted</th></tr></thead><tbody>
                                @foreach ($order->lines as $l)
                                    <tr><td>{{ $l->label() }}</td><td class="text-end">{{ $q($l->packed_quantity) }} {{ $l->product->unit }}</td>
                                        <td><input type="number" step="any" min="0" max="{{ $l->packed_quantity }}" name="accepted[{{ $l->id }}]" value="{{ $q($l->packed_quantity) }}" class="form-control form-control-sm"></td></tr>
                                @endforeach
                            </tbody></table></div>
                            <div class="col-md-5"><label class="form-label">Anything rejected</label>
                                <select name="rejects_to" class="form-select form-select-sm"><option value="stock">came back to the store</option><option value="waste">was thrown away / spoilt</option></select></div>
                            <div class="col-md-7"><label class="form-label">Why rejected</label><input name="reject_reason" class="form-control form-control-sm" placeholder="Needed only if less was accepted"></div>
                            <div class="col-12 fs-12 text-muted">The invoice is recalculated on what the customer accepted.</div>
                            <div class="col-12"><button class="btn btn-success btn-sm"><i class="ri-checkbox-circle-line"></i> Record delivery</button></div>
                        </form>
                    </div>
                @endcan
            @endif

            @if (in_array($s, ['confirmed', 'packed', 'draft'], true))
                @can('Confirm orders')
                    <div class="d-flex gap-2 mb-3">
                        @if ($s !== 'draft')
                            <form method="POST" action="{{ route('orders.reopen', $order) }}" onsubmit="return confirm('Put this order back to draft? Its reserved stock will be released.')">@csrf<button class="btn btn-sm btn-light"><i class="ri-arrow-go-back-line"></i> Reopen to change</button></form>
                        @endif
                        <button class="btn btn-sm btn-soft-danger" data-bs-toggle="collapse" data-bs-target="#cancelForm"><i class="ri-close-circle-line"></i> Cancel order</button>
                    </div>
                    <form method="POST" action="{{ route('orders.cancel', $order) }}" class="collapse card card-body mb-3" id="cancelForm">@csrf
                        <label class="form-label">Why is it cancelled?</label>
                        <div class="d-flex gap-2"><input name="cancel_reason" class="form-control form-control-sm" required placeholder="e.g. customer changed their mind, no stock"><button class="btn btn-sm btn-danger">Cancel order</button></div>
                    </form>
                @endcan
            @endif
        </div>

        <div class="col-xl-4">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0"><a href="{{ route('customers.show', $order->customer) }}" class="text-body">{{ $order->customer->name }}</a></h5></div>
                <div class="card-body fs-13">
                    <div>{{ $order->customer->kindLabel() }}@if ($order->customer->contact_person) · {{ $order->customer->contact_person }}@endif</div>
                    @if ($order->customer->phone)<div><i class="ri-phone-line"></i> {{ $order->customer->phone }}</div>@endif
                    @if ($order->delivery_method === 'delivery')<div><i class="ri-map-pin-line"></i> {{ $order->delivery_address ?: 'no address' }}</div>@endif
                    <div class="mt-2">{{ $order->customer->termsLabel() }} · {{ $credit['limit'] === null ? 'no credit limit' : 'limit ₦' . number_format($credit['limit']) }}</div>
                    <div>Owes ₦{{ number_format($credit['owed']) }}@if ($credit['overdue'] > 0) <span class="text-danger">(₦{{ number_format($credit['overdue']) }} overdue)</span>@endif</div>
                    @if ($order->notes)<div class="mt-2 text-muted">{{ $order->notes }}</div>@endif
                </div>
            </div>

            @if ($order->isInvoiced())
                <div class="card">
                    <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Payments</h5>
                        <span class="badge bg-{{ $order->paymentStatus() === 'paid' ? 'success' : ($order->isOverdue() ? 'danger' : 'warning') }}">{{ $order->isOverdue() ? 'overdue' : $order->paymentStatus() }}</span></div>
                    <div class="card-body fs-13">
                        <div class="d-flex justify-content-between"><span>Invoice {{ $order->invoice_number }} · {{ $order->invoiced_on->format('j M') }}</span><span>₦{{ number_format($order->total, 2) }}</span></div>
                        <div class="text-muted mb-2">Due {{ $order->payment_due_on?->format('j M Y') }}</div>
                        @foreach ($order->payments as $p)
                            <div class="d-flex justify-content-between align-items-center border-top py-1">
                                <span>{{ $p->paid_on->format('j M') }} · {{ $p->method_label }}{{ $p->reference ? ' · ' . $p->reference : '' }}
                                    <a href="{{ route('orders.document', [$order, 'receipt', 'payment' => $p->id]) }}" target="_blank" class="fs-11 ms-1">receipt</a></span>
                                <span class="text-nowrap">−₦{{ number_format($p->amount, 2) }}
                                    @can('Record order payment')<form method="POST" action="{{ route('orders.payments.destroy', [$order, $p]) }}" class="d-inline" onsubmit="return confirm('Delete this payment?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm p-0 text-danger"><i class="ri-delete-bin-line"></i></button></form>@endcan</span>
                            </div>
                        @endforeach
                        <div class="d-flex justify-content-between border-top pt-1 fw-semibold"><span>{{ $order->balance < -0.004 ? 'In credit' : 'Balance' }}</span><span>₦{{ number_format(abs($order->balance), 2) }}</span></div>
                    </div>
                    @if ($order->balance > 0.004)
                        @can('Record order payment')
                            <form method="POST" action="{{ route('orders.payments.store', $order) }}" class="card-footer row g-2">@csrf
                                <div class="col-6"><input type="date" name="paid_on" class="form-control form-control-sm" value="{{ $today }}" min="{{ $order->invoiced_on->toDateString() }}" max="{{ $today }}"></div>
                                <div class="col-6"><input type="number" step="any" min="0" name="amount" class="form-control form-control-sm" value="{{ $order->balance }}" placeholder="Amount"></div>
                                <div class="col-6"><select name="method" class="form-select form-select-sm">@foreach (SalePayment::METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                                <div class="col-6"><input name="reference" class="form-control form-control-sm" placeholder="Reference"></div>
                                <div class="col-12"><button class="btn btn-success btn-sm">Record payment</button></div>
                            </form>
                        @endcan
                    @endif
                </div>
            @endif

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">History</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    <li class="list-group-item">Taken {{ $order->ordered_on->format('j M Y') }}{{ $order->creator ? ' by ' . $order->creator->name : '' }}</li>
                    @if ($order->confirmed_at)<li class="list-group-item">Confirmed {{ $order->confirmed_at->timezone(config('poultrilic.timezone'))->format('j M, H:i') }}</li>@endif
                    @if ($order->packed_at)<li class="list-group-item">Packed {{ $order->packed_at->timezone(config('poultrilic.timezone'))->format('j M, H:i') }}</li>@endif
                    @if ($order->dispatched_on)<li class="list-group-item">{{ $order->delivery_method === 'pickup' ? 'Collected' : 'Dispatched' }} {{ $order->dispatched_on->format('j M Y') }}{{ $order->driver ? ' · ' . $order->driver : '' }}{{ $order->vehicle ? ' · ' . $order->vehicle : '' }}</li>@endif
                    @if ($order->delivered_on)<li class="list-group-item">Delivered {{ $order->delivered_on->format('j M Y') }}{{ $order->received_by ? ' · received by ' . $order->received_by : '' }}</li>@endif
                </ul>
            </div>
        </div>
    </div>
@endsection
