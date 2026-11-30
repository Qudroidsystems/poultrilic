@extends('layouts.page')
@php
    $editing = $bill->exists;
    $lines = old('lines', $prefill ?: [[]]);
    $poLines = $po ? $po->lines->keyBy('id') : collect();
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-bill-line', 'title' => $editing ? 'Edit ' . $bill->bill_number : 'Enter a supplier bill',
        'subtitle' => $po ? 'Filled in from ' . $po->po_number . ': everything received and not yet billed, at the order price. Change the quantities and prices to match the supplier\'s invoice.' : 'Copy the supplier\'s invoice. Choose a purchase order to fill it in from what was received.',
        'crumbs' => ['Purchasing' => route('purchases.index'), 'Supplier bills' => route('purchases.bills.index'), ($editing ? $bill->bill_number : 'New bill') => null]])

    <form method="POST" action="{{ $editing ? route('purchases.bills.update', $bill) : route('purchases.bills.store') }}" autocomplete="off">
        @csrf @if ($editing) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-xl-4">
                <div class="card"><div class="card-body row g-2">
                    <div class="col-12"><label class="form-label">Purchase order</label>
                        <select name="purchase_order_id" class="form-select" onchange="if (!{{ $editing ? 'true' : 'false' }}) location = '{{ route('purchases.bills.create') }}?order=' + this.value">
                            <option value="">None (direct purchase or service)</option>@foreach ($orders as $o)<option value="{{ $o->id }}" @selected(old('purchase_order_id', $bill->purchase_order_id) == $o->id)>{{ $o->po_number }} · {{ $o->supplier->name }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Supplier</label><select name="supplier_id" class="form-select" required><option value="">Choose…</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id', $bill->supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Their invoice number</label><input name="supplier_invoice_no" class="form-control" value="{{ old('supplier_invoice_no', $bill->supplier_invoice_no) }}"></div>
                    <div class="col-6"><label class="form-label">Invoice date</label><input type="date" name="bill_date" class="form-control" value="{{ old('bill_date', $bill->bill_date?->toDateString()) }}" required></div>
                    <div class="col-6"><label class="form-label">Due</label><input type="date" name="due_on" class="form-control" value="{{ old('due_on', $bill->due_on?->toDateString()) }}" placeholder="from terms"></div>
                    <div class="col-12 fs-11 text-muted">Leave "Due" blank to use the supplier's payment terms.</div>
                    <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control">{{ old('notes', $bill->notes) }}</textarea></div>
                </div></div>
            </div>
            <div class="col-xl-8">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Lines</h5><p class="fs-12 text-muted mb-0">Store items are already costed into the store; services and one-off goods become expenses for the enterprise, flock or crop season you choose when the bill is posted.</p></div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light"><tr><th style="min-width:240px">Item / description</th><th style="width:110px">Quantity</th><th style="width:80px">Unit</th><th style="width:130px">Price (₦)</th></tr></thead>
                            <tbody>
                                @foreach (array_merge($lines, $po ? [] : [[], []]) as $i => $l)
                                    @php $pl = $poLines[$l['purchase_order_line_id'] ?? 0] ?? null; @endphp
                                    <tr>
                                        <td>
                                            @if ($pl)
                                                <input type="hidden" name="lines[{{ $i }}][purchase_order_line_id]" value="{{ $pl->id }}">
                                                <div class="fw-medium">{{ $pl->description }}</div><div class="fs-11 text-muted">ordered {{ $pl->quantity + 0 }} at ₦{{ number_format($pl->unit_price, 2) }} · received {{ $pl->received_quantity + 0 }} · billed {{ $pl->billed_quantity + 0 }}</div>
                                            @else
                                                <select name="lines[{{ $i }}][store_item_id]" class="form-select form-select-sm"><option value="">Service / other (describe below)</option>@foreach ($items as $it)<option value="{{ $it->id }}" @selected(($l['store_item_id'] ?? null) == $it->id)>{{ $it->name }}</option>@endforeach</select>
                                                <input name="lines[{{ $i }}][description]" class="form-control form-control-sm mt-1" value="{{ $l['description'] ?? '' }}" placeholder="Description">
                                            @endif
                                            @if (! $pl || ! $pl->isStock())
                                                <div class="row g-1 mt-1">
                                                    <div class="col-6 col-md-3"><select name="lines[{{ $i }}][category]" class="form-select form-select-sm" title="Expense category">@foreach ($categories as $k => $c)<option value="{{ $k }}" @selected(($l['category'] ?? 'other') === $k)>{{ $c }}</option>@endforeach</select></div>
                                                    <div class="col-6 col-md-3"><select name="lines[{{ $i }}][enterprise]" class="form-select form-select-sm">@foreach ($enterprises as $k => $e)<option value="{{ $k }}" @selected(($l['enterprise'] ?? 'general') === $k)>{{ $e }}</option>@endforeach</select></div>
                                                    <div class="col-6 col-md-3"><select name="lines[{{ $i }}][flock_id]" class="form-select form-select-sm"><option value="">No flock</option>@foreach ($flocks as $f)<option value="{{ $f->id }}" @selected(($l['flock_id'] ?? null) == $f->id)>{{ $f->name }}</option>@endforeach</select></div>
                                                    <div class="col-6 col-md-3"><select name="lines[{{ $i }}][crop_season_id]" class="form-select form-select-sm"><option value="">No crop season</option>@foreach ($seasons as $s)<option value="{{ $s->id }}" @selected(($l['crop_season_id'] ?? null) == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
                                                </div>
                                            @endif
                                        </td>
                                        <td><input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" class="form-control form-control-sm" value="{{ isset($l['quantity']) ? $l['quantity'] + 0 : '' }}"></td>
                                        <td><input name="lines[{{ $i }}][unit]" class="form-control form-control-sm" value="{{ $l['unit'] ?? '' }}"></td>
                                        <td><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_price]" class="form-control form-control-sm" value="{{ isset($l['unit_price']) ? $l['unit_price'] + 0 : '' }}"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><td colspan="3" class="text-end">Delivery charge (₦)</td><td><input type="number" step="any" min="0" name="delivery_cost" class="form-control form-control-sm" value="{{ old('delivery_cost', $bill->delivery_cost ?: '') }}"></td></tr></tfoot>
                        </table>
                    </div>
                    <div class="card-footer d-flex gap-2"><button class="btn btn-success">Save draft bill</button><a href="{{ route('purchases.bills.index') }}" class="btn btn-light">Cancel</a></div>
                </div>
            </div>
        </div>
    </form>
@endsection
