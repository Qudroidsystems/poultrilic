<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Lot labels</title>
<style>
    body { font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; margin: 12mm; color: #111; }
    .bar { margin-bottom: 8mm; } .bar button { padding: 6px 14px; }
    .sheet { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4mm; }
    .label { border: 1px dashed #999; padding: 3mm; display: flex; gap: 3mm; align-items: center; break-inside: avoid; height: 34mm; }
    .qr img, .qr canvas { width: 26mm; height: 26mm; }
    .farm { font-size: 9pt; color: #555; } .prod { font-size: 12pt; font-weight: 700; } .code { font-family: monospace; font-size: 9pt; } .small { font-size: 8.5pt; }
    @media print { .bar { display: none; } body { margin: 6mm; } }
</style></head>
<body>
    <div class="bar"><button onclick="window.print()">Print</button> {{ $lots->count() }} lots{{ $copies > 1 ? ' × ' . $copies . ' copies' : '' }}. Stick one on each crate or tray.</div>
    @if ($lots->isEmpty())<p>No lots selected.</p>@endif
    <div class="sheet">
        @foreach ($lots as $l)
            @for ($c = 0; $c < $copies; $c++)
                <div class="label">
                    <div class="qr" data-url="{{ $l->traceUrl() }}"></div>
                    <div>
                        <div class="farm">{{ \App\Support\FarmSettings::text('farm_name') }}</div>
                        <div class="prod">{{ $l->product->name }}{{ $l->grade ? ' · Grade ' . $l->grade : '' }}</div>
                        <div class="small">{{ $l->plot?->variety?->name ?? $l->flock?->name }}</div>
                        <div class="small">Packed {{ $l->produced_on->format('j M Y') }}{{ $l->best_before ? ' · use by ' . $l->best_before->format('j M') : '' }}</div>
                        <div class="code">{{ $l->lot_code }}</div>
                    </div>
                </div>
            @endfor
        @endforeach
    </div>
    <script src="{{ asset('vendor/qrcode-generator/qrcode.js') }}"></script>
    <script>
        document.querySelectorAll('.qr').forEach(function (el) {
            var qr = qrcode(0, 'M'); qr.addData(el.dataset.url); qr.make();
            el.innerHTML = qr.createImgTag(4, 0);
        });
    </script>
</body></html>
