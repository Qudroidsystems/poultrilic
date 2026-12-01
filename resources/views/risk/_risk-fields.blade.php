@php use App\Models\Risk; @endphp
<div class="col-md-6"><input name="title" value="{{ $r?->title }}" class="form-control form-control-sm" placeholder="What could go wrong" required></div>
<div class="col-md-3"><select name="category" class="form-select form-select-sm">@foreach (Risk::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected($r?->category === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-md-3"><input name="owner" value="{{ $r?->owner }}" class="form-control form-control-sm" placeholder="Who watches it"></div>
<div class="col-md-3"><label class="form-label fs-12">How likely (1–5)</label><input type="number" min="1" max="5" name="likelihood" value="{{ $r?->likelihood ?? 3 }}" class="form-control form-control-sm"></div>
<div class="col-md-3"><label class="form-label fs-12">How bad (1–5)</label><input type="number" min="1" max="5" name="impact" value="{{ $r?->impact ?? 3 }}" class="form-control form-control-sm"></div>
<div class="col-md-3"><label class="form-label fs-12">Review on</label><input type="date" name="review_on" value="{{ $r?->review_on?->toDateString() }}" class="form-control form-control-sm"></div>
<div class="col-md-3"><label class="form-label fs-12">Status</label><select name="status" class="form-select form-select-sm">@foreach (['open' => 'Open', 'managed' => 'Managed', 'closed' => 'Closed'] as $k => $l)<option value="{{ $k }}" @selected(($r?->status ?? 'open') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-md-6"><textarea name="controls" rows="2" class="form-control form-control-sm" placeholder="What already protects us">{{ $r?->controls }}</textarea></div>
<div class="col-md-6"><textarea name="actions" rows="2" class="form-control form-control-sm" placeholder="What we will do">{{ $r?->actions }}</textarea></div>
