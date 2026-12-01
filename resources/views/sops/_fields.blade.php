@php use App\Models\Sop; use App\Models\DiaryEntry; @endphp
<div class="col-4"><input name="code" value="{{ $s?->code }}" class="form-control form-control-sm" placeholder="SOP-007" required></div>
<div class="col-8"><input name="title" value="{{ $s?->title }}" class="form-control form-control-sm" placeholder="Title" required></div>
<div class="col-6"><select name="category" class="form-select form-select-sm">@foreach (Sop::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected(($s?->category ?? 'poultry') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-6"><div class="input-group input-group-sm"><span class="input-group-text">Refresh every</span><input type="number" min="0" max="60" name="refresh_months" value="{{ $s?->refresh_months ?? 12 }}" class="form-control"><span class="input-group-text">months</span></div></div>
<div class="col-12"><label class="form-label fs-12">Diary work it covers</label><select name="activity_types[]" multiple size="4" class="form-select form-select-sm">@foreach (DiaryEntry::TYPES as $k => $l)<option value="{{ $k }}" @selected(in_array($k, $s?->activity_types ?? []))>{{ $l }}</option>@endforeach</select></div>
<div class="col-12"><label class="form-check fs-12"><input type="checkbox" name="high_risk" value="1" class="form-check-input" @checked($s?->high_risk)> High risk: only trained staff may do this work</label></div>
