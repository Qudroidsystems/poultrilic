<div class="col-md-6"><input name="name" value="{{ $w?->name }}" class="form-control form-control-sm" placeholder="Full name (as written on records)" required></div>
<div class="col-md-6"><input name="job_title" value="{{ $w?->job_title }}" class="form-control form-control-sm" placeholder="Job, e.g. Pen attendant"></div>
<div class="col-md-6"><select name="kind" class="form-select form-select-sm">@foreach (\App\Models\Worker::KINDS as $k => $l)<option value="{{ $k }}" @selected(($w?->kind ?? 'permanent') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-md-6"><input name="phone" value="{{ $w?->phone }}" class="form-control form-control-sm" placeholder="Phone"></div>
<div class="col-md-6"><select name="user_id" class="form-select form-select-sm"><option value="">No login</option>@foreach ($users as $us)<option value="{{ $us->id }}" @selected($w?->user_id === $us->id)>{{ $us->name }}</option>@endforeach</select></div>
<div class="col-md-3"><input type="date" name="started_on" value="{{ $w?->started_on?->toDateString() }}" class="form-control form-control-sm" title="Started"></div>
<div class="col-md-3"><input type="date" name="left_on" value="{{ $w?->left_on?->toDateString() }}" class="form-control form-control-sm" title="Left"></div>
