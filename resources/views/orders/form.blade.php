@extends('layouts.page')
@php
    use App\Models\Order;
    $editing = $order->exists;
    $lines = old('lines', $editing ? $order->lines->map(fn ($l) => ['produce_product_id' => $l->produce_product_id, 'grade' => $l->grade, 'quantity' => $l->quantity + 0, 'unit_price' => $l->unit_price + 0, 'notes' => $l->notes])->all() : [[]]);
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-shopping-basket-2-line', 'title' => $editing ? 'Edit ' . $order->order_number : 'New order',
        'subtitle' => 'Prices fill in from the price list for this type of customer; you can change them. The order is saved as a draft (a quotation) until you confirm it.',
        'crumbs' => ['Order book' => route('orders.index'), ($editing ? $order->order_number : 'New order') => null]])

    <form method="POST" action="{{ $editing ? route('orders.update', $order) : route('orders.store') }}" id="orderForm" autocomplete="off">
        @csrf @if ($editing) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-xl-4">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Customer and delivery</h5></div>
                    <div class="card-body row g-2">
                        <div class="col-12"><label class="form-label">Customer</label>
                            <select name="customer_id" id="customer" class="form-select" required>
                                <option value="">Choose…</option>
                                @foreach ($customers as $c)
                                    <option value="{{ $c->id }}" data-kind="{{ $c->kind }}" data-address="{{ $c->address }}" data-terms="{{ $c->termsLabel() }}"
                                        data-limit="{{ $c->credit_limit === null ? '' : number_format($c->credit_limit) }}" @selected(old('customer_id', $order->customer_id) == $c->id)>{{ $c->name }} · {{ $c->shortKind() }}</option>
                                @endforeach
                            </select>
                            <div class="form-text" id="customerInfo"></div>
                            @can('Create customer')<a href="{{ route('customers.index') }}" class="fs-12">Add a new customer</a>@endcan
                        </div>
                        <div class="col-6"><label class="form-label">Order date</label><input type="date" name="ordered_on" class="form-control" value="{{ old('ordered_on', $order->ordered_on?->toDateString()) }}" max="{{ \App\Services\DiaryRecorder::today() }}" required></div>
                        <div class="col-6"><label class="form-label">Wanted on</label><input type="date" name="wanted_on" class="form-control" value="{{ old('wanted_on', $order->wanted_on?->toDateString()) }}"></div>
                        <div class="col-12"><label class="form-label">Delivery</label>
                            <div class="d-flex gap-3">@foreach (Order::METHODS as $k => $l)<label class="form-check"><input type="radio" class="form-check-input" name="delivery_method" value="{{ $k }}" @checked(old('delivery_method', $order->delivery_method) === $k)> {{ $l }}</label>@endforeach</div></div>
                        <div class="col-12" id="addressWrap"><label class="form-label">Deliver to</label><input name="delivery_address" id="address" class="form-control" value="{{ old('delivery_address', $order->delivery_address) }}" placeholder="Leave blank to use the customer's address"></div>
                        <div class="col-12"><label class="form-label">Customer's order / PO number</label><input name="customer_ref" class="form-control" value="{{ old('customer_ref', $order->customer_ref) }}"></div>
                        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control">{{ old('notes', $order->notes) }}</textarea></div>
                    </div>
                </div>
            </div>
            <div class="col-xl-8">
                <div class="card">
                    <div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">What they want</h5>
                        <button type="button" class="btn btn-sm btn-soft-primary" id="addLine"><i class="ri-add-line"></i> Add a product</button></div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0" id="linesTable">
                            <thead class="table-light"><tr><th style="min-width:180px">Product</th><th style="width:120px">Grade</th><th style="width:130px">Quantity</th><th style="width:140px">Price (₦)</th><th class="text-end" style="width:130px">Amount</th><th style="width:40px"></th></tr></thead>
                            <tbody>
                                @foreach ($lines as $i => $l)
                                    <tr class="line">
                                        <td><select name="lines[{{ $i }}][produce_product_id]" class="form-select form-select-sm product"><option value="">Choose…</option>
                                            @foreach ($products as $p)<option value="{{ $p->id }}" data-unit="{{ $p->unit }}" data-grades='@json($p->gradeList())' data-default="{{ $p->default_price }}" @selected(($l['produce_product_id'] ?? null) == $p->id)>{{ $p->name }}</option>@endforeach</select>
                                            <input name="lines[{{ $i }}][notes]" class="form-control form-control-sm mt-1" placeholder="Note (size, packing…)" value="{{ $l['notes'] ?? '' }}"></td>
                                        <td><select name="lines[{{ $i }}][grade]" class="form-select form-select-sm grade" data-value="{{ $l['grade'] ?? '' }}"><option value="">Any</option></select></td>
                                        <td><div class="input-group input-group-sm"><input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" class="form-control qty" value="{{ $l['quantity'] ?? '' }}"><span class="input-group-text unit">—</span></div></td>
                                        <td><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_price]" class="form-control form-control-sm price" value="{{ $l['unit_price'] ?? '' }}"><div class="fs-11 text-muted priceNote"></div></td>
                                        <td class="text-end amount">—</td>
                                        <td><button type="button" class="btn btn-sm btn-link text-danger remove" title="Remove"><i class="ri-close-line"></i></button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr><td colspan="4" class="text-end">Subtotal</td><td class="text-end" id="subtotal">—</td><td></td></tr>
                                <tr><td colspan="4" class="text-end">Delivery fee (₦)</td><td><input type="number" step="any" min="0" name="delivery_fee" id="fee" class="form-control form-control-sm text-end" value="{{ old('delivery_fee', $order->delivery_fee ?: '') }}"></td><td></td></tr>
                                <tr><td colspan="4" class="text-end">Discount (₦)</td><td><input type="number" step="any" min="0" name="discount" id="discount" class="form-control form-control-sm text-end" value="{{ old('discount', $order->discount ?: '') }}"></td><td></td></tr>
                                <tr class="fw-semibold"><td colspan="4" class="text-end">Total</td><td class="text-end" id="total">—</td><td></td></tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="card-footer d-flex gap-2">
                        <button class="btn btn-success">{{ $editing ? 'Save changes' : 'Save draft' }}</button>
                        <a href="{{ $editing ? route('orders.show', $order) : route('orders.index') }}" class="btn btn-light">Cancel</a>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const prices = @json($prices);
    const form = document.getElementById('orderForm');
    const tbody = document.querySelector('#linesTable tbody');
    const customer = document.getElementById('customer');
    const naira = v => '₦' + Number(v).toLocaleString('en-NG', {maximumFractionDigits: 2});
    let index = tbody.querySelectorAll('tr.line').length;

    function kind() { return customer.selectedOptions[0]?.dataset.kind || null; }
    function lookup(pid, grade) {
        const date = form.elements['ordered_on'].value;
        const k = kind();
        const rows = prices.filter(r => r.p == pid && (!r.from || r.from <= date) && (r.k === null || r.k === k) && (r.g === null || r.g === (grade || null)));
        rows.sort((a, b) => ((b.k ? 2 : 0) + (b.g ? 1 : 0)) - ((a.k ? 2 : 0) + (a.g ? 1 : 0)) || (b.from || '').localeCompare(a.from || ''));
        return rows[0] ? {price: rows[0].price, note: 'price list' + (rows[0].k ? ' · ' + rows[0].k : '') + (rows[0].g ? ' · grade ' + rows[0].g : '')} : null;
    }
    function setup(tr, fillPrice) {
        const opt = tr.querySelector('.product').selectedOptions[0];
        const grade = tr.querySelector('.grade');
        const keep = grade.dataset.value || grade.value;
        grade.innerHTML = '<option value="">Any</option>';
        (opt && opt.dataset.grades ? JSON.parse(opt.dataset.grades) : []).forEach(g => grade.add(new Option(g, g, false, g === keep)));
        grade.dataset.value = '';
        tr.querySelector('.unit').textContent = opt && opt.value ? opt.dataset.unit : '—';
        if (fillPrice && opt && opt.value) {
            const hit = lookup(opt.value, grade.value);
            const price = hit ? hit.price : (opt.dataset.default || '');
            tr.querySelector('.price').value = price;
            tr.querySelector('.priceNote').textContent = hit ? hit.note : (price ? 'product default' : 'no price set');
        }
    }
    function totals() {
        let sub = 0;
        tbody.querySelectorAll('tr.line').forEach(tr => {
            const a = (parseFloat(tr.querySelector('.qty').value) || 0) * (parseFloat(tr.querySelector('.price').value) || 0);
            tr.querySelector('.amount').textContent = a ? naira(a) : '—';
            sub += a;
        });
        const total = Math.max(sub + (parseFloat(document.getElementById('fee').value) || 0) - (parseFloat(document.getElementById('discount').value) || 0), 0);
        document.getElementById('subtotal').textContent = naira(sub);
        document.getElementById('total').textContent = naira(total);
    }
    function customerInfo() {
        const o = customer.selectedOptions[0];
        document.getElementById('customerInfo').textContent = o && o.value ? (o.dataset.terms + (o.dataset.limit ? ' · credit limit ₦' + o.dataset.limit : ' · no credit limit') + (o.dataset.address ? ' · ' + o.dataset.address : '')) : '';
    }
    function method() {
        const pickup = form.querySelector('input[name=delivery_method]:checked')?.value === 'pickup';
        document.getElementById('addressWrap').style.display = pickup ? 'none' : '';
    }

    tbody.querySelectorAll('tr.line').forEach(tr => setup(tr, false));
    tbody.addEventListener('change', e => {
        const tr = e.target.closest('tr.line');
        if (e.target.classList.contains('product')) setup(tr, true);
        if (e.target.classList.contains('grade')) {
            const hit = lookup(tr.querySelector('.product').value, e.target.value);
            if (hit) { tr.querySelector('.price').value = hit.price; tr.querySelector('.priceNote').textContent = hit.note; }
        }
        totals();
    });
    tbody.addEventListener('input', totals);
    tbody.addEventListener('click', e => {
        if (!e.target.closest('.remove')) return;
        if (tbody.querySelectorAll('tr.line').length > 1) e.target.closest('tr').remove(); else e.target.closest('tr').querySelectorAll('input').forEach(i => i.value = '');
        totals();
    });
    document.getElementById('addLine').addEventListener('click', () => {
        const tr = tbody.querySelector('tr.line').cloneNode(true);
        tr.querySelectorAll('[name]').forEach(el => { el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + index + ']'); if (el.tagName !== 'SELECT') el.value = ''; else el.selectedIndex = 0; });
        tr.querySelector('.grade').dataset.value = '';
        tr.querySelector('.priceNote').textContent = '';
        index++;
        tbody.appendChild(tr);
        setup(tr, false);
        totals();
    });
    customer.addEventListener('change', () => {
        customerInfo();
        tbody.querySelectorAll('tr.line').forEach(tr => { if (tr.querySelector('.product').value) setup(tr, true); });
        totals();
    });
    form.querySelectorAll('input[name=delivery_method]').forEach(r => r.addEventListener('change', method));
    ['fee', 'discount'].forEach(id => document.getElementById(id).addEventListener('input', totals));
    customerInfo(); method(); totals();
});
</script>
@endpush
