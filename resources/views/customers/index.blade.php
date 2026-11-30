@extends('layouts.master')
@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <div class="row"><div class="col-12">
                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                    <h4 class="mb-sm-0">Customers</h4>
                    <div class="page-title-right"><ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="javascript:void(0);">Sales</a></li>
                        <li class="breadcrumb-item active">Customers</li>
                    </ol></div>
                </div>
            </div></div>

            @include('sales._alerts')

            <div class="card"><div class="card-body">
                <form method="GET" action="{{ route('customers.index') }}" class="row g-3 align-items-end">
                    <div class="col-md-4"><label class="form-label" for="q">Search name or phone</label>
                        <input type="text" class="form-control" id="q" name="q" value="{{ $search }}"></div>
                    <div class="col-md-3"><label class="form-label" for="kindFilter">Type</label>
                        <select class="form-select" id="kindFilter" name="kind"><option value="">All</option>@foreach ($kinds as $k => $l)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ strtok($l, ' ') }}</option>@endforeach</select></div>
                    <div class="col-md-4 d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Search</button>
                        @can('Create customer')
                            <button type="button" class="btn btn-success" id="add-customer-btn">Add customer</button>
                        @endcan
                    </div>
                </form>
            </div></div>

            <div class="card"><div class="card-body">
                <div class="table-responsive">
                    <table class="table table-nowrap align-middle mb-0">
                        <thead class="table-active"><tr>
                            <th>Name</th><th>Type</th><th>Phone</th><th>Address</th><th class="text-end">Invoices</th>
                            <th class="text-end">Billed (₦)</th><th class="text-end">Owes (₦)</th><th class="text-end">Action</th>
                        </tr></thead>
                        <tbody>
                        @forelse ($customers as $c)
                            @php $owes = max((float) $c->sales_sum_total - (float) ($paid[$c->id] ?? 0), 0); @endphp
                            <tr>
                                <td><a href="{{ route('customers.show', $c) }}" class="fw-medium">{{ $c->name }}</a>@unless ($c->active)<span class="badge bg-light text-muted ms-1">inactive</span>@endunless</td>
                                <td>{{ $c->shortKind() }}<div class="fs-11 text-muted">{{ $c->termsLabel() }}{{ $c->credit_limit !== null ? ' · limit ₦' . number_format($c->credit_limit) : '' }}</div></td>
                                <td>{{ $c->phone }}</td>
                                <td>{{ $c->address }}</td>
                                <td class="text-end">
                                    @can('View sale')
                                        <a href="{{ route('sales.index', ['customer_id' => $c->id, 'from' => '2000-01-01']) }}">{{ $c->sales_count }}</a>
                                    @else {{ $c->sales_count }} @endcan
                                </td>
                                <td class="text-end">{{ number_format((float) $c->sales_sum_total, 2) }}</td>
                                <td class="text-end {{ $owes > 0 ? 'text-danger' : '' }}">{{ number_format($owes, 2) }}</td>
                                <td class="text-end">
                                    @can('Update customer')
                                        <button type="button" class="btn btn-sm btn-subtle-primary edit-customer-btn"
                                            data-url="{{ route('customers.update', $c) }}"
                                            data-customer="{{ json_encode(['name' => $c->name, 'kind' => $c->kind, 'contact_person' => $c->contact_person, 'phone' => $c->phone, 'email' => $c->email, 'address' => $c->address, 'credit_limit' => $c->credit_limit, 'payment_terms_days' => $c->payment_terms_days, 'notes' => $c->notes]) }}">Edit</button>
                                    @endcan
                                    @can('Delete customer')
                                        <form method="POST" action="{{ route('customers.destroy', $c) }}" class="d-inline" onsubmit="return confirm('Delete this customer?');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-subtle-danger">Delete</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No customers yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $customers->links() }}</div>
            </div></div>
        </div>
    </div>
</div>

<div class="modal fade" id="customerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('customers.store') }}" id="customer-form" class="modal-content" autocomplete="off">
            @csrf
            <input type="hidden" name="_method" value="POST" id="customer-method">
            <div class="modal-header"><h5 class="modal-title" id="customer-title">Add customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label" for="name">Name</label>
                    <input type="text" class="form-control" id="name" name="name" maxlength="255" required></div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label" for="kind">Type</label>
                        <select class="form-select" id="kind" name="kind">@foreach ($kinds as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                    <div class="col-6"><label class="form-label" for="contact_person">Contact person</label>
                        <input type="text" class="form-control" id="contact_person" name="contact_person" maxlength="255"></div>
                </div>
                <div class="mb-3"><label class="form-label" for="phone">Phone</label>
                    <input type="text" class="form-control" id="phone" name="phone" maxlength="40"></div>
                <div class="mb-3"><label class="form-label" for="email">Email</label>
                    <input type="email" class="form-control" id="email" name="email" maxlength="255"></div>
                <div class="mb-3"><label class="form-label" for="address">Address</label>
                    <input type="text" class="form-control" id="address" name="address" maxlength="255"></div>
                <div class="row g-2 mb-1">
                    <div class="col-6"><label class="form-label" for="credit_limit">Credit limit (₦)</label>
                        <input type="number" step="any" min="0" class="form-control" id="credit_limit" name="credit_limit" placeholder="Blank = no limit"></div>
                    <div class="col-6"><label class="form-label" for="payment_terms_days">Days to pay</label>
                        <input type="number" min="0" max="365" class="form-control" id="payment_terms_days" name="payment_terms_days"></div>
                </div>
                <div class="form-text mb-3">A limit of 0 means cash only. Days to pay 0 means pay on delivery.</div>
                <div class="mb-3"><label class="form-label" for="notes">Notes</label>
                    <input type="text" class="form-control" id="notes" name="notes" maxlength="255"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('customerModal');
    const form = document.getElementById('customer-form');
    const method = document.getElementById('customer-method');
    const title = document.getElementById('customer-title');
    const storeUrl = @json(route('customers.store'));
    const fields = ['name', 'kind', 'contact_person', 'phone', 'email', 'address', 'credit_limit', 'payment_terms_days', 'notes'];
    const defaults = {kind: 'retailer', payment_terms_days: 0};

    function open(url, httpMethod, heading, values) {
        form.action = url; method.value = httpMethod; title.textContent = heading;
        fields.forEach(f => { form.elements[f].value = (values && values[f] != null) ? values[f] : (defaults[f] ?? ''); });
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
    const addBtn = document.getElementById('add-customer-btn');
    if (addBtn) addBtn.addEventListener('click', () => open(storeUrl, 'POST', 'Add customer', null));
    document.querySelectorAll('.edit-customer-btn').forEach(btn => {
        btn.addEventListener('click', () => open(btn.dataset.url, 'PUT', 'Edit customer', JSON.parse(btn.dataset.customer)));
    });
});
</script>
@endsection
