<div class="col-md-5"><input name="name" class="form-control form-control-sm" value="{{ $i?->name }}" placeholder="Name" required></div>
<div class="col-md-4"><select name="store_item_id" class="form-select form-select-sm"><option value="">Store item… (optional)</option>@foreach ($ingredientItems as $si)<option value="{{ $si->id }}" @selected($i?->store_item_id === $si->id)>{{ $si->name }} ({{ $si->unit }})</option>@endforeach</select></div>
<div class="col-md-3"><input type="number" step="any" min="0" name="price_per_kg" class="form-control form-control-sm" value="{{ $i?->price_per_kg }}" placeholder="₦/kg if not in store"></div>
<div class="col-4 col-md-2"><input type="number" step="any" min="0" name="cp_pct" class="form-control form-control-sm" value="{{ $i?->cp_pct ?? 0 }}" title="Crude protein %" required></div>
<div class="col-4 col-md-2"><input type="number" min="0" name="me_kcal" class="form-control form-control-sm" value="{{ $i?->me_kcal ?? 0 }}" title="Energy kcal/kg" required></div>
<div class="col-4 col-md-2"><input type="number" step="any" min="0" name="ca_pct" class="form-control form-control-sm" value="{{ $i?->ca_pct ?? 0 }}" title="Calcium %" required></div>
<div class="col-4 col-md-2"><input type="number" step="any" min="0" name="avp_pct" class="form-control form-control-sm" value="{{ $i?->avp_pct ?? 0 }}" title="Available phosphorus %" required></div>
<div class="col-4 col-md-2"><input type="number" step="any" min="0" name="lys_pct" class="form-control form-control-sm" value="{{ $i?->lys_pct ?? 0 }}" title="Lysine %"></div>
<div class="col-4 col-md-2"><input type="number" step="any" min="0" name="met_pct" class="form-control form-control-sm" value="{{ $i?->met_pct ?? 0 }}" title="Methionine %"></div>
<div class="col-4 col-md-2"><input type="number" step="any" min="0" max="100" name="max_pct" class="form-control form-control-sm" value="{{ $i?->max_pct }}" placeholder="max %" title="Usual maximum % of the feed"></div>
<div class="col-12 fs-11 text-muted">Boxes: protein %, energy kcal/kg, calcium %, available phosphorus %, lysine %, methionine %, usual maximum % of a feed.</div>
