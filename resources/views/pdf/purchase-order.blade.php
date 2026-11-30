@php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $po->po_number }}</title>@include('pdf._style')</head>
<body>
<table class="head"><tr>
    <td><div class="biz">{{ $business['name'] }}</div>@if ($business['address'])<div class="muted">{{ $business['address'] }}</div>@endif @if ($business['phone'])<div class="muted">Tel: {{ $business['phone'] }}</div>@endif</td>
    <td class="right"><h1>PURCHASE ORDER</h1><div>{{ $po->po_number }}</div><div class="muted">Date: {{ $po->ordered_on->format('j M Y') }}</div>@if ($po->expected_on)<div class="muted">Needed by: {{ $po->expected_on->format('j M Y') }}</div>@endif</td>
</tr></table>
<table class="box"><tr>
    <td><div class="muted">Supplier</div><strong>{{ $po->supplier->name }}</strong>@if ($po->supplier->contact_person)<div>Attn: {{ $po->supplier->contact_person }}</div>@endif @if ($po->supplier->address)<div>{{ $po->supplier->address }}</div>@endif @if ($po->supplier->phone)<div>{{ $po->supplier->phone }}</div>@endif</td>
    <td class="right"><div class="muted">Deliver to</div>{{ $po->deliver_to ?: $business['name'] }}<div class="muted" style="margin-top:6px">Payment terms</div>{{ $po->supplier->termsLabel() }}</td>
</tr></table>
<table class="items">
    <thead><tr><th>Item</th><th class="right">Quantity</th><th class="right">Unit price</th><th class="right">Amount</th></tr></thead>
    <tbody>@foreach ($po->lines as $l)<tr><td>{{ $l->description }}</td><td class="right">{{ $q($l->quantity) }} {{ $l->unit }}</td><td class="right">₦{{ number_format($l->unit_price, 2) }}</td><td class="right">₦{{ number_format($l->line_total, 2) }}</td></tr>@endforeach</tbody>
</table>
<table class="totals">
    @if ($po->delivery_cost > 0)<tr><td>Delivery</td><td class="right">₦{{ number_format($po->delivery_cost, 2) }}</td></tr>@endif
    <tr class="grand"><td>Total</td><td class="right">₦{{ number_format($po->total, 2) }}</td></tr>
</table>
@if ($po->notes)<p><strong>Notes:</strong> {{ $po->notes }}</p>@endif
<p class="muted">Please quote {{ $po->po_number }} on your waybill and invoice. Goods are checked on arrival; damaged, short-dated or wrong items will be returned. Chemicals, seeds and drugs must show batch number and expiry date.</p>
@if ($po->approver)<p class="muted">Authorised by {{ $po->approver->name }}</p>@endif
</body></html>
