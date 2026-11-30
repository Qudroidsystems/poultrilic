@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-inbox-archive-line', 'title' => 'Record a delivery with no order',
        'subtitle' => 'For goods bought without a purchase order (at the market, an emergency purchase). They go into the store at the cost you enter; enter the supplier\'s bill or receipt afterwards.',
        'crumbs' => ['Purchasing' => route('purchases.index'), 'Goods received' => route('purchases.receipts.index'), 'Direct delivery' => null]])
    <form method="POST" action="{{ route('purchases.receipts.store') }}" class="card">@csrf
        <div class="card-body row g-2">
            <div class="col-md-4"><label class="form-label">Supplier</label><select name="supplier_id" class="form-select" required><option value="">Choose…</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Received on</label><input type="date" name="received_on" class="form-control" value="{{ old('received_on', $today) }}" max="{{ $today }}" required></div>
            <div class="col-md-3"><label class="form-label">Their receipt / waybill</label><input name="delivery_ref" class="form-control" value="{{ old('delivery_ref') }}"></div>
            <div class="col-md-3"><label class="form-label">Notes</label><input name="notes" class="form-control" value="{{ old('notes') }}"></div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Item</th><th style="width:110px">Quantity</th><th style="width:130px">Cost each (₦)</th><th style="width:130px">Batch no.</th><th style="width:150px">Expiry</th></tr></thead>
                <tbody>
                    @for ($i = 0; $i < 5; $i++)
                        <tr><td><select name="lines[{{ $i }}][store_item_id]" class="form-select form-select-sm"><option value="">{{ $i ? '(another item)' : 'Choose…' }}</option>@foreach ($items as $it)<option value="{{ $it->id }}" @selected(old("lines.$i.store_item_id") == $it->id)>{{ $it->name }} ({{ $it->unit }})</option>@endforeach</select></td>
                            <td><input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" class="form-control form-control-sm" value="{{ old("lines.$i.quantity") }}"></td>
                            <td><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_cost]" class="form-control form-control-sm" value="{{ old("lines.$i.unit_cost") }}"></td>
                            <td><input name="lines[{{ $i }}][batch_no]" class="form-control form-control-sm" value="{{ old("lines.$i.batch_no") }}"></td>
                            <td><input type="date" name="lines[{{ $i }}][expires_on]" class="form-control form-control-sm" value="{{ old("lines.$i.expires_on") }}"></td></tr>
                    @endfor
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex gap-2"><button class="btn btn-success">Receive into store</button><a href="{{ route('store.index') }}" class="fs-13 align-self-center">Item not listed? Add it in the store first.</a></div>
    </form>
@endsection
