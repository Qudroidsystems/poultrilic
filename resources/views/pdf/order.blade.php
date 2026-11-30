@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $title = ['quote' => $order->status === 'draft' ? 'QUOTATION' : 'ORDER CONFIRMATION', 'delivery-note' => 'DELIVERY NOTE', 'invoice' => 'INVOICE', 'receipt' => 'RECEIPT'][$type];
    $number = ['quote' => $order->order_number, 'delivery-note' => 'DN-' . $order->order_number, 'invoice' => $order->invoice_number, 'receipt' => $payment?->receipt_number][$type];
    $date = ['quote' => $order->ordered_on, 'delivery-note' => $order->dispatched_on ?? now(), 'invoice' => $order->invoiced_on, 'receipt' => $payment?->paid_on][$type];
    $sent = in_array($order->status, ['packed', 'dispatched', 'delivered'], true);
@endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $number }}</title>@include('pdf._style')
<style>.sign td { padding-top: 34px; width: 50%; } .line { border-top: 1px solid #999; padding-top: 4px; margin-right: 30px; }</style></head>
<body>
<table class="head"><tr>
    <td>
        <div class="biz">{{ $business['name'] }}</div>
        @if ($business['address'])<div class="muted">{{ $business['address'] }}</div>@endif
        @if ($business['phone'])<div class="muted">Tel: {{ $business['phone'] }}</div>@endif
    </td>
    <td class="right">
        <h1>{{ $title }}</h1>
        <div>{{ $number }}</div>
        <div class="muted">Date: {{ \Carbon\Carbon::parse($date)->format('j M Y') }}</div>
        @if ($type !== 'quote')<div class="muted">Order: {{ $order->order_number }}</div>@endif
    </td>
</tr></table>

<table class="box"><tr>
    <td>
        <div class="muted">{{ $type === 'delivery-note' ? 'Deliver to' : ($type === 'receipt' ? 'Received from' : 'Customer') }}</div>
        <strong>{{ $order->customer->name }}</strong>
        @if ($order->customer->contact_person)<div>Attn: {{ $order->customer->contact_person }}</div>@endif
        @if ($order->delivery_method === 'delivery' && $order->delivery_address)<div>{{ $order->delivery_address }}</div>@elseif ($order->customer->address)<div>{{ $order->customer->address }}</div>@endif
        @if ($order->customer->phone)<div>{{ $order->customer->phone }}</div>@endif
        @if ($order->customer_ref)<div class="muted">Your ref: {{ $order->customer_ref }}</div>@endif
    </td>
    <td class="right">
        @if ($type === 'invoice')
            <span class="stamp {{ $order->balance <= 0.004 ? 'paid' : 'due' }}">{{ $order->balance <= 0.004 ? 'PAID' : ($order->paid > 0 ? 'PART PAID' : 'UNPAID') }}</span>
            <div class="muted" style="margin-top:6px">Payment due: {{ $order->payment_due_on?->format('j M Y') }}</div>
        @elseif ($type === 'quote')
            <div class="muted">{{ $order->wanted_on ? 'For ' . ($order->delivery_method === 'pickup' ? 'collection' : 'delivery') . ' on ' . $order->wanted_on->format('j M Y') : '' }}</div>
            @if ($order->status === 'draft')<div class="muted">Prices valid for 7 days, subject to stock.</div>@endif
        @elseif ($type === 'delivery-note')
            <div>{{ $order->delivery_method === 'pickup' ? 'Collected at the farm' : 'Delivery' }}</div>
            @if ($order->driver)<div class="muted">Driver: {{ $order->driver }}</div>@endif
            @if ($order->vehicle)<div class="muted">Vehicle: {{ $order->vehicle }}</div>@endif
        @endif
    </td>
</tr></table>

@if ($type === 'receipt')
    <table class="items">
        <thead><tr><th>Payment</th><th>Method</th><th>Reference</th><th class="right">Amount</th></tr></thead>
        <tbody><tr><td>Payment for invoice {{ $order->invoice_number }}</td><td>{{ $payment->method_label }}</td><td>{{ $payment->reference ?: '—' }}</td><td class="right">₦{{ number_format($payment->amount, 2) }}</td></tr></tbody>
    </table>
    @php $paidToDate = $order->payments->where('id', '<=', $payment->id)->sum('amount'); @endphp
    <table class="totals">
        <tr><td>Invoice total</td><td class="right">₦{{ number_format($order->total, 2) }}</td></tr>
        <tr><td>Paid to date (incl. this receipt)</td><td class="right">₦{{ number_format($paidToDate, 2) }}</td></tr>
        <tr class="grand"><td>Balance after this payment</td><td class="right">₦{{ number_format(max($order->total - $paidToDate, 0), 2) }}</td></tr>
    </table>
@elseif ($type === 'delivery-note')
    <table class="items">
        <thead><tr><th>Product</th><th>Lots</th><th class="right">Ordered</th><th class="right">Sent</th><th class="right">Received</th></tr></thead>
        <tbody>
            @foreach ($order->lines as $l)
                <tr><td>{{ $l->label() }}</td><td class="muted">{{ $l->allocations->take(6)->map(fn ($a) => $a->lot->lot_code)->implode(', ') }}{{ $l->allocations->count() > 6 ? ' and ' . ($l->allocations->count() - 6) . ' more' : '' }}</td>
                    <td class="right">{{ $q($l->quantity) }} {{ $l->product->unit }}</td><td class="right">{{ $q($l->packed_quantity) }} {{ $l->product->unit }}</td>
                    <td class="right">{{ $l->accepted_quantity !== null ? $q($l->accepted_quantity) . ' ' . $l->product->unit : '' }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <p class="muted">Each lot number can be checked on the label's QR code for where and when it was produced.</p>
    <table class="sign" style="width:100%"><tr>
        <td><div class="line">Dispatched by (name, signature)</div></td>
        <td><div class="line">Received in good condition by (name, signature, date)</div></td>
    </tr></table>
@else
    <table class="items">
        <thead><tr><th>Description</th><th class="right">Quantity</th><th class="right">Unit price</th><th class="right">Amount</th></tr></thead>
        <tbody>
            @foreach ($order->lines as $l)
                @php $qty = $type === 'invoice' ? ($l->accepted_quantity ?? $l->packed_quantity ?? $l->quantity) : ($sent ? $l->packed_quantity : $l->quantity); @endphp
                <tr><td>{{ $l->label() }}@if ($l->notes)<br><span class="muted">{{ $l->notes }}</span>@endif
                        @if ($type === 'invoice' && $l->accepted_quantity !== null && $l->accepted_quantity + 0.0005 < $l->packed_quantity)<br><span class="muted">{{ $q($l->packed_quantity) }} sent, {{ $q($l->packed_quantity - $l->accepted_quantity) }} returned</span>@endif</td>
                    <td class="right">{{ $q($qty) }} {{ $l->product->unit }}</td><td class="right">₦{{ number_format($l->unit_price, 2) }}</td><td class="right">₦{{ number_format($l->line_total, 2) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <table class="totals">
        <tr><td>Subtotal</td><td class="right">₦{{ number_format($order->subtotal, 2) }}</td></tr>
        @if ($order->delivery_fee > 0)<tr><td>Delivery</td><td class="right">₦{{ number_format($order->delivery_fee, 2) }}</td></tr>@endif
        @if ($order->discount > 0)<tr><td>Discount</td><td class="right">− ₦{{ number_format($order->discount, 2) }}</td></tr>@endif
        @if ($type === 'invoice')
            <tr><td><strong>Total</strong></td><td class="right"><strong>₦{{ number_format($order->total, 2) }}</strong></td></tr>
            @foreach ($order->payments as $p)
                <tr><td class="muted">Paid {{ $p->paid_on->format('j M Y') }} ({{ $p->method_label }})</td><td class="right muted">− ₦{{ number_format($p->amount, 2) }}</td></tr>
            @endforeach
            <tr class="grand"><td>{{ $order->balance < -0.004 ? 'In credit' : 'Balance due' }}</td><td class="right">₦{{ number_format(abs($order->balance), 2) }}</td></tr>
        @else
            <tr class="grand"><td>Total</td><td class="right">₦{{ number_format($order->total, 2) }}</td></tr>
        @endif
    </table>
@endif

@if ($business['footer'])<div class="foot">{{ $business['footer'] }}</div>@endif
</body></html>
