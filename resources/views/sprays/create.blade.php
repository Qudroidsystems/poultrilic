@extends('layouts.page')
@php use App\Models\SprayApplication; $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-drop-line', 'title' => 'Record a spray', 'subtitle' => $season->name . ' · the product is taken out of the store and charged to the season, the work goes into the diary, and harvest from the sprayed plots is blocked until the waiting period on the label has passed.',
        'crumbs' => ['Crops' => route('crops.index'), $season->name => route('crops.seasons.show', $season), 'Spray' => null]])

    @if ($items->isEmpty())
        <div class="alert alert-warning">No crop-protection products in the store yet. Add them in the <a href="{{ route('store.index') }}">input store</a> (category Fungicide, Insecticide or Herbicide) with the label rate, PHI and re-entry time from the label.</div>
    @endif

    <form method="POST" action="{{ route('sprays.store', $season) }}" id="sprayForm" autocomplete="off">@csrf
        <div class="row g-3">
            <div class="col-xl-8">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">What and where</h5></div>
                    <div class="card-body row g-2">
                        <div class="col-md-6"><label class="form-label">Product</label>
                            <select name="store_item_id" id="item" class="form-select" required><option value="">Choose…</option>
                                @foreach ($items as $it)
                                    <option value="{{ $it->id }}" data-unit="{{ $it->unit }}" data-rate="{{ $it->label_rate_per_ha }}" data-phi="{{ (int) $it->withdrawal_days }}" data-rei="{{ $it->rei_hours }}"
                                        data-stock="{{ $q($it->batches_sum_remaining) }}" data-ai="{{ $it->active_ingredient }}" data-max="{{ $it->max_applications }}" data-used="{{ $it->used }}" @selected(old('store_item_id') == $it->id)>{{ $it->name }}</option>
                                @endforeach</select>
                            <div class="form-text" id="itemInfo"></div></div>
                        <div class="col-md-6"><label class="form-label">Against (pest, disease or weed)</label><input name="target" class="form-control" value="{{ old('target') }}" placeholder="e.g. early blight, whitefly, Tuta absoluta" required></div>
                        <div class="col-12"><label class="form-label">Plots sprayed</label>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-sm btn-light" id="allPlots">All plots</button>
                                @foreach ($season->plots as $p)
                                    <label class="border rounded px-2 py-1 fs-13 {{ isset($status[$p->id]) && $status[$p->id]['phi'] ? 'border-warning' : '' }}">
                                        <input type="checkbox" name="plot_ids[]" value="{{ $p->id }}" data-m2="{{ $p->area_m2 }}" class="form-check-input plot me-1" @checked(in_array($p->id, old('plot_ids', [])))>{{ $p->label }}
                                        <span class="text-muted fs-11">{{ $p->area_m2 ? number_format($p->area_m2) . ' m²' : 'no area' }}</span></label>
                                @endforeach
                            </div>
                            <div class="form-text" id="areaInfo"></div></div>
                        <div class="col-md-4"><label class="form-label">Product used</label><div class="input-group"><input type="number" step="any" min="0" name="product_quantity" id="qty" class="form-control" value="{{ old('product_quantity') }}" required><span class="input-group-text" id="unit">—</span></div></div>
                        <div class="col-md-4"><label class="form-label">Water (litres)</label><input type="number" step="any" min="0" name="water_litres" class="form-control" value="{{ old('water_litres') }}" placeholder="e.g. 4 knapsacks = 64"></div>
                        <div class="col-md-4"><label class="form-label">Method</label><select name="method" class="form-select">@foreach (SprayApplication::METHODS as $k => $l)<option value="{{ $k }}" @selected(old('method', 'knapsack') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-12"><div class="alert py-2 mb-0 fs-13" id="doseBox" style="display:none"></div></div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Who, when and conditions</h5></div>
                    <div class="card-body row g-2">
                        <div class="col-md-3"><label class="form-label">Date</label><input type="date" name="applied_on" id="date" class="form-control" value="{{ old('applied_on', $today) }}" max="{{ $today }}" required></div>
                        <div class="col-md-2"><label class="form-label">Start</label><input type="time" name="start_time" class="form-control" value="{{ old('start_time') }}"></div>
                        <div class="col-md-2"><label class="form-label">Finish</label><input type="time" name="end_time" class="form-control" value="{{ old('end_time') }}"></div>
                        <div class="col-md-5"><label class="form-label">Sprayed by</label><input name="operator_name" list="staffList" class="form-control" value="{{ old('operator_name') }}" required><datalist id="staffList">@foreach ($staff as $s)<option value="{{ $s->name }}">@endforeach</datalist></div>
                        <div class="col-12"><label class="form-label">Protective gear worn</label>
                            <div class="d-flex flex-wrap gap-3">@foreach (SprayApplication::PPE as $k => $l)<label class="form-check"><input type="checkbox" name="ppe[]" value="{{ $k }}" class="form-check-input" @checked(in_array($k, old('ppe', ['gloves', 'mask', 'boots', 'overall'])))> {{ $l }}</label>@endforeach</div></div>
                        <div class="col-md-4"><label class="form-label">Wind</label><select name="wind" class="form-select">@foreach (SprayApplication::WIND as $k => $l)<option value="{{ $k }}" @selected(old('wind', 'calm') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label">Temperature (°C)</label><input type="number" step="0.1" name="temperature_c" class="form-control" value="{{ old('temperature_c') }}"></div>
                        <div class="col-md-4 d-flex align-items-end"><label class="form-check mb-2"><input type="checkbox" name="rain_expected" value="1" class="form-check-input" @checked(old('rain_expected'))> Rain expected within 6 hours</label></div>
                        <div class="col-md-6" id="lateBox" style="display:none"><label class="form-label text-warning">Why is this recorded after the day?</label><input name="late_reason" class="form-control" value="{{ old('late_reason') }}"></div>
                        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control">{{ old('notes') }}</textarea></div>
                    </div>
                    <div class="card-footer"><button class="btn btn-success">Record spray</button> <a href="{{ route('crops.seasons.show', $season) }}" class="btn btn-light">Cancel</a></div>
                </div>
            </div>
            <div class="col-xl-4">
                <div class="card"><div class="card-body fs-13">
                    <h6>Rules the register applies</h6>
                    <ul class="ps-3 mb-0 text-muted">
                        <li>No more than the label rate per hectare (10% allowed for measuring). Above it the spray cannot be recorded; ask the agronomist.</li>
                        <li>No more applications per season than the label allows; change to a product with a different active ingredient.</li>
                        <li>No spraying in strong wind.</li>
                        <li>Harvest from the sprayed plots is blocked until the waiting period (PHI) ends. Anything picked earlier is held and cannot be sold.</li>
                        <li>Keep people out until the re-entry time.</li>
                    </ul>
                </div></div>
                @if ($status->isNotEmpty())
                    <div class="card"><div class="card-header"><h5 class="card-title mb-0">Plots waiting now</h5></div>
                        <ul class="list-group list-group-flush fs-13">@foreach ($status as $s)<li class="list-group-item">{{ $s['plot']->label }} · @if ($s['phi'])harvest from {{ $s['phi']->harvest_allowed_from->format('D j M') }}@endif @if ($s['rei']) · keep out until {{ $s['rei']->reentry_after->timezone(config('poultrilic.timezone'))->format('j M H:i') }}@endif</li>@endforeach</ul></div>
                @endif
            </div>
        </div>
    </form>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const f = document.getElementById('sprayForm'), item = document.getElementById('item'), qty = document.getElementById('qty');
    const today = @json($today);
    const fmt = (v, d = 2) => Number(v).toLocaleString('en-NG', {maximumFractionDigits: d});
    function update() {
        const o = item.selectedOptions[0], d = o && o.value ? o.dataset : null;
        document.getElementById('unit').textContent = d ? d.unit : '—';
        document.getElementById('itemInfo').textContent = d ? [d.ai ? 'Active ingredient: ' + d.ai : null, 'in store ' + d.stock + ' ' + d.unit, 'PHI ' + d.phi + ' days', d.rei ? 're-entry ' + d.rei + ' h' : null,
            d.max ? 'used ' + d.used + ' of ' + d.max + ' times this season' : null].filter(Boolean).join(' · ') : '';
        const m2 = [...f.querySelectorAll('.plot:checked')].reduce((t, c) => t + (parseFloat(c.dataset.m2) || 0), 0);
        document.getElementById('areaInfo').textContent = m2 ? fmt(m2, 0) + ' m² · ' + fmt(m2 / 10000, 3) + ' ha · ' + fmt(m2 / 4046.8564224, 3) + ' acres' : '';
        const box = document.getElementById('doseBox'), q = parseFloat(qty.value) || 0;
        if (d && m2 && q) {
            const rate = q / (m2 / 10000), label = parseFloat(d.rate);
            let cls = 'alert-info', msg = 'Rate: ' + fmt(rate, 3) + ' ' + d.unit + ' per hectare.';
            if (label) {
                const max = label * m2 / 10000;
                msg += ' Label: ' + fmt(label, 3) + ' per hectare, so at most ' + fmt(max, 3) + ' ' + d.unit + ' for this area.';
                if (rate > label * 1.1) { cls = 'alert-danger'; msg += ' Too much: this cannot be recorded.'; }
                else if (rate < label * 0.5) { cls = 'alert-warning'; msg += ' Less than half the label rate: it may not work and builds resistance.'; }
                else { cls = 'alert-success'; msg += ' Within the label.'; }
            } else { cls = 'alert-warning'; msg += ' The product has no label rate recorded; add it in the store so the dose can be checked.'; }
            const dt = new Date(f.elements['applied_on'].value); dt.setDate(dt.getDate() + parseInt(d.phi || 0));
            msg += ' Harvest allowed from ' + dt.toLocaleDateString('en-GB', {weekday: 'short', day: 'numeric', month: 'short'}) + '.';
            box.className = 'alert py-2 mb-0 fs-13 ' + cls; box.textContent = msg; box.style.display = '';
        } else { box.style.display = 'none'; }
        document.getElementById('lateBox').style.display = f.elements['applied_on'].value < today ? '' : 'none';
    }
    document.getElementById('allPlots').addEventListener('click', () => { f.querySelectorAll('.plot').forEach(c => c.checked = true); update(); });
    f.addEventListener('input', update); f.addEventListener('change', update); update();
});
</script>
@endpush
