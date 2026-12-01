<div class="col-12"><input name="name" value="{{ $d?->name }}" class="form-control form-control-sm" placeholder="e.g. Ondo State poultry farm permit" required></div>
<div class="col-6"><select name="kind" class="form-select form-select-sm">@foreach (\App\Models\ComplianceDocument::KINDS as $k => $l)<option value="{{ $k }}" @selected($d?->kind === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-6"><input name="issuer" value="{{ $d?->issuer }}" class="form-control form-control-sm" placeholder="Issued by"></div>
<div class="col-6"><input name="number" value="{{ $d?->number }}" class="form-control form-control-sm" placeholder="Number"></div>
<div class="col-3"><input type="date" name="issued_on" value="{{ $d?->issued_on?->toDateString() }}" class="form-control form-control-sm" title="Issued"></div>
<div class="col-3"><input type="date" name="expires_on" value="{{ $d?->expires_on?->toDateString() }}" class="form-control form-control-sm" title="Expires"></div>
<div class="col-12"><input type="file" name="file" accept=".pdf,image/*" class="form-control form-control-sm"></div>
@can('View document vault')<div class="col-12"><label class="form-check fs-12"><input type="checkbox" name="restricted" value="1" class="form-check-input" @checked($d?->restricted)> Restricted (only people with access to the document vault)</label></div>@endcan
<div class="col-12"><input name="notes" value="{{ $d?->notes }}" class="form-control form-control-sm" placeholder="Notes"></div>
