<div class="col-md-4"><input name="task" value="{{ $sc?->task }}" class="form-control form-control-sm" placeholder="Task, e.g. Oil change" required></div>
<div class="col-md-2"><input type="number" min="1" name="every_days" value="{{ $sc?->every_days }}" class="form-control form-control-sm" placeholder="Every … days"></div>
<div class="col-md-2"><input type="number" step="any" min="1" name="every_meter" value="{{ $sc?->every_meter }}" class="form-control form-control-sm" placeholder="or … h / km"></div>
<div class="col-md-2"><input type="date" name="last_done_on" value="{{ $sc?->last_done_on?->toDateString() }}" class="form-control form-control-sm" title="Last done"></div>
<div class="col-md-2"><input type="number" step="any" min="0" name="last_done_meter" value="{{ $sc?->last_done_meter }}" class="form-control form-control-sm" placeholder="at meter"></div>
