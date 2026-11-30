@extends('layouts.page')
@php
    use App\Models\FeedType;
    $can = auth()->user()->can('Manage feed formulas');
    $n = fn ($v, $d = 2) => $v === null ? '—' : ($d ? rtrim(rtrim(number_format((float) $v, $d), '0'), '.') : number_format((float) $v));
    $badge = ['ok' => 'success', 'low' => 'danger', 'high' => 'warning', 'no target' => 'light text-muted'];
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-flask-line', 'title' => 'Feed types, ingredients and formulas',
        'subtitle' => 'Feed types carry the nutrient targets; ingredients carry their nutrient values and price; a formula says how many kg of each go into a tonne and shows whether the feed meets its targets and what it costs.',
        'crumbs' => ['Feed' => route('feed.index'), 'Setup' => null],
        'actions' => $can ? '<form method="POST" action="' . route('feed.starter') . '" class="d-inline">' . csrf_field() . '<button class="btn btn-sm btn-success"><i class="ri-magic-line"></i> Add starter feed types and ingredients</button></form>' : ''])
    <div class="alert alert-info fs-13">Starter targets and ingredient values are typical book figures. Your maize, soybean and fish meal vary by source and season: a lab analysis and a feed nutritionist's check give better results. Change the values to match.</div>

    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">Formulas</h5></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 fs-13">
                <thead class="table-light"><tr><th>Formula</th><th>Makes</th><th class="text-end">Protein %</th><th class="text-end">Energy kcal/kg</th><th class="text-end">Calcium %</th><th class="text-end">Av. phos. %</th><th class="text-end">₦ / bag ({{ $n($bagKg, 0) }} kg)</th></tr></thead>
                <tbody>
                    @forelse ($formulas as $f)
                        @php $a = $f['a']; @endphp
                        <tr><td><a href="{{ route('feed.formula', $f['formula']) }}" class="fw-medium">{{ $f['formula']->name }}</a>@if ($a['warnings'])<i class="ri-error-warning-line text-warning ms-1" title="{{ implode(' ', $a['warnings']) }}"></i>@endif</td><td>{{ $f['formula']->feedType->name }}</td>
                            @foreach (['cp', 'me', 'ca', 'avp'] as $k)<td class="text-end"><span class="badge bg-{{ $badge[$a['checks'][$k]] }}-subtle text-{{ explode(' ', $badge[$a['checks'][$k]])[0] }}">{{ $n($a['per_kg'][$k], $k === 'me' ? 0 : 2) }}</span></td>@endforeach
                            <td class="text-end">{{ $a['cost_per_bag'] !== null ? '₦' . number_format($a['cost_per_bag']) : 'prices missing' }}</td></tr>
                    @empty
                        <tr><td colspan="7" class="text-muted text-center">No formulas yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($can && $types->isNotEmpty())
            <form method="POST" action="{{ route('feed.formulas.store') }}" class="card-footer row g-1">@csrf
                <div class="col-md-4"><input name="name" class="form-control form-control-sm" placeholder="New formula name" required></div>
                <div class="col-md-3"><select name="feed_type_id" class="form-select form-select-sm">@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
                <div class="col-md-3"><select name="copy_from" class="form-select form-select-sm"><option value="">Start empty</option>@foreach ($formulas as $f)<option value="{{ $f['formula']->id }}">Copy {{ $f['formula']->name }}</option>@endforeach</select></div>
                <div class="col-md-2"><button class="btn btn-sm btn-success w-100">Add formula</button></div>
            </form>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-xl-6">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Feed types and targets</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Feed</th><th>Protein %</th><th>Energy</th><th>Calcium %</th><th>g/bird/day</th>@if ($can)<th></th>@endif</tr></thead>
                        <tbody>
                            @forelse ($types as $t)
                                <tr class="{{ $t->active ? '' : 'text-muted' }}"><td>{{ $t->name }}<div class="fs-11 text-muted">{{ FeedType::STAGES[$t->stage] ?? $t->stage }}{{ $t->storeItem ? ' · bought as ' . $t->storeItem->name : '' }}</div></td>
                                    <td>{{ $n($t->target_cp_min) }}–{{ $n($t->target_cp_max) }}</td><td>{{ $n($t->target_me_min, 0) }}–{{ $n($t->target_me_max, 0) }}</td><td>{{ $n($t->target_ca_min) }}–{{ $n($t->target_ca_max) }}</td><td>{{ $n($t->target_g_bird_day, 0) }}</td>
                                    @if ($can)<td><a href="#t{{ $t->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a></td>@endif</tr>
                                @if ($can)<tr class="collapse" id="t{{ $t->id }}"><td colspan="6"><form method="POST" action="{{ route('feed.types.update', $t) }}" class="row g-1">@csrf @method('PUT') @include('feed._type-fields', ['t' => $t])<div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check form-check-inline fs-12"><input type="checkbox" name="active" value="1" class="form-check-input" @checked($t->active)> active</label><button class="btn btn-sm btn-primary">Save</button></div></form></td></tr>@endif
                            @empty
                                <tr><td colspan="6" class="text-muted text-center">No feed types yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($can)<form method="POST" action="{{ route('feed.types.store') }}" class="card-footer row g-1">@csrf @include('feed._type-fields', ['t' => null])<div class="col-12"><button class="btn btn-sm btn-success">Add feed type</button></div></form>@endif
            </div>
        </div>
        <div class="col-xl-6">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Ingredients</h5><p class="fs-12 text-muted mb-0">Link an ingredient to its store item (counted in kg) so mixing takes it from the store at the price paid.</p></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Ingredient</th><th class="text-end">CP %</th><th class="text-end">ME</th><th class="text-end">Ca %</th><th class="text-end">avP %</th><th class="text-end">₦/kg</th>@if ($can)<th></th>@endif</tr></thead>
                        <tbody>
                            @forelse ($ingredients as $i)
                                <tr><td>{{ $i->name }}<div class="fs-11 text-muted">{{ $i->storeItem ? 'store: ' . $i->storeItem->name : 'not in the store' }}{{ $i->max_pct ? ' · max ' . $n($i->max_pct) . '%' : '' }}</div></td>
                                    <td class="text-end">{{ $n($i->cp_pct) }}</td><td class="text-end">{{ $n($i->me_kcal, 0) }}</td><td class="text-end">{{ $n($i->ca_pct) }}</td><td class="text-end">{{ $n($i->avp_pct) }}</td>
                                    <td class="text-end">{{ ($p = $i->pricePerKg()) !== null ? number_format($p, 2) : '—' }}</td>
                                    @if ($can)<td><a href="#i{{ $i->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a></td>@endif</tr>
                                @if ($can)<tr class="collapse" id="i{{ $i->id }}"><td colspan="7"><form method="POST" action="{{ route('feed.ingredients.update', $i) }}" class="row g-1">@csrf @method('PUT') @include('feed._ingredient-fields', ['i' => $i])<div class="col-12"><button class="btn btn-sm btn-primary">Save</button></div></form></td></tr>@endif
                            @empty
                                <tr><td colspan="7" class="text-muted text-center">No ingredients yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($can)<form method="POST" action="{{ route('feed.ingredients.store') }}" class="card-footer row g-1">@csrf @include('feed._ingredient-fields', ['i' => null])<div class="col-12"><button class="btn btn-sm btn-success">Add ingredient</button></div></form>@endif
            </div>
        </div>
    </div>
@endsection
