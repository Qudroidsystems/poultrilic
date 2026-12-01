@extends('layouts.page')
@php use App\Models\MarketPrice as MP; $can = auth()->user()->can('Record market prices'); $n = fn ($v) => $v === null ? '—' : '₦' . number_format($v); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-line-chart-line', 'title' => 'Market prices',
        'subtitle' => 'Prices seen at the markets for what the farm sells and buys, with the trend and how the farm\'s own prices compare (selling: average of the last 30 days\' invoices and orders; buying: last price paid).',
        'crumbs' => ['Market prices' => null], 'actions' => $can ? '<form method="POST" action="' . route('market.starter') . '" class="d-inline">' . csrf_field() . '<button class="btn btn-sm btn-light"><i class="ri-magic-line"></i> Add common items</button></form>' : ''])
    <div class="row g-3">
        <div class="col-xl-8">
            @foreach (['sell' => 'What we sell', 'buy' => 'What we buy'] as $side => $title)
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">{{ $title }}</h5></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 fs-13">
                            <thead class="table-light"><tr><th>Item</th><th class="text-end">Market average</th><th class="text-end">Range</th><th class="text-end">4-week change</th><th class="text-end">Ours</th><th class="text-end">Ours vs market</th><th>Last seen</th></tr></thead>
                            @forelse ($board->where('item.side', $side) as $r)
                                <tr><td><a href="{{ route('market.item', $r['item']) }}" class="fw-medium">{{ $r['item']->name }}</a><div class="fs-11 text-muted">per {{ $r['item']->unit }}</div></td>
                                    <td class="text-end fw-medium">{{ $n($r['avg']) }}</td><td class="text-end fs-12">{{ $r['low'] !== null ? $n($r['low']) . '–' . $n($r['high']) : '' }}</td>
                                    <td class="text-end">@if ($r['change'] !== null)<span class="text-{{ $r['change'] > 0 ? ($side === 'buy' ? 'danger' : 'success') : ($side === 'buy' ? 'success' : 'danger') }}">{{ $r['change'] > 0 ? '+' : '' }}{{ $r['change'] }}%</span>@endif</td>
                                    <td class="text-end">{{ $n($r['ours']) }}</td>
                                    <td class="text-end">@if ($r['gap'] !== null)<span class="text-{{ ($side === 'sell' ? $r['gap'] >= 0 : $r['gap'] <= 0) ? 'success' : 'danger' }}">{{ $r['gap'] > 0 ? '+' : '' }}{{ $r['gap'] }}%</span>@endif</td>
                                    <td class="fs-12">{{ $r['last_seen']?->format('j M') }}{{ $r['latest']->count() > 1 ? ' · ' . $r['latest']->count() . ' markets' : ($r['latest']->first() ? ' · ' . $r['latest']->first()->market->name : '') }}</td></tr>
                            @empty
                                <tr><td colspan="7" class="text-muted text-center">No items yet.</td></tr>
                            @endforelse
                        </table>
                    </div>
                </div>
            @endforeach
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Latest prices recorded</h5></div>
                <ul class="list-group list-group-flush fs-13">@forelse ($recent as $p)<li class="list-group-item d-flex justify-content-between"><span>{{ $p->seen_on->format('j M') }} · {{ $p->item->name }} · {{ $p->market->name }} <span class="text-muted">({{ strtolower(MP::SOURCES[$p->source]) }})</span></span><span>{{ $n($p->price) }}{{ $p->price_high ? '–' . $n($p->price_high) : '' }}
                    @if ($can)<form method="POST" action="{{ route('market.destroy', $p) }}" class="d-inline" onsubmit="return confirm('Delete?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0 ms-1"><i class="ri-delete-bin-line"></i></button></form>@endif</span></li>@empty<li class="list-group-item text-muted">None yet.</li>@endforelse</ul>
            </div>
        </div>
        <div class="col-xl-4">
            @if ($can)
                @if ($markets->isNotEmpty() && $items->isNotEmpty())
                    <div class="card"><div class="card-header"><h5 class="card-title mb-0">Record a price</h5></div>
                        <form method="POST" action="{{ route('market.store') }}" class="card-body row g-2">@csrf
                            <div class="col-12"><select name="market_item_id" class="form-select form-select-sm">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }} (per {{ $i->unit }})</option>@endforeach</select></div>
                            <div class="col-7"><select name="market_id" class="form-select form-select-sm">@foreach ($markets as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select></div>
                            <div class="col-5"><input type="date" name="seen_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                            <div class="col-6"><input type="number" step="any" min="0" name="price" class="form-control form-control-sm" placeholder="Price ₦" required></div>
                            <div class="col-6"><input type="number" step="any" min="0" name="price_high" class="form-control form-control-sm" placeholder="up to ₦ (if a range)"></div>
                            <div class="col-12"><select name="source" class="form-select form-select-sm">@foreach (MP::SOURCES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                            <div class="col-12"><input name="notes" class="form-control form-control-sm" placeholder="Notes (size, quality, scarcity)"></div>
                            <div class="col-12"><button class="btn btn-sm btn-success">Save</button></div>
                        </form></div>
                @endif
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Markets</h5></div>
                    <ul class="list-group list-group-flush fs-13">@foreach ($markets as $m)<li class="list-group-item">{{ $m->name }}{{ $m->town ? ' · ' . $m->town : '' }}{{ $m->distance_km ? ' · ' . $m->distance_km . ' km' : '' }}</li>@endforeach</ul>
                    <form method="POST" action="{{ route('market.markets.store') }}" class="card-footer row g-1">@csrf<div class="col-6"><input name="name" class="form-control form-control-sm" placeholder="Market, e.g. Oja Oba" required></div><div class="col-3"><input name="town" class="form-control form-control-sm" placeholder="Town"></div><div class="col-3"><input type="number" step="any" min="0" name="distance_km" class="form-control form-control-sm" placeholder="km"></div><div class="col-12"><button class="btn btn-sm btn-light">Add market</button></div></form></div>
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Add an item</h5></div>
                    <form method="POST" action="{{ route('market.items.store') }}" class="card-body row g-2">@csrf @include('market._item-fields', ['i' => null])<div class="col-12"><button class="btn btn-sm btn-light">Add item</button></div></form></div>
            @endif
        </div>
    </div>
@endsection
