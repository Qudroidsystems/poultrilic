@extends('layouts.page')
@php use App\Models\CropActivityTemplate as A; @endphp
@section('page')
    @include('partials.page-header', ['icon' => $crop->icon, 'title' => $crop->name . ' profile',
        'subtitle' => 'Weeks count from ' . $crop->referenceLabel() . '. Week 0 is the nursery. Changes apply to every season of this crop and are logged.',
        'crumbs' => ['Crops' => route('crops.index'), 'Crop profiles' => route('crops.setup.index'), $crop->name => null]])

    @if ($suggestions)
        <div class="card border-info">
            <div class="card-header bg-info-subtle"><h5 class="card-title mb-0"><i class="ri-lightbulb-flash-line"></i> Suggested by the system</h5></div>
            <div class="list-group list-group-flush">
                @foreach ($suggestions as $s)
                    <div class="list-group-item d-flex align-items-center gap-3">
                        <div class="flex-grow-1"><div class="fw-medium">{{ $s['label'] }}: {{ $s['current'] ?? '—' }} → <span class="text-info">{{ $s['suggested'] }}</span></div><div class="text-muted fs-12">{{ $s['reason'] }}</div></div>
                        <form method="POST" action="{{ route('crops.setup.accept', $crop) }}">@csrf<input type="hidden" name="key" value="{{ $s['key'] }}"><button class="btn btn-sm btn-info">Accept</button></form>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('crops.setup.update', $crop) }}">@csrf @method('PUT')
        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Crop period</h5></div>
            <div class="card-body row g-2">
                <div class="col-md-3"><label class="form-label">Crop</label><input name="name" class="form-control" value="{{ old('name', $crop->name) }}" required></div>
                <div class="col-md-4"><label class="form-label">Family (for rotation)</label><input name="family" class="form-control" value="{{ old('family', $crop->family) }}"></div>
                <div class="col-md-3"><label class="form-label">Weeks counted from</label><select name="reference" class="form-select"><option value="transplant">Transplanting</option><option value="sowing" @selected($crop->reference === 'sowing')>Sowing</option></select></div>
                <div class="col-md-2 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="active" value="1" id="cropActive" @checked($crop->active)><label class="form-check-label" for="cropActive">In use</label></div></div>
                <div class="col-6 col-md-2"><label class="form-label">Nursery days (min)</label><input type="number" name="nursery_days_min" class="form-control" value="{{ old('nursery_days_min', $crop->nursery_days_min) }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">Nursery days (max)</label><input type="number" name="nursery_days_max" class="form-control" value="{{ old('nursery_days_max', $crop->nursery_days_max) }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">Crop weeks</label><input type="number" name="cycle_weeks" class="form-control" value="{{ old('cycle_weeks', $crop->cycle_weeks) }}" required></div>
                <div class="col-6 col-md-2"><label class="form-label">First harvest week</label><input type="number" name="first_harvest_week" class="form-control" value="{{ old('first_harvest_week', $crop->first_harvest_week) }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">…earliest week</label><input type="number" name="first_harvest_week_min" class="form-control" value="{{ old('first_harvest_week_min', $crop->first_harvest_week_min) }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">…latest week</label><input type="number" name="first_harvest_week_max" class="form-control" value="{{ old('first_harvest_week_max', $crop->first_harvest_week_max) }}"></div>
                <div class="col-6 col-md-2"><label class="form-label">Crate net kg</label><input type="number" step="any" name="crate_kg" class="form-control" value="{{ old('crate_kg', $crop->crate_kg) }}" required></div>
                <div class="col-6 col-md-4"><label class="form-label">Grades (comma-separated)</label><input name="grades" class="form-control" value="{{ old('grades', implode(', ', $crop->gradeList())) }}"></div>
                <div class="col-md-6"><label class="form-label">Notes</label><input name="notes" class="form-control" value="{{ old('notes', $crop->notes) }}"></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Growth stages</h5><p class="text-muted fs-12 mb-0">Week 0 = nursery. Tick "remove" to delete a stage; fill the blank rows to add.</p></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Stage</th><th style="width:90px">From wk</th><th style="width:90px">To wk</th><th>Signs it has started</th><th>Watch for</th><th class="text-center">Remove</th></tr></thead>
                    <tbody>
                        @foreach ($crop->stages->values()->concat(array_fill(0, 2, null)) as $i => $s)
                            <tr>
                                <td><input type="hidden" name="stages[{{ $i }}][id]" value="{{ $s?->id }}"><input name="stages[{{ $i }}][name]" class="form-control form-control-sm" value="{{ $s?->name }}" placeholder="{{ $s ? '' : 'New stage' }}"></td>
                                <td><input type="number" min="0" name="stages[{{ $i }}][start_week]" class="form-control form-control-sm" value="{{ $s?->start_week }}"></td>
                                <td><input type="number" min="0" name="stages[{{ $i }}][end_week]" class="form-control form-control-sm" value="{{ $s?->end_week }}"></td>
                                <td><input name="stages[{{ $i }}][signs]" class="form-control form-control-sm" value="{{ $s?->signs }}"></td>
                                <td><input name="stages[{{ $i }}][watch_for]" class="form-control form-control-sm" value="{{ $s?->watch_for }}"></td>
                                <td class="text-center">@if ($s)<input type="checkbox" class="form-check-input" name="stages[{{ $i }}][remove]" value="1">@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Activities by week</h5><p class="text-muted fs-12 mb-0">These appear as "due this week" on every season of this crop.</p></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Activity</th><th>Type</th><th style="width:80px">From</th><th style="width:80px">To</th><th>How often</th><th style="width:70px">×/wk</th><th>Who</th><th>Notes</th><th class="text-center">Remove</th></tr></thead>
                    <tbody>
                        @foreach ($crop->activities->values()->concat(array_fill(0, 3, null)) as $i => $a)
                            <tr>
                                <td><input type="hidden" name="activities[{{ $i }}][id]" value="{{ $a?->id }}"><input name="activities[{{ $i }}][name]" class="form-control form-control-sm" value="{{ $a?->name }}" placeholder="{{ $a ? '' : 'New activity' }}"></td>
                                <td><select name="activities[{{ $i }}][activity_type]" class="form-select form-select-sm">@foreach (A::TYPES as $k => $label)<option value="{{ $k }}" @selected(($a?->activity_type ?? 'other') === $k)>{{ $label }}</option>@endforeach</select></td>
                                <td><input type="number" min="0" name="activities[{{ $i }}][start_week]" class="form-control form-control-sm" value="{{ $a?->start_week }}"></td>
                                <td><input type="number" min="0" name="activities[{{ $i }}][end_week]" class="form-control form-control-sm" value="{{ $a?->end_week }}"></td>
                                <td><select name="activities[{{ $i }}][frequency]" class="form-select form-select-sm">@foreach (A::FREQUENCIES as $k => $label)<option value="{{ $k }}" @selected(($a?->frequency ?? 'weekly') === $k)>{{ $label }}</option>@endforeach</select></td>
                                <td><input type="number" min="1" name="activities[{{ $i }}][times_per_week]" class="form-control form-control-sm" value="{{ $a?->times_per_week }}"></td>
                                <td><input name="activities[{{ $i }}][who]" class="form-control form-control-sm" value="{{ $a?->who }}"></td>
                                <td><input name="activities[{{ $i }}][notes]" class="form-control form-control-sm" value="{{ $a?->notes }}"></td>
                                <td class="text-center">@if ($a)<input type="checkbox" class="form-check-input" name="activities[{{ $i }}][remove]" value="1">@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Varieties</h5><p class="text-muted fs-12 mb-0">A variety's first harvest week overrides the crop's. Days to maturity from the seed packet produce a suggestion.</p></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Variety</th><th style="width:90px">Code</th><th>Seed company</th><th style="width:110px">Days to maturity</th><th style="width:110px">1st harvest wk</th><th>Resistance (from packet)</th><th class="text-center">Remove</th></tr></thead>
                    <tbody>
                        @foreach ($crop->varieties->values()->concat(array_fill(0, 2, null)) as $i => $v)
                            <tr>
                                <td><input type="hidden" name="varieties[{{ $i }}][id]" value="{{ $v?->id }}"><input name="varieties[{{ $i }}][name]" class="form-control form-control-sm" value="{{ $v?->name }}" placeholder="{{ $v ? '' : 'New variety' }}"></td>
                                <td><input name="varieties[{{ $i }}][code]" class="form-control form-control-sm" value="{{ $v?->code }}"></td>
                                <td><input name="varieties[{{ $i }}][seed_company]" class="form-control form-control-sm" value="{{ $v?->seed_company }}"></td>
                                <td><input type="number" min="1" name="varieties[{{ $i }}][days_to_maturity]" class="form-control form-control-sm" value="{{ $v?->days_to_maturity }}"></td>
                                <td><input type="number" min="1" name="varieties[{{ $i }}][first_harvest_week]" class="form-control form-control-sm" value="{{ $v?->first_harvest_week }}"></td>
                                <td><input name="varieties[{{ $i }}][resistance]" class="form-control form-control-sm" value="{{ $v?->resistance }}"></td>
                                <td class="text-center">@if ($v)<input type="checkbox" class="form-check-input" name="varieties[{{ $i }}][remove]" value="1">@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center"><span class="text-muted fs-12">Saving logs what changed.</span><button class="btn btn-success">Save profile</button></div>
        </div>
    </form>

    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">Change log</h5></div>
        <div class="list-group list-group-flush">
            @forelse ($crop->changes->take(30) as $c)
                <div class="list-group-item fs-13"><span class="text-muted">{{ $c->created_at->format('j M Y H:i') }} · {{ $c->user?->name ?? 'System' }} · {{ $c->source }}</span><div>{{ $c->summary }}</div></div>
            @empty
                <div class="list-group-item text-muted">No changes yet.</div>
            @endforelse
        </div>
    </div>
@endsection
