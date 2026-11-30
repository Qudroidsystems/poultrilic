{{-- Land unit fields. $u = LandUnit|null, $parents = collection --}}
@php($u = $u ?? null)
<div class="row g-2">
    <div class="col-md-5"><label class="form-label">Name</label><input name="name" class="form-control" value="{{ old('name', $u?->name) }}" placeholder="Field A, Greenhouse 1, Layer house 2" required></div>
    <div class="col-md-3"><label class="form-label">Kind</label>
        <select name="kind" class="form-select">@foreach (\App\Models\LandUnit::KINDS as $k => $label)<option value="{{ $k }}" @selected(old('kind', $u?->kind ?? 'field') === $k)>{{ $label }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label">Inside (optional)</label>
        <select name="parent_id" class="form-select"><option value="">— top level —</option>
            @foreach ($parents as $p)<option value="{{ $p->id }}" @selected((int) old('parent_id', $u?->parent_id) === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
    <div class="col-6 col-md-3"><label class="form-label">Size</label><input type="number" step="any" min="0" name="area_value" class="form-control" value="{{ old('area_value', $u ? rtrim(rtrim(number_format($u->area_value, 4, '.', ''), '0'), '.') : '') }}" required></div>
    <div class="col-6 col-md-3"><label class="form-label">Unit</label>
        <select name="area_unit" class="form-select">@foreach (\App\Support\Area::UNITS as $k => $label)<option value="{{ $k }}" @selected(old('area_unit', $u?->area_unit ?? 'acre') === $k)>{{ $label }}</option>@endforeach</select></div>
    <div class="col-6 col-md-3"><label class="form-label">Owned or leased</label>
        <select name="tenure" class="form-select">@foreach (\App\Models\LandUnit::TENURES as $k => $label)<option value="{{ $k }}" @selected(old('tenure', $u?->tenure ?? 'owned') === $k)>{{ $label }}</option>@endforeach</select></div>
    <div class="col-6 col-md-3"><label class="form-label">Lease ends</label><input type="date" name="lease_ends" class="form-control" value="{{ old('lease_ends', $u?->lease_ends?->toDateString()) }}"></div>
    <div class="col-md-4"><label class="form-label">Code</label><input name="code" class="form-control" value="{{ old('code', $u?->code) }}"></div>
    <div class="col-md-8"><label class="form-label">Location / description</label><input name="location" class="form-control" value="{{ old('location', $u?->location) }}" placeholder="North side, behind the borehole"></div>
    <div class="col-6 col-md-3"><label class="form-label">Latitude</label><input type="number" step="any" name="latitude" class="form-control" value="{{ old('latitude', $u?->latitude) }}"></div>
    <div class="col-6 col-md-3"><label class="form-label">Longitude</label><input type="number" step="any" name="longitude" class="form-control" value="{{ old('longitude', $u?->longitude) }}"></div>
    @if ($u)
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="active">In use / available</option><option value="retired" @selected($u->status === 'retired')>Retired</option></select></div>
    @endif
    <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control">{{ old('notes', $u?->notes) }}</textarea></div>
</div>
<p class="text-muted fs-12 mt-2 mb-0">One plot = {{ number_format(\App\Support\FarmSettings::get('plot_size_m2'), 1) }} m². Change the plot size in Prices &amp; Costs.</p>
