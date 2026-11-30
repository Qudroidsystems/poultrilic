@php $c = $c ?? null; @endphp
<div class="col-12"><label class="form-label">Name</label><input name="name" class="form-control form-control-sm" value="{{ old('name', $c?->name) }}" maxlength="255" required></div>
<div class="col-6"><label class="form-label">Type</label><select name="kind" class="form-select form-select-sm">@foreach (\App\Models\Customer::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind', $c?->kind ?? 'retailer') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-6"><label class="form-label">Contact person</label><input name="contact_person" class="form-control form-control-sm" value="{{ old('contact_person', $c?->contact_person) }}"></div>
<div class="col-6"><label class="form-label">Phone</label><input name="phone" class="form-control form-control-sm" value="{{ old('phone', $c?->phone) }}" maxlength="40"></div>
<div class="col-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control form-control-sm" value="{{ old('email', $c?->email) }}"></div>
<div class="col-12"><label class="form-label">Address</label><input name="address" class="form-control form-control-sm" value="{{ old('address', $c?->address) }}"></div>
<div class="col-6"><label class="form-label">Credit limit (₦)</label><input type="number" step="any" min="0" name="credit_limit" class="form-control form-control-sm" value="{{ old('credit_limit', $c?->credit_limit) }}" placeholder="Blank = no limit"></div>
<div class="col-6"><label class="form-label">Days to pay</label><input type="number" min="0" max="365" name="payment_terms_days" class="form-control form-control-sm" value="{{ old('payment_terms_days', $c?->payment_terms_days ?? 0) }}"></div>
<div class="col-12 fs-11 text-muted">A limit of 0 means cash only. Days to pay 0 means pay on delivery.</div>
<div class="col-12"><label class="form-label">Notes</label><input name="notes" class="form-control form-control-sm" value="{{ old('notes', $c?->notes) }}" maxlength="255"></div>
<div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check"><input type="checkbox" name="active" value="1" class="form-check-input" @checked(old('active', $c?->active ?? true))> Active</label></div>
