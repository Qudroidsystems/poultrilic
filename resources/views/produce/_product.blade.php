@php use App\Models\ProduceProduct as PP; @endphp
<div class="col-8"><input name="name" class="form-control form-control-sm" value="{{ $p?->name }}" placeholder="Name" required></div>
<div class="col-4"><input name="code" class="form-control form-control-sm" value="{{ $p?->code }}" placeholder="Code (TOM)" required></div>
<div class="col-6"><select name="category" class="form-select form-select-sm">@foreach (PP::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected($p?->category === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-6"><select name="unit" class="form-select form-select-sm">@foreach (PP::UNITS as $k => $l)<option value="{{ $k }}" @selected($p?->unit === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-12"><input name="grades" class="form-control form-control-sm" value="{{ $p ? implode(', ', $p->gradeList()) : '' }}" placeholder="Grades, comma-separated"></div>
<div class="col-6"><input type="number" min="1" name="shelf_life_days" class="form-control form-control-sm" value="{{ $p?->shelf_life_days }}" placeholder="Keeps (days)"></div>
<div class="col-6"><input type="number" step="any" min="0" name="default_price" class="form-control form-control-sm" value="{{ $p?->default_price }}" placeholder="₦ per unit"></div>
<div class="col-12"><button class="btn btn-sm btn-success">Save</button></div>
