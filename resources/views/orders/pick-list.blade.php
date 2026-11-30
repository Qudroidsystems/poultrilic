@php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Pick list {{ $order->order_number }}</title>
<style>
    body { font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; font-size: 14px; margin: 24px; color: #222; }
    h1 { font-size: 20px; margin: 0; } .muted { color: #666; }
    table { width: 100%; border-collapse: collapse; margin-top: 14px; }
    th, td { border: 1px solid #bbb; padding: 8px; text-align: left; vertical-align: top; } th { background: #eef5f1; }
    .box { display: inline-block; width: 18px; height: 18px; border: 1.5px solid #333; }
    @media print { .noprint { display: none; } body { margin: 8mm; } }
</style></head>
<body>
<button class="noprint" onclick="window.print()" style="float:right">Print</button>
<h1>Pick list · {{ $order->order_number }}</h1>
<div class="muted">{{ $order->customer->name }} · {{ $order->wanted_on ? 'wanted ' . $order->wanted_on->format('D j M Y') : 'no date set' }} · {{ $order->delivery_method === 'pickup' ? 'customer collects' : 'delivery to ' . ($order->delivery_address ?: 'customer') }}</div>
<table>
    <thead><tr><th>Product</th><th>Take from lot</th><th>Store</th><th>Quantity</th><th>Picked</th><th>Weighed</th></tr></thead>
    <tbody>
        @foreach ($order->lines as $l)
            @forelse ($l->allocations as $a)
                <tr>
                    @if ($loop->first)<td rowspan="{{ $l->allocations->count() }}"><strong>{{ $l->label() }}</strong><br><span class="muted">{{ $q($l->quantity) }} {{ $l->product->unit }} ordered</span>@if ($l->notes)<br>{{ $l->notes }}@endif</td>@endif
                    <td>{{ $a->lot->lot_code }}<br><span class="muted">made {{ $a->lot->produced_on->format('j M') }}{{ $a->lot->best_before ? ' · use by ' . $a->lot->best_before->format('j M') : '' }}</span></td>
                    <td>{{ $a->lot->storage?->name ?? '—' }}</td>
                    <td>{{ $q($a->quantity) }} {{ $l->product->unit }}</td>
                    <td><span class="box"></span></td><td></td>
                </tr>
            @empty
                <tr><td><strong>{{ $l->label() }}</strong></td><td colspan="5" class="muted">No stock reserved – {{ $q($l->quantity) }} {{ $l->product->unit }} short.</td></tr>
            @endforelse
        @endforeach
    </tbody>
</table>
<p class="muted">Pack the oldest lot first. Write the weighed amount if it differs, then record the packing in Poultrilic.</p>
<p style="margin-top:30px">Picked by: ______________________ &nbsp;&nbsp; Checked by: ______________________ &nbsp;&nbsp; Date: __________</p>
</body></html>
