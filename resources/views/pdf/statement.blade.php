<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Statement {{ $customer->name }}</title>@include('pdf._style')</head>
<body>
@php $st = $statement; @endphp
<table class="head"><tr>
    <td>
        <div class="biz">{{ $business['name'] }}</div>
        @if ($business['address'])<div class="muted">{{ $business['address'] }}</div>@endif
        @if ($business['phone'])<div class="muted">Tel: {{ $business['phone'] }}</div>@endif
    </td>
    <td class="right">
        <h1>STATEMENT</h1>
        <div class="muted">{{ \Carbon\Carbon::parse($from)->format('j M Y') }} – {{ \Carbon\Carbon::parse($to)->format('j M Y') }}</div>
    </td>
</tr></table>
<table class="box"><tr>
    <td><div class="muted">Customer</div><strong>{{ $customer->name }}</strong>@if ($customer->address)<div>{{ $customer->address }}</div>@endif @if ($customer->phone)<div>{{ $customer->phone }}</div>@endif</td>
    <td class="right"><div class="muted">Terms</div>{{ $customer->termsLabel() }}<div class="muted" style="margin-top:6px">Balance due</div><strong style="font-size:15px">₦{{ number_format($st['closing'], 2) }}</strong></td>
</tr></table>
<table class="items">
    <thead><tr><th>Date</th><th>Reference</th><th>Details</th><th class="right">Invoiced</th><th class="right">Paid</th><th class="right">Balance</th></tr></thead>
    <tbody>
        <tr><td colspan="5"><em>Balance brought forward</em></td><td class="right">₦{{ number_format($st['opening'], 2) }}</td></tr>
        @foreach ($st['rows'] as $r)
            <tr><td>{{ $r['date']->format('j M Y') }}</td><td>{{ $r['ref'] }}</td><td>{{ $r['detail'] }}</td>
                <td class="right">{{ $r['debit'] ? number_format($r['debit'], 2) : '' }}</td><td class="right">{{ $r['credit'] ? number_format($r['credit'], 2) : '' }}</td><td class="right">{{ number_format($r['balance'], 2) }}</td></tr>
        @endforeach
    </tbody>
</table>
<table class="totals">
    @foreach (\App\Services\CustomerStatement::BUCKETS as $k => $label)
        <tr><td>{{ $label }}</td><td class="right">₦{{ number_format($st['ageing'][$k], 2) }}</td></tr>
    @endforeach
    <tr class="grand"><td>Balance due</td><td class="right">₦{{ number_format($st['closing'], 2) }}</td></tr>
</table>
@if ($business['footer'])<div class="foot">{{ $business['footer'] }}</div>@endif
</body></html>
