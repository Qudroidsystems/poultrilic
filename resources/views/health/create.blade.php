@extends('layouts.page')
@php use App\Models\HealthEvent; use App\Models\VaccinationProgrammeItem; $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-heart-pulse-line', 'title' => 'Record health work',
        'subtitle' => 'The product is taken from the store and charged to the flock, the work goes into the diary, and a drug with a withdrawal period stops the flock\'s eggs being sold until it ends.',
        'crumbs' => ['Poultry health' => route('health.index'), 'Record' => null]])
    <form method="POST" action="{{ route('health.store') }}" id="hForm" autocomplete="off">@csrf
        <input type="hidden" name="vaccination_programme_item_id" value="{{ old('vaccination_programme_item_id', $pItem?->id) }}">
        <input type="hidden" name="due_date" value="{{ old('due_date', $due) }}">
        <div class="row g-3">
            <div class="col-xl-8">
                <div class="card"><div class="card-body row g-2">
                    @if ($pItem)<div class="col-12"><div class="alert alert-info py-2 mb-1 fs-13">Programme vaccination: <strong>{{ $pItem->vaccine }}</strong> ({{ $pItem->ageLabel() }}, due {{ \Carbon\Carbon::parse($due)->format('D j M') }})</div></div>@endif
                    <div class="col-md-4"><label class="form-label">Flock</label><select name="flock_id" class="form-select" required><option value="">Choose…</option>@foreach ($flocks as $f)<option value="{{ $f->id }}" @selected(old('flock_id', $flock?->id) == $f->id)>{{ $f->display_name }} · {{ number_format($f->current_bird_count) }} birds</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">What</label><select name="kind" id="kind" class="form-select">@foreach (HealthEvent::KINDS as $k => [$l])<option value="{{ $k }}" @selected(old('kind', $kind) === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Date</label><input type="date" name="event_date" id="date" class="form-control" value="{{ old('event_date', $today) }}" max="{{ $today }}" required></div>
                    <div class="col-12 prod"><label class="form-label">Product from the store</label>
                        <select name="store_item_id" id="item" class="form-select"><option value="">— not from the store / type it below —</option>
                            @foreach ($items as $it)<option value="{{ $it->id }}" data-unit="{{ $it->unit }}" data-egg="{{ (int) $it->withdrawal_days }}" data-meat="{{ (int) $it->meat_withdrawal_days }}" data-stock="{{ $q($it->batches_sum_remaining) }}" @selected(old('store_item_id', $pItem?->store_item_id) == $it->id)>{{ $it->name }}{{ $it->active_ingredient ? ' (' . $it->active_ingredient . ')' : '' }}</option>@endforeach</select>
                        <div class="form-text" id="itemInfo"></div></div>
                    <div class="col-md-6 prod"><label class="form-label">or product name</label><input name="product_name" class="form-control" value="{{ old('product_name', $pItem && ! $pItem->store_item_id ? $pItem->vaccine : '') }}" placeholder="if not in the store"></div>
                    <div class="col-md-3 prod"><label class="form-label">Quantity used</label><div class="input-group"><input type="number" step="any" min="0" name="quantity" class="form-control" value="{{ old('quantity') }}"><span class="input-group-text" id="unit">—</span></div></div>
                    <div class="col-md-3 prod"><label class="form-label">Route</label><select name="route" class="form-select"><option value="">—</option>@foreach (VaccinationProgrammeItem::ROUTES as $k => $l)<option value="{{ $k }}" @selected(old('route', $pItem?->route) === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">Birds</label><input type="number" min="0" name="birds" class="form-control" value="{{ old('birds', $flock?->current_bird_count) }}"></div>
                    <div class="col-md-3 course"><label class="form-label">Course (days)</label><input type="number" min="1" max="60" name="course_days" id="course" class="form-control" value="{{ old('course_days', 1) }}"></div>
                    <div class="col-md-6"><label class="form-label" id="reasonLabel">Reason / disease</label><input name="reason" class="form-control" value="{{ old('reason') }}" placeholder="e.g. coccidiosis, CRD, routine"></div>
                    <div class="col-12 signs"><label class="form-label">Signs seen</label><textarea name="signs" rows="2" class="form-control" placeholder="e.g. bloody droppings, drop in feed and water, egg drop, gasping, swollen faces">{{ old('signs') }}</textarea></div>
                    <div class="col-md-4 disease"><label class="form-label">Deaths from it</label><input type="number" min="0" name="deaths" class="form-control" value="{{ old('deaths') }}"></div>
                    <div class="col-md-4"><label class="form-label">Vet</label><input name="vet_name" class="form-control" value="{{ old('vet_name') }}"></div>
                    <div class="col-md-4"><label class="form-label">Batch no.</label><input name="batch_no" class="form-control" value="{{ old('batch_no') }}" placeholder="filled from the store if blank"></div>
                    <div class="col-md-4 wd"><label class="form-label">Egg withdrawal (days)</label><input type="number" min="0" max="120" name="egg_withdrawal_days" id="eggWd" class="form-control" value="{{ old('egg_withdrawal_days') }}"></div>
                    <div class="col-md-4 wd"><label class="form-label">Meat withdrawal (days)</label><input type="number" min="0" max="365" name="meat_withdrawal_days" id="meatWd" class="form-control" value="{{ old('meat_withdrawal_days') }}"></div>
                    <div class="col-md-4"><label class="form-label">Done by</label><input name="operator_name" list="staffList" class="form-control" value="{{ old('operator_name') }}"><datalist id="staffList">@foreach ($staff as $s)<option value="{{ $s->name }}">@endforeach</datalist></div>
                    <div class="col-12"><div class="alert py-2 mb-0 fs-13" id="wdBox" style="display:none"></div></div>
                    <div class="col-md-6" id="lateBox" style="display:none"><label class="form-label text-warning">Why is this recorded after the day?</label><input name="late_reason" class="form-control" value="{{ old('late_reason') }}"></div>
                    <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control">{{ old('notes') }}</textarea></div>
                </div>
                <div class="card-footer"><button class="btn btn-success">Save</button> <a href="{{ $flock ? route('health.flock', $flock) : route('health.index') }}" class="btn btn-light">Cancel</a></div></div>
            </div>
            <div class="col-xl-4"><div class="card"><div class="card-body fs-13 text-muted">
                <h6 class="text-body">Withdrawal periods</h6>
                <p class="mb-2">The withdrawal days on the drug's label (entered on the store item) are used automatically; enter more if the vet says so, never fewer. Days are counted from the last dose.</p>
                <p class="mb-0">During the withdrawal period the daily record will not accept eggs sold from the flock, egg batches are held in the produce register, and egg invoices ask for confirmation that none of the flock's eggs are included.</p>
            </div></div></div>
        </div>
    </form>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const f = document.getElementById('hForm'), kind = document.getElementById('kind'), item = document.getElementById('item');
    const today = @json($today);
    function show(sel, on) { f.querySelectorAll(sel).forEach(el => el.style.display = on ? '' : 'none'); }
    function update() {
        const k = kind.value, o = item.selectedOptions[0], d = o && o.value ? o.dataset : null;
        show('.prod', ['vaccination', 'treatment', 'deworming', 'supplement'].includes(k));
        show('.course', ['treatment', 'deworming', 'supplement'].includes(k));
        show('.wd', ['treatment', 'deworming', 'supplement', 'vaccination'].includes(k));
        show('.signs', ['disease', 'treatment', 'vet_visit'].includes(k));
        show('.disease', k === 'disease');
        document.getElementById('reasonLabel').textContent = k === 'disease' ? 'Suspected disease' : (k === 'vet_visit' ? 'Purpose of visit' : 'Reason / disease');
        document.getElementById('unit').textContent = d ? d.unit : '—';
        document.getElementById('itemInfo').textContent = d ? 'in store ' + d.stock + ' ' + d.unit + ' · label withdrawal: eggs ' + d.egg + ' days, meat ' + d.meat + ' days' : '';
        const egg = Math.max(parseInt(document.getElementById('eggWd').value) || 0, d ? parseInt(d.egg) || 0 : 0);
        const course = parseInt(document.getElementById('course').value) || 1;
        const box = document.getElementById('wdBox');
        if (egg > 0) {
            const dt = new Date(f.elements['event_date'].value); dt.setDate(dt.getDate() + course - 1 + egg + 1);
            box.className = 'alert alert-danger py-2 mb-0 fs-13';
            box.textContent = 'Eggs from this flock cannot be sold until ' + dt.toLocaleDateString('en-GB', {weekday: 'long', day: 'numeric', month: 'short'}) + ' (' + course + ' day course + ' + egg + ' days withdrawal).';
            box.style.display = '';
        } else { box.style.display = 'none'; }
        document.getElementById('lateBox').style.display = f.elements['event_date'].value < today ? '' : 'none';
    }
    f.addEventListener('change', update); f.addEventListener('input', update); update();
});
</script>
@endpush
