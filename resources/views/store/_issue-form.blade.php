@php $fixed = $fixed ?? null; @endphp
<form method="POST" action="{{ route('store.issue') }}" class="card-body row g-2" id="issueForm">@csrf
    @if ($fixed)
        <input type="hidden" name="store_item_id" value="{{ $fixed->id }}">
    @else
        <div class="col-12"><label class="form-label">Item</label><select name="store_item_id" class="form-select form-select-sm" required><option value="">Choose…</option>
            @foreach ($items->where('active', true)->where('is_feed', false) as $it)<option value="{{ $it->id }}" data-ent="{{ $it->enterprise }}" @selected(old('store_item_id') == $it->id)>{{ $it->name }} · {{ rtrim(rtrim(number_format($it->onHand(), 3), '0'), '.') }} {{ $it->unit }}</option>@endforeach</select></div>
    @endif
    <div class="col-6"><label class="form-label">Date</label><input type="date" name="moved_on" value="{{ old('moved_on', $today) }}" max="{{ $today }}" class="form-control form-control-sm" required></div>
    <div class="col-6"><label class="form-label">Quantity{{ $fixed ? ' (' . $fixed->unit . ')' : '' }}</label><input type="number" step="any" min="0" name="quantity" value="{{ old('quantity') }}" class="form-control form-control-sm" required></div>
    <div class="col-12"><label class="form-label">Used for</label><select name="enterprise" class="form-select form-select-sm" id="issueEnt">@foreach ($enterprises as $k => $e)<option value="{{ $k }}" @selected(old('enterprise', $fixed?->enterprise ?? 'general') === $k)>{{ $e }}</option>@endforeach</select></div>
    <div class="col-6 ent-poultry"><select name="flock_id" class="form-select form-select-sm"><option value="">Flock (optional)</option>@foreach ($flocks as $f)<option value="{{ $f->id }}" @selected(old('flock_id') == $f->id)>{{ $f->name }}</option>@endforeach</select></div>
    <div class="col-6 ent-crops"><select name="crop_season_id" class="form-select form-select-sm"><option value="">Crop season</option>@foreach ($seasons as $s)<option value="{{ $s->id }}" @selected(old('crop_season_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="col-12"><select name="land_unit_id" class="form-select form-select-sm"><option value="">Land / house / pond (optional)</option>@foreach ($lands as $l)<option value="{{ $l->id }}" @selected(old('land_unit_id') == $l->id)>{{ $l->name }}{{ $l->area_m2 ? ' · ' . \App\Support\Area::summary($l->area_m2) : '' }}</option>@endforeach</select></div>
    <div class="col-7"><input type="number" step="any" min="0" name="area" value="{{ old('area') }}" class="form-control form-control-sm" placeholder="Area treated"></div>
    <div class="col-5"><select name="area_unit" class="form-select form-select-sm">@foreach ($areaUnits as $k => $l)<option value="{{ $k }}" @selected(old('area_unit', 'acre') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-12 fs-11 text-muted">If no area is entered, the size of the land chosen is used.</div>
    <div class="col-6"><input name="issued_to" value="{{ old('issued_to') }}" class="form-control form-control-sm" placeholder="Collected by"></div>
    <div class="col-6"><input name="reason" value="{{ old('reason') }}" class="form-control form-control-sm" placeholder="What for, e.g. week 6 spray"></div>
    <div class="col-12"><button class="btn btn-primary btn-sm"><i class="ri-logout-box-r-line"></i> Issue</button></div>
</form>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const f = document.getElementById('issueForm'); if (!f) return;
    const ent = document.getElementById('issueEnt');
    const sync = () => { f.querySelector('.ent-poultry').style.display = ent.value === 'poultry' ? '' : 'none'; f.querySelector('.ent-crops').style.display = ent.value === 'crops' ? '' : 'none'; };
    const item = f.querySelector('select[name=store_item_id]');
    if (item) item.addEventListener('change', () => { const o = item.selectedOptions[0]; if (o && o.dataset.ent) { ent.value = o.dataset.ent; sync(); } });
    ent.addEventListener('change', sync); sync();
});
</script>
@endpush
