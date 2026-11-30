@extends('layouts.page')
@php
    $editing = $po->exists;
    $lines = old('lines', $editing ? $po->lines->map(fn ($l) => $l->only(['store_item_id', 'description', 'quantity', 'unit', 'unit_price', 'category', 'enterprise']))->all() : ($prefill ?: [[]]));
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-shopping-cart-2-line', 'title' => $editing ? 'Edit ' . $po->po_number : 'New purchase order',
        'subtitle' => 'Pick store items so deliveries go straight into the store with their batch and expiry. For a service or something not kept in the store, leave the item blank and describe it.',
        'crumbs' => ['Purchasing' => route('purchases.index'), ($editing ? $po->po_number : 'New order') => null]])

    <form method="POST" action="{{ $editing ? route('purchases.orders.update', $po) : route('purchases.orders.store') }}" id="poForm" autocomplete="off">
        @csrf @if ($editing) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-xl-4">
                <div class="card"><div class="card-body row g-2">
                    <div class="col-12"><label class="form-label">Supplier</label>
                        <select name="supplier_id" class="form-select" required><option value="">Choose…</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id', $po->supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select>
                        <a href="{{ route('suppliers.index') }}" class="fs-12">Add a supplier</a></div>
                    <div class="col-6"><label class="form-label">Order date</label><input type="date" name="ordered_on" class="form-control" value="{{ old('ordered_on', $po->ordered_on?->toDateString()) }}" required></div>
                    <div class="col-6"><label class="form-label">Expected</label><input type="date" name="expected_on" class="form-control" value="{{ old('expected_on', $po->expected_on?->toDateString()) }}"></div>
                    <div class="col-12"><label class="form-label">Deliver to</label><input name="deliver_to" class="form-control" value="{{ old('deliver_to', $po->deliver_to) }}" placeholder="e.g. main store, poultry house B"></div>
                    <div class="col-12"><label class="form-label">Notes for the supplier</label><textarea name="notes" rows="3" class="form-control">{{ old('notes', $po->notes) }}</textarea></div>
                </div></div>
            </div>
            <div class="col-xl-8">
                <div class="card">
                    <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Items</h5><button type="button" class="btn btn-sm btn-soft-primary" id="addLine"><i class="ri-add-line"></i> Add a line</button></div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0" id="linesTable">
                            <thead class="table-light"><tr><th style="min-width:220px">Item</th><th style="width:110px">Quantity</th><th style="width:90px">Unit</th><th style="width:130px">Price (₦)</th><th class="text-end" style="width:120px">Amount</th><th style="width:36px"></th></tr></thead>
                            <tbody>
                                @foreach ($lines as $i => $l)
                                    <tr class="line">
                                        <td><select name="lines[{{ $i }}][store_item_id]" class="form-select form-select-sm item"><option value="">Other / service (describe)</option>
                                                @foreach ($items as $it)<option value="{{ $it->id }}" data-unit="{{ $it->unit }}" data-cost="{{ $it->last_cost }}" @selected(($l['store_item_id'] ?? null) == $it->id)>{{ $it->name }}</option>@endforeach</select>
                                            <input name="lines[{{ $i }}][description]" class="form-control form-control-sm mt-1 desc" value="{{ $l['description'] ?? '' }}" placeholder="Description">
                                            <div class="row g-1 mt-1 other">
                                                <div class="col-6"><select name="lines[{{ $i }}][category]" class="form-select form-select-sm">@foreach ($categories as $k => $c)<option value="{{ $k }}" @selected(($l['category'] ?? 'other') === $k)>{{ $c }}</option>@endforeach</select></div>
                                                <div class="col-6"><select name="lines[{{ $i }}][enterprise]" class="form-select form-select-sm">@foreach ($enterprises as $k => $e)<option value="{{ $k }}" @selected(($l['enterprise'] ?? 'general') === $k)>{{ $e }}</option>@endforeach</select></div>
                                            </div></td>
                                        <td><input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" class="form-control form-control-sm qty" value="{{ isset($l['quantity']) ? $l['quantity'] + 0 : '' }}"></td>
                                        <td><input name="lines[{{ $i }}][unit]" class="form-control form-control-sm unit" value="{{ $l['unit'] ?? '' }}"></td>
                                        <td><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_price]" class="form-control form-control-sm price" value="{{ isset($l['unit_price']) ? $l['unit_price'] + 0 : '' }}"><div class="fs-11 text-muted last"></div></td>
                                        <td class="text-end amount">—</td>
                                        <td><button type="button" class="btn btn-sm btn-link text-danger remove"><i class="ri-close-line"></i></button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr><td colspan="4" class="text-end">Delivery charge (₦)</td><td><input type="number" step="any" min="0" name="delivery_cost" id="fee" class="form-control form-control-sm text-end" value="{{ old('delivery_cost', $po->delivery_cost ?: '') }}"></td><td></td></tr>
                                <tr class="fw-semibold"><td colspan="4" class="text-end">Total</td><td class="text-end" id="total">—</td><td></td></tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="card-footer d-flex gap-2"><button class="btn btn-success">{{ $editing ? 'Save changes' : 'Save draft' }}</button><a href="{{ $editing ? route('purchases.orders.show', $po) : route('purchases.index') }}" class="btn btn-light">Cancel</a></div>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tbody = document.querySelector('#linesTable tbody');
    const naira = v => '₦' + Number(v).toLocaleString('en-NG', {maximumFractionDigits: 2});
    let index = tbody.querySelectorAll('tr.line').length;
    function setup(tr, fill) {
        const o = tr.querySelector('.item').selectedOptions[0];
        const stock = o && o.value;
        tr.querySelector('.other').style.display = stock ? 'none' : '';
        tr.querySelector('.desc').placeholder = stock ? 'Description (optional)' : 'What is it? e.g. tractor ploughing, 2 acres';
        tr.querySelector('.last').textContent = stock && o.dataset.cost ? 'last paid ₦' + Number(o.dataset.cost).toLocaleString() : '';
        if (fill && stock) {
            tr.querySelector('.unit').value = o.dataset.unit;
            if (!tr.querySelector('.price').value && o.dataset.cost) tr.querySelector('.price').value = o.dataset.cost;
        }
    }
    function totals() {
        let t = 0;
        tbody.querySelectorAll('tr.line').forEach(tr => {
            const a = (parseFloat(tr.querySelector('.qty').value) || 0) * (parseFloat(tr.querySelector('.price').value) || 0);
            tr.querySelector('.amount').textContent = a ? naira(a) : '—'; t += a;
        });
        document.getElementById('total').textContent = naira(t + (parseFloat(document.getElementById('fee').value) || 0));
    }
    tbody.querySelectorAll('tr.line').forEach(tr => setup(tr, true));
    tbody.addEventListener('change', e => { if (e.target.classList.contains('item')) setup(e.target.closest('tr'), true); totals(); });
    tbody.addEventListener('input', totals);
    tbody.addEventListener('click', e => {
        if (!e.target.closest('.remove')) return;
        if (tbody.querySelectorAll('tr.line').length > 1) e.target.closest('tr').remove(); else e.target.closest('tr').querySelectorAll('input').forEach(i => i.value = '');
        totals();
    });
    document.getElementById('addLine').addEventListener('click', () => {
        const tr = tbody.querySelector('tr.line').cloneNode(true);
        tr.querySelectorAll('[name]').forEach(el => { el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + index + ']'); if (el.tagName === 'INPUT') el.value = ''; });
        tr.querySelector('.item').selectedIndex = 0;
        index++; tbody.appendChild(tr); setup(tr, false); totals();
    });
    document.getElementById('fee').addEventListener('input', totals);
    totals();
});
</script>
@endpush
