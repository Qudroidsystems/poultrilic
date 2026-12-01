@extends('layouts.page')
@php use App\Models\Equipment as EQ; use App\Models\Expense; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-tools-line', 'title' => $eq->exists ? 'Edit ' . $eq->name : 'Add equipment',
        'crumbs' => ['Equipment' => route('equipment.index'), ($eq->exists ? $eq->name : 'Add') => null]])
    <form method="POST" action="{{ $eq->exists ? route('equipment.update', $eq) : route('equipment.store') }}" class="card">@csrf @if ($eq->exists) @method('PUT') @endif
        <div class="card-body row g-3">
            <div class="col-md-2"><label class="form-label">Code</label><input name="code" value="{{ old('code', $eq->code) }}" class="form-control" placeholder="GEN-01"></div>
            <div class="col-md-4"><label class="form-label">Name</label><input name="name" value="{{ old('name', $eq->name) }}" class="form-control" required placeholder="e.g. 20 kVA diesel generator"></div>
            <div class="col-md-3"><label class="form-label">Kind</label><select name="category" class="form-select">@foreach (EQ::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected(old('category', $eq->category) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Used for</label><select name="enterprise" class="form-select">@foreach (Expense::ENTERPRISES as $k => $l)<option value="{{ $k }}" @selected(old('enterprise', $eq->enterprise) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Make</label><input name="make" value="{{ old('make', $eq->make) }}" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Model</label><input name="model" value="{{ old('model', $eq->model) }}" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Serial no.</label><input name="serial_no" value="{{ old('serial_no', $eq->serial_no) }}" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Kept at</label><select name="land_unit_id" class="form-select"><option value="">—</option>@foreach ($lands as $l)<option value="{{ $l->id }}" @selected(old('land_unit_id', $eq->land_unit_id) == $l->id)>{{ $l->name }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Person responsible</label><input name="responsible" value="{{ old('responsible', $eq->responsible) }}" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select">@foreach (EQ::STATUSES as $k => $l)<option value="{{ $k }}" @selected(old('status', $eq->status) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Left the farm on</label><input type="date" name="disposed_on" value="{{ old('disposed_on', $eq->disposed_on?->toDateString()) }}" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Sold for (₦)</label><input type="number" step="any" min="0" name="disposal_value" value="{{ old('disposal_value', $eq->disposal_value) }}" class="form-control"></div>

            <div class="col-12"><h6 class="mb-0 mt-2">Cost and value</h6></div>
            <div class="col-md-3"><label class="form-label">Bought on</label><input type="date" name="bought_on" value="{{ old('bought_on', $eq->bought_on?->toDateString()) }}" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Cost (₦)</label><input type="number" step="any" min="0" name="cost" value="{{ old('cost', $eq->cost ?: '') }}" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Bought from</label><select name="supplier_id" class="form-select"><option value="">—</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id', $eq->supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Warranty until</label><input type="date" name="warranty_until" value="{{ old('warranty_until', $eq->warranty_until?->toDateString()) }}" class="form-control"></div>
            <div class="col-md-4"><input type="hidden" name="capitalised" value="0"><label class="form-check mt-2"><input type="checkbox" name="capitalised" value="1" class="form-check-input" @checked(old('capitalised', $eq->capitalised))> Keep as an asset and depreciate it</label>
                <div class="fs-11 text-muted">Untick for small tools charged as an expense when bought.</div></div>
            <div class="col-md-4"><label class="form-label">How it was paid for (accounts)</label><select name="funding" class="form-select">
                <option value="opening" @selected(old('funding', $eq->funding) === 'opening')>Owned before the books started</option>
                <option value="paid" @selected(old('funding', $eq->funding) === 'paid')>Paid now from…</option>
                <option value="payable" @selected(old('funding', $eq->funding) === 'payable')>Owed to the supplier</option></select>
                <div class="fs-11 text-muted">Don't also enter it as an expense or supplier bill.</div></div>
            <div class="col-md-4"><label class="form-label">Paid from</label><select name="paid_from_account_id" class="form-select"><option value="">Cash on hand</option>@foreach ($moneyAccounts as $a)<option value="{{ $a->id }}" @selected(old('paid_from_account_id', $eq->paid_from_account_id) == $a->id)>{{ $a->code }} {{ $a->name }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Useful life (years)</label><input type="number" step="any" min="0.5" name="useful_life_years" value="{{ old('useful_life_years', $eq->useful_life_years) }}" class="form-control" placeholder="e.g. 5"></div>
            <div class="col-md-3"><label class="form-label">Worth at end of life (₦)</label><input type="number" step="any" min="0" name="salvage_value" value="{{ old('salvage_value', $eq->salvage_value ?: '') }}" class="form-control" placeholder="0"></div>
            <div class="col-md-3"><label class="form-label">Depreciate from</label><input type="date" name="depreciate_from" value="{{ old('depreciate_from', $eq->depreciate_from?->toDateString()) }}" class="form-control"><div class="fs-11 text-muted">Blank = month bought</div></div>

            <div class="col-12"><h6 class="mb-0 mt-2">Running</h6></div>
            <div class="col-md-3"><label class="form-label">Meter</label><select name="meter" class="form-select"><option value="none" @selected(old('meter', $eq->meter) === 'none')>No meter</option><option value="hours" @selected(old('meter', $eq->meter) === 'hours')>Running hours</option><option value="km" @selected(old('meter', $eq->meter) === 'km')>Kilometres</option></select></div>
            <div class="col-md-3"><label class="form-label">Meter now</label><input type="number" step="any" min="0" name="meter_reading" value="{{ old('meter_reading', $eq->meter_reading) }}" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">Fuel</label><select name="fuel_type" class="form-select"><option value="">—</option>@foreach (['petrol' => 'Petrol', 'diesel' => 'Diesel', 'gas' => 'Gas', 'none' => 'None / electric'] as $k => $l)<option value="{{ $k }}" @selected(old('fuel_type', $eq->fuel_type) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Tank (litres)</label><input type="number" step="any" min="0" name="fuel_capacity_l" value="{{ old('fuel_capacity_l', $eq->fuel_capacity_l) }}" class="form-control"></div>
            <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control">{{ old('notes', $eq->notes) }}</textarea></div>
            @unless ($eq->exists)<div class="col-12"><label class="form-check"><input type="checkbox" name="add_starter_schedules" value="1" class="form-check-input" checked> Add the usual service plan for this kind of equipment (you can change it)</label></div>@endunless
        </div>
        <div class="card-footer"><button class="btn btn-primary">Save</button></div>
    </form>
@endsection
