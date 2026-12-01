<div class="col-md-4"><input name="insurer" value="{{ $p?->insurer }}" class="form-control form-control-sm" placeholder="Insurer" required></div>
<div class="col-md-4"><select name="cover" class="form-select form-select-sm">@foreach (\App\Models\InsurancePolicy::COVERS as $k => $l)<option value="{{ $k }}" @selected($p?->cover === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-md-4"><input name="policy_number" value="{{ $p?->policy_number }}" class="form-control form-control-sm" placeholder="Policy no."></div>
<div class="col-md-3"><input type="date" name="starts_on" value="{{ $p?->starts_on?->toDateString() }}" class="form-control form-control-sm" title="Starts" required></div>
<div class="col-md-3"><input type="date" name="ends_on" value="{{ $p?->ends_on?->toDateString() }}" class="form-control form-control-sm" title="Ends" required></div>
<div class="col-md-3"><input type="number" step="any" min="0" name="sum_insured" value="{{ $p?->sum_insured }}" class="form-control form-control-sm" placeholder="Sum insured ₦"></div>
<div class="col-md-3"><input type="number" step="any" min="0" name="premium" value="{{ $p?->premium }}" class="form-control form-control-sm" placeholder="Premium ₦"></div>
<div class="col-md-3"><input type="date" name="premium_paid_on" value="{{ $p?->premium_paid_on?->toDateString() }}" class="form-control form-control-sm" title="Premium paid on (adds it to Expenses)"></div>
<div class="col-md-3"><input name="broker" value="{{ $p?->broker }}" class="form-control form-control-sm" placeholder="Broker / agent"></div>
<div class="col-md-6"><input type="file" name="document" accept=".pdf,image/*" class="form-control form-control-sm"></div>
<div class="col-12"><textarea name="covers" rows="2" class="form-control form-control-sm" placeholder="What is covered and what is not (exclusions, excess)">{{ $p?->covers }}</textarea></div>
