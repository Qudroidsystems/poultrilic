@php use App\Models\BiosecurityRecord as BR; use App\Support\Area; @endphp
<form method="POST" action="{{ route('biosecurity.store') }}" class="card-body row g-2" id="bioForm">@csrf
    <div class="col-7"><label class="form-label">What was done</label><select name="kind" class="form-select form-select-sm" id="bioKind">@foreach (BR::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind', request('kind')) === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-5"><label class="form-label">Date</label><input type="date" name="done_on" value="{{ old('done_on', $today) }}" max="{{ $today }}" class="form-control form-control-sm" id="bioDate"></div>
    <div class="col-12 k-station_change"><select name="biosecurity_station_id" class="form-select form-select-sm"><option value="">Footbath / station…</option>@foreach ($allStations as $s)<option value="{{ $s->id }}" @selected(old('biosecurity_station_id') == $s->id)>{{ $s->name }}{{ $s->product ? ' · ' . $s->product : '' }}</option>@endforeach</select></div>
    <div class="col-12 k-cleaning k-pest_control k-perimeter k-incident k-disposal"><select name="land_unit_id" class="form-select form-select-sm"><option value="">House / store / area…</option>@foreach ($lands as $l)<option value="{{ $l->id }}" @selected(old('land_unit_id') == $l->id)>{{ $l->name }}{{ $l->area_m2 ? ' · ' . Area::summary($l->area_m2) : ' · no size' }}</option>@endforeach</select></div>
    <div class="col-6 k-cleaning k-pest_control"><input type="number" step="any" min="0" name="area_value" value="{{ old('area_value') }}" class="form-control form-control-sm" placeholder="Area (if not the whole unit)"></div>
    <div class="col-6 k-cleaning k-pest_control"><select name="area_unit" class="form-select form-select-sm">@foreach (Area::UNITS as $k => $l)<option value="{{ $k }}" @selected(old('area_unit', 'm2') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-12 k-cleaning"><select name="cleaning_type" class="form-select form-select-sm">@foreach (BR::CLEANING_TYPES as $k => $l)<option value="{{ $k }}" @selected(old('cleaning_type') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-12 k-disposal k-cleaning"><select name="flock_id" class="form-select form-select-sm"><option value="">Flock…</option>@foreach ($flocks as $f)<option value="{{ $f->id }}" @selected(old('flock_id') == $f->id)>{{ $f->display_name }}</option>@endforeach</select></div>
    @foreach (BR::METHODS as $kind => $methods)
        <div class="col-7 k-{{ $kind }}"><select name="method" class="form-select form-select-sm" disabled>@foreach ($methods as $k => $l)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $l }}</option>@endforeach</select></div>
    @endforeach
    <div class="col-5 k-disposal k-pest_control"><input type="number" min="0" name="count" value="{{ old('count') }}" class="form-control form-control-sm" placeholder="How many (birds / catches)"></div>
    <div class="col-12 k-station_change k-cleaning k-pest_control"><select name="store_item_id" class="form-select form-select-sm"><option value="">Product from the store… (optional)</option>@foreach ($items as $i)<option value="{{ $i->id }}" @selected(old('store_item_id') == $i->id)>{{ $i->name }} ({{ $i->unit }})</option>@endforeach</select></div>
    <div class="col-7 k-station_change k-cleaning k-pest_control"><input name="product" value="{{ old('product') }}" class="form-control form-control-sm" placeholder="…or product name"></div>
    <div class="col-5 k-station_change k-cleaning k-pest_control"><input type="number" step="any" min="0" name="quantity" value="{{ old('quantity') }}" class="form-control form-control-sm" placeholder="Quantity"></div>
    <div class="col-12 k-pest_control k-perimeter k-cleaning"><select name="outcome" class="form-select form-select-sm" id="bioOutcome"><option value="ok">All in order</option><option value="problem" @selected(old('outcome') === 'problem')>Problem found (sightings, damage, holes…)</option></select></div>
    <div class="col-12 k-incident k-problem"><textarea name="details" rows="2" class="form-control form-control-sm" placeholder="What happened / what was found">{{ old('details') }}</textarea></div>
    <div class="col-12 k-incident k-problem"><textarea name="action_taken" rows="2" class="form-control form-control-sm" placeholder="Action taken">{{ old('action_taken') }}</textarea></div>
    <div class="col-12"><input name="operator_name" value="{{ old('operator_name') }}" class="form-control form-control-sm" placeholder="Done by"></div>
    <div class="col-12 late d-none"><input name="late_reason" value="{{ old('late_reason') }}" class="form-control form-control-sm" placeholder="Why is this recorded after the day?"></div>
    <div class="col-12"><button class="btn btn-sm btn-success">Save</button></div>
</form>
@push('scripts')
<script>
(function () {
    const kind = document.getElementById('bioKind'), outcome = document.getElementById('bioOutcome'), date = document.getElementById('bioDate');
    const kinds = @json(array_keys(BR::KINDS));
    function sync() {
        const k = kind.value;
        document.querySelectorAll('#bioForm [class*="k-"]').forEach(el => {
            let on = el.classList.contains('k-' + k);
            if (el.classList.contains('k-problem') && !on) on = outcome.value === 'problem' && ['pest_control', 'perimeter', 'cleaning'].includes(k);
            el.classList.toggle('d-none', !on);
            el.querySelectorAll('select[name="method"]').forEach(s => s.disabled = !on);
        });
        document.querySelector('#bioForm .late').classList.toggle('d-none', !(date.value < @json($today)) || k === 'incident');
    }
    kind.addEventListener('change', sync); outcome.addEventListener('change', sync); date.addEventListener('change', sync); sync();
})();
</script>
@endpush
