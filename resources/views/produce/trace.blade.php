<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $lot->product->name }} · {{ $farm }}</title>
<style>
    body { font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: #f4f6f5; margin: 0; color: #1d2a24; }
    .wrap { max-width: 520px; margin: 0 auto; padding: 24px 16px; }
    .card { background: #fff; border-radius: 16px; padding: 22px; box-shadow: 0 2px 12px rgba(0,0,0,.06); }
    h1 { font-size: 22px; margin: 4px 0 2px; } .farm { color: #1b8a5a; font-weight: 600; font-size: 14px; }
    dl { display: grid; grid-template-columns: 40% 60%; gap: 10px 8px; margin: 18px 0 0; font-size: 15px; } dt { color: #6b7a73; } dd { margin: 0; font-weight: 500; }
    .recall { background: #fdecec; color: #9b1c1c; border-radius: 12px; padding: 14px; margin-bottom: 14px; font-weight: 600; }
    .foot { text-align: center; color: #8a9690; font-size: 12px; margin-top: 16px; }
</style></head>
<body><div class="wrap">
    @if ($lot->recalled)<div class="recall">This lot has been recalled by {{ $farm }}. Please do not eat it, and contact the seller.</div>@endif
    <div class="card">
        <div class="farm">{{ $farm }}</div>
        <h1>{{ $lot->product->name }}{{ $lot->grade ? ' · Grade ' . $lot->grade : '' }}</h1>
        <dl>
            @if ($lot->plot?->variety)<dt>Variety</dt><dd>{{ $lot->plot->variety->name }}</dd>@endif
            <dt>{{ $lot->product->category === 'eggs' ? 'Laid / packed' : 'Harvested' }}</dt><dd>{{ $lot->produced_on->format('j F Y') }}</dd>
            @if ($lot->best_before)<dt>Best before</dt><dd>{{ $lot->best_before->format('j F Y') }}</dd>@endif
            <dt>Lot</dt><dd style="font-family: monospace">{{ $lot->lot_code }}</dd>
        </dl>
    </div>
    <div class="foot">Every lot is recorded from the field to the buyer. Powered by Poultrilic.</div>
</div></body></html>
