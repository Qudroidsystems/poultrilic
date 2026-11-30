@extends('layouts.page')
@php use App\Models\ProduceProduct as PP; $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-archive-line', 'title' => 'Produce register',
        'subtitle' => 'Every product recorded as a numbered lot and followed to sale, use or loss. Oldest stock is listed first so it goes out first.',
        'crumbs' => ['Overview' => route('poultry.overview'), 'Produce register' => null]])

    <div class="row g-3 mb-3">
        @forelse ($stock as $s)
            <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => $s['product']->name . ' in store', 'value' => $q($s['total']) . ' ' . $s['product']->unit,
                'sub' => $s['grades']->map(fn ($v, $g) => ($g ?: 'ungraded') . ' ' . $q($v))->implode(' · ') . '<br>oldest from ' . \Carbon\Carbon::parse($s['oldest'])->format('j M'),
                'icon' => 'ri-archive-line', 'tone' => 'success'])</div>
        @empty
            <div class="col-12"><div class="alert alert-light mb-0">No produce in store. Harvests and other lots appear here.</div></div>
        @endforelse
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex flex-wrap gap-2 align-items-center"><h5 class="card-title mb-0 flex-grow-1">Lots</h5>
                    <form method="GET" class="d-flex gap-2">
                        <select name="product" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All products</option>@foreach ($products as $p)<option value="{{ $p->id }}" @selected($productId === $p->id)>{{ $p->name }}</option>@endforeach</select>
                        <select name="show" class="form-select form-select-sm" onchange="this.form.submit()"><option value="in_stock">In store</option><option value="all" @selected($show === 'all')>All lots</option></select>
                    </form></div>
                <form method="GET" action="{{ route('produce.labels') }}" target="_blank">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th style="width:28px"></th><th>Lot</th><th>Product · grade</th><th>From</th><th>Date</th><th class="text-end">Produced</th><th class="text-end">In store</th></tr></thead>
                            <tbody>
                                @forelse ($lots as $l)
                                    <tr class="{{ $l->recalled || $l->on_hold ? 'table-danger' : '' }}">
                                        <td><input type="checkbox" class="form-check-input" name="lots[]" value="{{ $l->id }}"></td>
                                        <td><a href="{{ route('produce.show', $l) }}" class="fw-medium">{{ $l->lot_code }}</a>@if ($l->recalled)<span class="badge bg-danger ms-1">Recalled</span>@endif @if ($l->on_hold)<span class="badge bg-danger ms-1" title="{{ $l->hold_reason }}">On hold</span>@endif</td>
                                        <td>{{ $l->product->name }}{{ $l->grade ? ' · ' . $l->grade : '' }}</td>
                                        <td class="fs-13">{{ $l->sourceLabel() }}</td>
                                        <td class="fs-13">{{ $l->produced_on->format('j M') }}@if ($l->best_before && $l->on_hand > 0)<div class="fs-11 {{ $l->best_before->isPast() ? 'text-danger' : 'text-muted' }}">use by {{ $l->best_before->format('j M') }}</div>@endif</td>
                                        <td class="text-end">{{ $q($l->quantity) }}</td>
                                        <td class="text-end fw-semibold">{{ $q($l->on_hand) }} <span class="text-muted fs-12">{{ $l->product->unit }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center text-muted py-4">No lots.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer d-flex justify-content-between align-items-center">{{ $lots->links() }}<button class="btn btn-sm btn-soft-primary"><i class="ri-qr-code-line"></i> Print labels for ticked lots</button></div>
                </form>
            </div>
        </div>
        <div class="col-xl-4">
            @can('Record harvest')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Add a lot</h5><p class="text-muted fs-12 mb-0">Eggs, manure, birds, fish… Crop harvests are recorded from the crop season.</p></div>
                    <form method="POST" action="{{ route('produce.lots.store') }}" class="card-body row g-2">@csrf
                        <div class="col-7"><select name="produce_product_id" class="form-select form-select-sm">@foreach ($products->where('active', true) as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->unit }})</option>@endforeach</select></div>
                        <div class="col-5"><input name="grade" class="form-control form-control-sm" placeholder="Grade"></div>
                        <div class="col-6"><input type="date" name="produced_on" class="form-control form-control-sm" value="{{ \App\Services\DiaryRecorder::today() }}" max="{{ \App\Services\DiaryRecorder::today() }}"></div>
                        <div class="col-6"><input type="number" step="any" min="0" name="quantity" class="form-control form-control-sm" placeholder="Quantity" required></div>
                        <div class="col-6"><select name="flock_id" class="form-select form-select-sm"><option value="">From flock…</option>@foreach ($flocks as $f)<option value="{{ $f->id }}">{{ $f->name }}</option>@endforeach</select></div>
                        <div class="col-6"><select name="storage_unit_id" class="form-select form-select-sm"><option value="">Stored in…</option>@foreach ($stores as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                        <div class="col-12"><button class="btn btn-sm btn-success">Add lot</button></div>
                    </form>
                </div>
            @endcan

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Recent movements</h5></div>
                <div class="list-group list-group-flush">
                    @forelse ($recent as $m)
                        <a href="{{ route('produce.show', $m->lot) }}" class="list-group-item list-group-item-action fs-13">
                            <span class="{{ $m->quantity < 0 ? 'text-danger' : 'text-success' }} fw-semibold">{{ $m->quantity > 0 ? '+' : '' }}{{ $q($m->quantity) }}</span> {{ $m->lot->product->unit }} · {{ $m->typeLabel() }}
                            <div class="text-muted fs-12">{{ $m->lot->lot_code }} · {{ $m->moved_on->format('j M') }}{{ $m->customer ? ' · ' . $m->customer->name : '' }}{{ $m->amount ? ' · ₦' . number_format($m->amount) : '' }}</div></a>
                    @empty
                        <div class="list-group-item text-muted">Nothing yet.</div>
                    @endforelse
                </div>
            </div>

            @can('Manage produce products')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Products</h5></div>
                    <div class="list-group list-group-flush">
                        @foreach ($products as $p)
                            <details class="list-group-item"><summary class="fs-13"><span class="fw-medium">{{ $p->name }}</span> <span class="text-muted">· {{ $p->code }} · {{ $p->unit }}{{ $p->gradeList() ? ' · ' . implode(', ', $p->gradeList()) : '' }}{{ $p->shelf_life_days ? ' · keeps ' . $p->shelf_life_days . ' days' : '' }}</span></summary>
                                <form method="POST" action="{{ route('produce.products.update', $p) }}" class="row g-1 mt-2">@csrf @method('PUT') @include('produce._product', ['p' => $p])</form></details>
                        @endforeach
                        <details class="list-group-item"><summary class="fs-13 text-primary">Add a product</summary>
                            <form method="POST" action="{{ route('produce.products.store') }}" class="row g-1 mt-2">@csrf @include('produce._product', ['p' => null])</form></details>
                    </div>
                </div>
            @endcan
        </div>
    </div>
@endsection
