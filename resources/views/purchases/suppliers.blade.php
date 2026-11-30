@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-store-2-line', 'title' => 'Suppliers',
        'subtitle' => 'Feed mills, agro-dealers, vet pharmacies, packaging and service providers the farm buys from.', 'crumbs' => ['Purchasing' => route('purchases.index'), 'Suppliers' => null]])
    @include('purchases._nav')
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header"><form method="GET" class="d-flex gap-1"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search name or phone">
                    <select name="kind" class="form-select form-select-sm w-auto"><option value="">All types</option>@foreach ($kinds as $k => $l)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ trim(strtok($l, '(/')) }}</option>@endforeach</select><button class="btn btn-sm btn-light"><i class="ri-search-line"></i></button></form></div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Supplier</th><th>Type</th><th>Phone</th><th>Terms</th><th class="text-end">Owed</th></tr></thead>
                        <tbody>
                            @forelse ($suppliers as $s)
                                @php $owed = round((float) $s->billed - (float) $s->paid, 2); @endphp
                                <tr class="{{ $s->active ? '' : 'text-muted' }}"><td><a href="{{ route('suppliers.show', $s) }}" class="fw-medium">{{ $s->name }}</a>@unless ($s->active)<span class="badge bg-light text-muted ms-1">inactive</span>@endunless @if ($s->contact_person)<div class="fs-11 text-muted">{{ $s->contact_person }}</div>@endif</td>
                                    <td class="fs-13">{{ $s->shortKind() }}</td><td>{{ $s->phone }}</td><td class="fs-13">{{ $s->termsLabel() }}</td>
                                    <td class="text-end">{{ $owed > 0.004 ? '₦' . number_format($owed) : ($owed < -0.004 ? '₦' . number_format(-$owed) . ' advance' : '—') }}</td></tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">No suppliers yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($suppliers->hasPages())<div class="card-footer">{{ $suppliers->links() }}</div>@endif
            </div>
        </div>
        <div class="col-xl-4">
            @can('Create purchases')
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Add a supplier</h5></div>
                    <form method="POST" action="{{ route('suppliers.store') }}" class="card-body row g-2">@csrf @include('purchases._supplier-fields', ['s' => null])
                        <div class="col-12"><button class="btn btn-success btn-sm">Add supplier</button></div></form></div>
            @endcan
        </div>
    </div>
@endsection
