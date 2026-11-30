@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-price-tag-3-line', 'title' => 'Price list',
        'subtitle' => 'Each product\'s price by type of customer and grade. A new order uses the most specific price that applies on its date (type and grade, then type, then grade, then any), and falls back to the product\'s default price.',
        'crumbs' => ['Order book' => route('orders.index'), 'Price list' => null]])

    <div class="row g-3">
        @foreach ($products as $p)
            @php $rows = $prices->get($p->id, collect()); @endphp
            <div class="col-xl-6">
                <div class="card h-100">
                    <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">{{ $p->name }} <span class="text-muted fs-12">per {{ $p->unit }}</span></h5>
                        <span class="fs-12 text-muted">default {{ $p->default_price !== null ? '₦' . number_format($p->default_price, 2) : 'not set' }}</span></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 fs-13">
                            <thead class="table-light"><tr><th>Customer type</th><th>Grade</th><th>From</th><th class="text-end">Price (₦)</th><th></th></tr></thead>
                            <tbody>
                                @forelse ($rows as $r)
                                    <tr>
                                        <td>{{ $r->customer_kind ? strtok($kinds[$r->customer_kind] ?? $r->customer_kind, ' ') : 'Everyone' }}</td>
                                        <td>{{ $r->grade ?? 'Any' }}</td>
                                        <td>{{ $r->effective_from?->format('j M Y') ?? '—' }}</td>
                                        <td class="text-end fw-medium">{{ number_format($r->unit_price, 2) }}</td>
                                        <td class="text-end">@can('Manage prices')<form method="POST" action="{{ route('orders.prices.destroy', $r) }}" onsubmit="return confirm('Remove this price?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0"><i class="ri-delete-bin-line"></i></button></form>@endcan</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">No prices yet{{ $p->default_price !== null ? '; orders use the default price' : '' }}.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @can('Manage prices')
                        <form method="POST" action="{{ route('orders.prices.store') }}" class="card-footer row g-1">@csrf
                            <input type="hidden" name="produce_product_id" value="{{ $p->id }}">
                            <div class="col-4"><select name="customer_kind" class="form-select form-select-sm"><option value="">Everyone</option>@foreach ($kinds as $k => $l)<option value="{{ $k }}">{{ strtok($l, ' ') }}</option>@endforeach</select></div>
                            <div class="col-2">@if ($p->gradeList())<select name="grade" class="form-select form-select-sm"><option value="">Any</option>@foreach ($p->gradeList() as $g)<option>{{ $g }}</option>@endforeach</select>@else<input name="grade" class="form-control form-control-sm" placeholder="Grade">@endif</div>
                            <div class="col-3"><input type="date" name="effective_from" class="form-control form-control-sm" title="From (optional)"></div>
                            <div class="col-2"><input type="number" step="any" min="0" name="unit_price" class="form-control form-control-sm" placeholder="₦" required></div>
                            <div class="col-1"><button class="btn btn-sm btn-success w-100"><i class="ri-add-line"></i></button></div>
                        </form>
                    @endcan
                </div>
            </div>
        @endforeach
    </div>
@endsection
