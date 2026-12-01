<div class="col-md-6"><input name="name" value="{{ $w?->name }}" class="form-control form-control-sm" placeholder="Full name (as written on records)" required></div>
<div class="col-md-6"><input name="job_title" value="{{ $w?->job_title }}" class="form-control form-control-sm" placeholder="Job, e.g. Pen attendant"></div>
<div class="col-md-6"><select name="kind" class="form-select form-select-sm">@foreach (\App\Models\Worker::KINDS as $k => $l)<option value="{{ $k }}" @selected(($w?->kind ?? 'permanent') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-md-6"><input name="phone" value="{{ $w?->phone }}" class="form-control form-control-sm" placeholder="Phone"></div>
<div class="col-md-6"><select name="user_id" class="form-select form-select-sm"><option value="">No login</option>@foreach ($users as $us)<option value="{{ $us->id }}" @selected($w?->user_id === $us->id)>{{ $us->name }}</option>@endforeach</select></div>
<div class="col-md-3"><input type="date" name="started_on" value="{{ $w?->started_on?->toDateString() }}" class="form-control form-control-sm" title="Started"></div>
<div class="col-md-3"><input type="date" name="left_on" value="{{ $w?->left_on?->toDateString() }}" class="form-control form-control-sm" title="Left"></div>
@can('Run payroll')
<div class="col-12 fs-12 fw-semibold mt-2">Pay</div>
<div class="col-md-4"><select name="pay_type" class="form-select form-select-sm">@foreach (\App\Models\Worker::PAY_TYPES as $k => $l)<option value="{{ $k }}" @selected(($w?->pay_type ?? 'monthly') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-md-4"><input type="number" step="any" min="0" name="monthly_salary" value="{{ $w?->monthly_salary }}" class="form-control form-control-sm" placeholder="Monthly salary ₦"></div>
<div class="col-md-4"><input type="number" step="any" min="0" name="daily_rate" value="{{ $w?->daily_rate }}" class="form-control form-control-sm" placeholder="Daily rate ₦"></div>
<div class="col-md-4"><select name="enterprise" class="form-select form-select-sm">@foreach (\App\Models\Expense::ENTERPRISES as $k => $l)<option value="{{ $k }}" @selected(($w?->enterprise ?? 'general') === $k)>Works in: {{ $l }}</option>@endforeach</select></div>
<div class="col-md-4"><select name="pay_method" class="form-select form-select-sm">@foreach (\App\Models\Worker::PAY_METHODS as $k => $l)<option value="{{ $k }}" @selected(($w?->pay_method ?? 'cash') === $k)>Paid by {{ strtolower($l) }}</option>@endforeach</select></div>
<div class="col-md-4"><input name="bank_name" value="{{ $w?->bank_name }}" class="form-control form-control-sm" placeholder="Bank / mobile-money provider"></div>
<div class="col-md-6"><input name="account_name" value="{{ $w?->account_name }}" class="form-control form-control-sm" placeholder="Account name"></div>
<div class="col-md-6"><input name="account_number" value="{{ $w?->account_number }}" class="form-control form-control-sm" placeholder="Account / wallet number"></div>
<div class="col-md-3"><input type="number" step="any" min="0" name="paye_monthly" value="{{ $w?->paye_monthly ?: '' }}" class="form-control form-control-sm" placeholder="PAYE ₦/month"></div>
<div class="col-md-3"><input type="number" step="any" min="0" max="100" name="pension_pct" value="{{ $w?->pension_pct ?: '' }}" class="form-control form-control-sm" placeholder="Pension %"></div>
<div class="col-md-3"><input type="number" step="any" min="0" name="other_deduction" value="{{ $w?->other_deduction ?: '' }}" class="form-control form-control-sm" placeholder="Other ₦/month"></div>
<div class="col-md-3"><input name="other_deduction_label" value="{{ $w?->other_deduction_label }}" class="form-control form-control-sm" placeholder="Other is for…"></div>
<div class="col-12 fs-11 text-muted">PAYE and pension amounts are set here, not calculated: confirm them with the accountant.</div>
@endcan
