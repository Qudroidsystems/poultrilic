<div class="col-md-2"><input type="number" min="0" name="age_days" class="form-control form-control-sm" value="{{ $it?->age_days }}" placeholder="Age (days)" required></div>
<div class="col-md-4"><input name="vaccine" class="form-control form-control-sm" value="{{ $it?->vaccine }}" placeholder="Vaccine" required></div>
<div class="col-md-2"><select name="route" class="form-select form-select-sm">@foreach (\App\Models\VaccinationProgrammeItem::ROUTES as $k => $l)<option value="{{ $k }}" @selected(($it?->route ?? 'water') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-md-2"><input type="number" min="7" name="repeat_every_days" class="form-control form-control-sm" value="{{ $it?->repeat_every_days }}" placeholder="Repeat (days)"></div>
<div class="col-md-2"><select name="store_item_id" class="form-select form-select-sm"><option value="">Store item…</option>@foreach ($items as $si)<option value="{{ $si->id }}" @selected($it?->store_item_id === $si->id)>{{ $si->name }}</option>@endforeach</select></div>
<div class="col-12"><input name="notes" class="form-control form-control-sm" value="{{ $it?->notes }}" placeholder="Notes"></div>
