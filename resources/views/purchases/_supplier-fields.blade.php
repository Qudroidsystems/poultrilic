@php $s = $s ?? null; @endphp
<div class="col-12"><label class="form-label">Name</label><input name="name" class="form-control form-control-sm" value="{{ old('name', $s?->name) }}" required></div>
<div class="col-6"><label class="form-label">Type</label><select name="kind" class="form-select form-select-sm">@foreach (\App\Models\Supplier::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind', $s?->kind ?? 'agro_dealer') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-6"><label class="form-label">Contact person</label><input name="contact_person" class="form-control form-control-sm" value="{{ old('contact_person', $s?->contact_person) }}"></div>
<div class="col-6"><label class="form-label">Phone</label><input name="phone" class="form-control form-control-sm" value="{{ old('phone', $s?->phone) }}"></div>
<div class="col-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control form-control-sm" value="{{ old('email', $s?->email) }}"></div>
<div class="col-12"><label class="form-label">Address</label><input name="address" class="form-control form-control-sm" value="{{ old('address', $s?->address) }}"></div>
<div class="col-4"><label class="form-label">Bank</label><input name="bank_name" class="form-control form-control-sm" value="{{ old('bank_name', $s?->bank_name) }}"></div>
<div class="col-4"><label class="form-label">Account name</label><input name="account_name" class="form-control form-control-sm" value="{{ old('account_name', $s?->account_name) }}"></div>
<div class="col-4"><label class="form-label">Account no.</label><input name="account_number" inputmode="numeric" class="form-control form-control-sm" value="{{ old('account_number', $s?->account_number) }}"></div>
<div class="col-6"><label class="form-label">Days to pay</label><input type="number" min="0" max="365" name="payment_terms_days" class="form-control form-control-sm" value="{{ old('payment_terms_days', $s?->payment_terms_days ?? 0) }}"></div>
<div class="col-6"><label class="form-label">Notes</label><input name="notes" class="form-control form-control-sm" value="{{ old('notes', $s?->notes) }}"></div>
@if ($s)<div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check"><input type="checkbox" name="active" value="1" class="form-check-input" @checked($s->active)> Active</label></div>@endif
