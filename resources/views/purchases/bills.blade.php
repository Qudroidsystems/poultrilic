@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-bill-line', 'title' => 'Supplier bills',
        'subtitle' => 'Suppliers\' invoices to the farm. A bill is checked against the order and what was received before it is posted; posted bills are what the farm owes.',
        'crumbs' => ['Purchasing' => route('purchases.index'), 'Supplier bills' => null],
        'actions' => auth()->user()->can('Create purchases') ? '<a href="' . route('purchases.bills.create') . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> Enter a bill</a>' : ''])
    @include('purchases._nav')
    <div class="card">
        <div class="card-header"><form method="GET" class="d-flex gap-1">
            <select name="show" class="form-select form-select-sm w-auto" onchange="this.form.submit()">@foreach (['unpaid' => 'Unpaid', 'draft' => 'Drafts (not posted)', 'paid' => 'Paid', 'all' => 'All'] as $k => $l)<option value="{{ $k }}" @selected($show === $k)>{{ $l }}</option>@endforeach</select>
            <select name="supplier" class="form-select form-select-sm w-auto" onchange="this.form.submit()"><option value="">All suppliers</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select>
        </form></div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Bill</th><th>Supplier</th><th>Their invoice</th><th>Order</th><th>Due</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Balance</th></tr></thead>
                <tbody>
                    @forelse ($bills as $b)
                        <tr><td><a href="{{ route('purchases.bills.show', $b) }}" class="fw-medium">{{ $b->bill_number }}</a><div class="fs-11 text-muted">{{ $b->bill_date->format('j M') }}</div></td>
                            <td>{{ $b->supplier->name }}</td><td>{{ $b->supplier_invoice_no ?? '—' }}</td><td>{{ $b->order?->po_number ?? '—' }}</td>
                            <td class="{{ $b->isOverdue($today) ? 'text-danger fw-medium' : '' }}">{{ $b->due_on?->format('j M') ?? '—' }}</td>
                            <td><span class="badge bg-{{ ['draft' => 'secondary', 'void' => 'dark', 'paid' => 'success', 'part paid' => 'warning', 'unpaid' => 'danger'][$b->paymentStatus()] ?? 'secondary' }}-subtle text-{{ ['draft' => 'secondary', 'void' => 'dark', 'paid' => 'success', 'part paid' => 'warning', 'unpaid' => 'danger'][$b->paymentStatus()] ?? 'secondary' }}">{{ $b->paymentStatus() }}</span></td>
                            <td class="text-end">₦{{ number_format($b->total) }}</td><td class="text-end">{{ $b->status === 'posted' ? '₦' . number_format($b->balance) : '—' }}</td></tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No bills here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($bills->hasPages())<div class="card-footer">{{ $bills->links() }}</div>@endif
    </div>
@endsection
