@extends('layouts.page')
@php $n = fn ($v) => $v === null ? '—' : '₦' . number_format($v); $max = max(1, $history->max('avg') ?? 1); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-line-chart-line', 'title' => $item->name, 'subtitle' => 'Per ' . $item->unit . ' · ' . ($item->side === 'sell' ? 'we sell' : 'we buy') . ($ours !== null ? ' · our price ' . $n($ours) : ''),
        'crumbs' => ['Market prices' => route('market.index'), $item->name => null]])
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card"><div class="card-header"><h5 class="card-title mb-0">Weekly average, 16 weeks</h5></div>
                <div class="card-body"><div class="d-flex align-items-end gap-1" style="height:180px">
                    @foreach ($history as $h)<div class="flex-fill text-center" title="{{ $h['week']->format('j M') }}: {{ $n($h['avg']) }}"><div class="bg-primary-subtle border-top border-primary" style="height:{{ $h['avg'] ? max(4, round($h['avg'] / $max * 150)) : 0 }}px"></div><div class="fs-10 text-muted">{{ $h['week']->format('j/n') }}</div></div>@endforeach
                </div>@if ($ours !== null)<div class="fs-12 text-muted mt-2">Our price: {{ $n($ours) }}</div>@endif</div></div>
            <div class="card"><div class="table-responsive"><table class="table table-sm mb-0 fs-13"><thead class="table-light"><tr><th>Date</th><th>Market</th><th class="text-end">Price</th><th>Source</th><th>Notes</th></tr></thead>
                @foreach ($prices as $p)<tr><td>{{ $p->seen_on->format('j M Y') }}</td><td>{{ $p->market->name }}</td><td class="text-end">{{ $n($p->price) }}{{ $p->price_high ? '–' . $n($p->price_high) : '' }}</td><td>{{ \App\Models\MarketPrice::SOURCES[$p->source] }}</td><td>{{ $p->notes }}</td></tr>@endforeach</table></div></div>
        </div>
        @can('Record market prices')<div class="col-xl-4"><div class="card"><div class="card-header"><h5 class="card-title mb-0">Item</h5></div>
            <form method="POST" action="{{ route('market.items.update', $item) }}" class="card-body row g-2">@csrf @method('PUT') @include('market._item-fields', ['i' => $item])
                <div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check form-check-inline fs-12"><input type="checkbox" name="active" value="1" class="form-check-input" @checked($item->active)> tracked</label><button class="btn btn-sm btn-primary">Save</button></div></form></div></div>@endcan
    </div>
@endsection
