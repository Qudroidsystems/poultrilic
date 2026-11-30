@extends('layouts.page')
@php $n = fn ($v, $d = 1) => $v === null ? '—' : ($d ? rtrim(rtrim(number_format((float) $v, $d), '0'), '.') : number_format((float) $v)); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-scales-line', 'title' => 'Feed · ' . $flock->display_name,
        'subtitle' => 'Last 8 weeks from the daily records: intake per bird, feed per dozen eggs and the feed cost of each crate. Now on ' . ($eff['ration']?->name ?? 'no feed set') . '.',
        'crumbs' => ['Feed' => route('feed.index'), $flock->display_name => null],
        'actions' => '<a href="' . route('poultry.flocks.show', $flock) . '" class="btn btn-sm btn-light">Flock performance</a>'])
    @foreach ($eff['alerts'] as [$tone, $msg])<div class="alert alert-{{ $tone }} fs-13">{{ $msg }}</div>@endforeach
    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Week</th><th class="text-end">Days</th><th class="text-end">Bags</th><th class="text-end">g / bird / day</th><th class="text-end">Eggs</th><th class="text-end">Feed kg / dozen</th><th class="text-end">Eggs / bag</th><th class="text-end">Feed cost</th><th class="text-end">Feed cost / crate</th></tr></thead>
                <tbody>
                    @foreach ($eff['weeks'] as $w)
                        <tr class="{{ $w['days'] === 0 ? 'text-muted' : '' }}"><td class="text-nowrap">{{ $w['start']->format('j M') }} – {{ $w['end']->format('j M') }}</td><td class="text-end">{{ $w['days'] }}</td><td class="text-end">{{ $n($w['bags'], 2) }}</td>
                            <td class="text-end fw-medium">{{ $n($w['g_bird_day']) }}</td><td class="text-end">{{ number_format($w['eggs']) }}</td><td class="text-end">{{ $n($w['kg_per_dozen'], 2) }}</td><td class="text-end">{{ $n($w['eggs_per_bag'], 0) }}</td>
                            <td class="text-end">₦{{ number_format($w['cost']) }}</td><td class="text-end fw-medium">{{ $w['cost_per_crate'] !== null ? '₦' . number_format($w['cost_per_crate']) : '—' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer fs-12 text-muted">Feed in bags of {{ $n($bagKg, 0) }} kg. Cost uses the average price of each feed over the last 120 days (bought or own-mixed), for the feed the flock was on each day. @if ($eff['ration']?->target_g_bird_day)Expected intake on {{ $eff['ration']->name }}: {{ $n($eff['ration']->target_g_bird_day) }} g.@endif</div>
    </div>
    <div class="card"><div class="card-header"><h5 class="card-title mb-0">Feed history</h5></div>
        <ul class="list-group list-group-flush fs-13">@forelse ($history as $h)<li class="list-group-item">{{ $h->from_date->format('j M Y') }} → {{ $h->feedType->name }}{{ $h->notes ? ' · ' . $h->notes : '' }}</li>@empty<li class="list-group-item text-muted">No feed set for this flock; set it on the Feed page.</li>@endforelse</ul></div>
@endsection
