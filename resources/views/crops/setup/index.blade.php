@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-seedling-line', 'title' => 'Crop profiles',
        'subtitle' => 'For each crop: the expected crop period, growth stages by week, the farm activities for each stage, and its varieties. Every crop screen uses these to show the week, stage and work due.',
        'crumbs' => ['Crops' => route('crops.index'), 'Crop profiles' => null]])

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Profiles</h5></div>
                <div class="list-group list-group-flush">
                    @forelse ($crops as $c)
                        <a href="{{ route('crops.setup.edit', $c) }}" class="list-group-item list-group-item-action d-flex align-items-center">
                            <span class="avatar-xs me-3"><span class="avatar-title rounded" style="background: {{ $c->color }}22; color: {{ $c->color }}"><i class="{{ $c->icon }}"></i></span></span>
                            <div class="flex-grow-1"><div class="fw-medium">{{ $c->name }} @unless ($c->active)<span class="badge bg-light text-muted">Off</span>@endunless</div>
                                <div class="text-muted fs-12">{{ $c->cycle_weeks }} weeks from {{ $c->referenceLabel() }} · first harvest week {{ $c->first_harvest_week ?? '—' }} · {{ $c->stages_count }} stages · {{ $c->activities_count }} activities · {{ $c->varieties_count }} varieties</div></div>
                            <span class="text-muted fs-12">{{ $c->seasons_count }} seasons</span>
                        </a>
                    @empty
                        <div class="list-group-item text-muted">No crop profiles yet. Start from the tomato template on the right.</div>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Start from a template</h5></div>
                <div class="card-body">
                    @foreach ($templates as $key => $t)
                        <form method="POST" action="{{ route('crops.setup.store') }}" class="d-flex align-items-start gap-2 mb-2">@csrf
                            <input type="hidden" name="template" value="{{ $key }}">
                            <div class="flex-grow-1"><div class="fw-medium">{{ $t['crop']['name'] }}</div><div class="text-muted fs-12">{{ count($t['stages']) }} stages, {{ count($t['activities']) }} activities, {{ count($t['varieties'] ?? []) }} varieties. {{ $t['crop']['notes'] }}</div></div>
                            <button class="btn btn-sm btn-soft-primary">Add</button>
                        </form>
                    @endforeach
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Or start blank</h5></div>
                <form method="POST" action="{{ route('crops.setup.store') }}" class="card-body row g-2">@csrf
                    <div class="col-12"><label class="form-label">Crop</label><input name="name" class="form-control" placeholder="Pepper, Maize, Cassava" required></div>
                    <div class="col-6"><label class="form-label">Weeks counted from</label><select name="reference" class="form-select"><option value="transplant">Transplanting</option><option value="sowing">Sowing</option></select></div>
                    <div class="col-3"><label class="form-label">Crop weeks</label><input type="number" name="cycle_weeks" min="1" class="form-control" value="12" required></div>
                    <div class="col-3"><label class="form-label">1st harvest wk</label><input type="number" name="first_harvest_week" min="1" class="form-control"></div>
                    <div class="col-12"><button class="btn btn-success btn-sm">Create</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection
