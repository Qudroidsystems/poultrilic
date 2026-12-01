@php use App\Models\BiosecurityVisit as BV; @endphp
<form method="POST" action="{{ route('biosecurity.visits.store') }}" class="card-body row g-2" id="visitForm">@csrf
    <div class="col-5"><label class="form-label">Date</label><input type="date" name="visited_on" value="{{ old('visited_on', $today) }}" max="{{ $today }}" class="form-control form-control-sm"></div>
    <div class="col-4"><label class="form-label">Time in</label><input type="time" name="time_in" value="{{ old('time_in', now()->timezone(config('poultrilic.timezone'))->format('H:i')) }}" class="form-control form-control-sm"></div>
    <div class="col-3"><label class="form-label">Out</label><input type="time" name="time_out" value="{{ old('time_out') }}" class="form-control form-control-sm"></div>
    <div class="col-6"><input name="name" value="{{ old('name') }}" class="form-control form-control-sm" placeholder="Visitor's name" required></div>
    <div class="col-6"><input name="organisation" value="{{ old('organisation') }}" class="form-control form-control-sm" placeholder="Company / from"></div>
    <div class="col-6"><input name="phone" value="{{ old('phone') }}" class="form-control form-control-sm" placeholder="Phone"></div>
    <div class="col-6"><select name="purpose" class="form-select form-select-sm">@foreach (BV::PURPOSES as $k => $l)<option value="{{ $k }}" @selected(old('purpose') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-6"><input name="vehicle_reg" value="{{ old('vehicle_reg') }}" class="form-control form-control-sm" placeholder="Vehicle number (if driven in)"></div>
    <div class="col-6"><label class="form-check fs-12 mt-1"><input type="checkbox" name="vehicle_disinfected" value="1" class="form-check-input" @checked(old('vehicle_disinfected'))> wheels sprayed / dip</label></div>
    <div class="col-12 border-top pt-2"><label class="form-check"><input type="checkbox" name="other_poultry_contact" value="1" class="form-check-input" id="vContact" @checked(old('other_poultry_contact'))> Has touched other poultry recently (another farm, live-bird market, hatchery, own birds at home)</label></div>
    <div class="col-5 v-contact"><input type="date" name="last_contact_on" value="{{ old('last_contact_on') }}" max="{{ $today }}" class="form-control form-control-sm" title="Last contact"></div>
    <div class="col-7 v-contact"><input name="contact_where" value="{{ old('contact_where') }}" class="form-control form-control-sm" placeholder="Where"></div>
    <div class="col-12"><label class="form-check"><input type="checkbox" name="entered_bird_areas" value="1" class="form-check-input" id="vBirds" @checked(old('entered_bird_areas'))> Goes into bird houses / pens</label></div>
    <div class="col-12 v-birds"><select name="land_unit_ids[]" multiple class="form-select form-select-sm" size="3">@foreach ($lands->whereIn('kind', ['poultry_house', 'pen', 'store']) as $l)<option value="{{ $l->id }}" @selected(in_array($l->id, old('land_unit_ids', [])))>{{ $l->name }}</option>@endforeach</select></div>
    <div class="col-6 v-birds"><label class="form-check fs-12"><input type="checkbox" name="footbath" value="1" class="form-check-input" @checked(old('footbath', true))> used the footbath</label></div>
    <div class="col-6 v-birds"><label class="form-check fs-12"><input type="checkbox" name="ppe" value="1" class="form-check-input" @checked(old('ppe', true))> farm boots / coverall</label></div>
    @can('Manage biosecurity')<div class="col-12 v-birds v-contact"><input name="override_reason" value="{{ old('override_reason') }}" class="form-control form-control-sm" placeholder="Only if letting in someone inside the {{ $contactHours }}-hour rule: why"></div>@endcan
    <div class="col-12"><input name="notes" value="{{ old('notes') }}" class="form-control form-control-sm" placeholder="Notes"></div>
    <div class="col-12"><button class="btn btn-sm btn-primary">Sign in visitor</button> <span class="fs-11 text-muted">Rule: no bird areas within {{ $contactHours }} hours of touching other poultry.</span></div>
</form>
@push('scripts')
<script>
(function () {
    const c = document.getElementById('vContact'), b = document.getElementById('vBirds');
    function sync() {
        document.querySelectorAll('#visitForm .v-contact').forEach(e => e.classList.toggle('d-none', !c.checked && !e.classList.contains('v-birds')));
        document.querySelectorAll('#visitForm .v-birds').forEach(e => e.classList.toggle('d-none', e.classList.contains('v-contact') ? !(c.checked && b.checked) : !b.checked));
    }
    c.addEventListener('change', sync); b.addEventListener('change', sync); sync();
})();
</script>
@endpush
