@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-add-circle-line', 'title' => 'New crop season',
        'subtitle' => 'Choose the crop and land, give the dates, and enter plants per variety. Poultrilic creates the plots, splits each variety across the blocks and randomises the strip order in each block.',
        'crumbs' => ['Crops' => route('crops.index'), 'New season' => null]])

    @if (! $crop)
        <div class="alert alert-info">Add a crop profile first. <a href="{{ route('crops.setup.index') }}">Crop profiles</a></div>
    @else
        <form method="GET" class="mb-3 d-flex gap-2 align-items-center"><label class="form-label mb-0">Crop</label>
            <select name="crop" class="form-select w-auto" onchange="this.form.submit()">@foreach ($crops as $c)<option value="{{ $c->id }}" @selected($c->id === $crop->id)>{{ $c->name }}</option>@endforeach</select></form>

        <form method="POST" action="{{ route('crops.seasons.store') }}">@csrf
            <input type="hidden" name="crop_id" value="{{ $crop->id }}">
            <div class="row g-3">
                <div class="col-xl-7">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Season</h5></div>
                        <div class="card-body row g-2">
                            <div class="col-md-8"><label class="form-label">Name</label><input name="name" class="form-control" value="{{ old('name', $crop->name . ' ' . ($crop->varieties->count() > 1 ? 'variety trial ' : '') . now()->format('Y')) }}" required></div>
                            <div class="col-md-4"><label class="form-label">Type</label><select name="type" class="form-select"><option value="trial" @selected($crop->varieties->count() > 1)>Variety trial</option><option value="production" @selected($crop->varieties->count() <= 1)>Production</option></select></div>
                            <div class="col-md-6"><label class="form-label">Land</label><select name="land_unit_id" class="form-select"><option value="">— choose —</option>
                                @foreach ($land as $l)<option value="{{ $l->id }}" @selected((int) old('land_unit_id') === $l->id)>{{ $l->name }} ({{ $l->sizeLabel() }})</option>@endforeach</select>
                                @if ($land->isEmpty())<div class="fs-12 text-muted mt-1">No land yet. <a href="{{ route('land.index') }}">Add it to the land register</a>.</div>@endif</div>
                            <div class="col-md-6"><label class="form-label">Manager</label><select name="manager_id" class="form-select"><option value="">—</option>@foreach ($managers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select></div>
                            <div class="col-6 col-md-3"><label class="form-label">Sowing date</label><input type="date" name="sowing_date" class="form-control" value="{{ old('sowing_date') }}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">{{ $crop->reference === 'sowing' ? 'Transplant (if any)' : 'Transplant date' }}</label><input type="date" name="transplant_date" class="form-control" value="{{ old('transplant_date') }}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">Row spacing (m)</label><input type="number" step="any" name="row_spacing_m" class="form-control" value="{{ old('row_spacing_m', 1.0) }}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">Plant spacing (m)</label><input type="number" step="any" name="plant_spacing_m" class="form-control" value="{{ old('plant_spacing_m', 0.5) }}"></div>
                            <div class="col-6 col-md-3"><label class="form-label">Crate net kg</label><input type="number" step="any" name="crate_kg" class="form-control" value="{{ old('crate_kg', $crop->crate_kg) }}"></div>
                            <div class="col-6 col-md-5"><label class="form-label">Shared costs split by</label><select name="cost_allocation" class="form-select"><option value="plants">Plant count</option><option value="area">Area</option><option value="use">Measured use</option><option value="manual">Manual %</option></select></div>
                            <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control">{{ old('notes') }}</textarea></div>
                            <p class="fs-12 text-muted mb-0">Weeks count from {{ $crop->referenceLabel() }}. Planned dates are fine; correct them when the work happens.</p>
                        </div>
                    </div>
                </div>
                <div class="col-xl-5">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Plants and blocks</h5></div>
                        <div class="card-body">
                            @forelse ($crop->varieties as $v)
                                <div class="d-flex align-items-center gap-2 mb-2"><label class="flex-grow-1 mb-0">{{ $v->name }} <span class="text-muted fs-12">({{ $v->labelCode() }})</span></label>
                                    <input type="number" min="0" name="plants[{{ $v->id }}]" class="form-control w-50" value="{{ old('plants.' . $v->id) }}" placeholder="plants"></div>
                            @empty
                                <p class="text-muted">This crop has no varieties yet. <a href="{{ route('crops.setup.edit', $crop) }}">Add them to the profile</a>.</p>
                            @endforelse
                            <div class="row g-2 mt-2">
                                <div class="col-6"><label class="form-label">Replicate blocks</label><input type="number" min="1" max="20" name="blocks" class="form-control" value="{{ old('blocks', $crop->varieties->count() > 1 ? 4 : 1) }}"></div>
                                <div class="col-6 d-flex align-items-end"><div class="form-check"><input type="hidden" name="randomise" value="0"><input class="form-check-input" type="checkbox" name="randomise" value="1" id="rnd" checked><label class="form-check-label" for="rnd">Randomise strip order in each block</label></div></div>
                            </div>
                            <button class="btn btn-success mt-3 w-100">Create season and plots</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    @endif
@endsection
