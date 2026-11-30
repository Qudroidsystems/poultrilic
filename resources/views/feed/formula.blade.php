@extends('layouts.page')
@php
    $can = auth()->user()->can('Manage feed formulas');
    $n = fn ($v, $d = 2) => $v === null ? '—' : ($d ? rtrim(rtrim(number_format((float) $v, $d), '0'), '.') : number_format((float) $v));
    $t = $formula->feedType;
    $badge = ['ok' => 'success', 'low' => 'danger', 'high' => 'warning', 'no target' => 'secondary'];
    $rows = [['cp', 'Crude protein', '%', $t->target_cp_min, $t->target_cp_max], ['me', 'Energy (ME)', 'kcal/kg', $t->target_me_min, $t->target_me_max],
        ['ca', 'Calcium', '%', $t->target_ca_min, $t->target_ca_max], ['avp', 'Available phosphorus', '%', $t->target_avp_min, null]];
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-flask-line', 'title' => $formula->name, 'subtitle' => 'Makes ' . $t->name . ' · kg of each ingredient per tonne (1,000 kg)',
        'crumbs' => ['Feed' => route('feed.index'), 'Setup' => route('feed.setup'), $formula->name => null]])

    @foreach ($a['warnings'] as $w)<div class="alert alert-warning fs-13 py-2">{{ $w }}</div>@endforeach
    <div class="row g-3">
        <div class="col-xl-7">
            <form method="POST" action="{{ route('feed.formulas.update', $formula) }}" class="card">@csrf @method('PUT')
                <div class="card-body row g-2 pb-0">
                    <div class="col-md-6"><input name="name" class="form-control form-control-sm" value="{{ $formula->name }}" @disabled(! $can)></div>
                    <div class="col-md-6"><select name="feed_type_id" class="form-select form-select-sm" @disabled(! $can)>@foreach ($types as $ty)<option value="{{ $ty->id }}" @selected($ty->id === $formula->feed_type_id)>{{ $ty->name }}</option>@endforeach</select></div>
                </div>
                <div class="table-responsive mt-2">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Ingredient</th><th style="width:130px">kg / tonne</th><th class="text-end">%</th><th class="text-end">₦/kg</th><th class="text-end">₦ / tonne</th></tr></thead>
                        <tbody>
                            @foreach ($a['lines'] as $i => $r)
                                <tr><td>@if ($can)<select name="lines[{{ $i }}][feed_ingredient_id]" class="form-select form-select-sm">@foreach ($ingredients as $ing)<option value="{{ $ing->id }}" @selected($ing->id === $r['ingredient']->id)>{{ $ing->name }}</option>@endforeach</select>@else{{ $r['ingredient']->name }}@endif</td>
                                    <td><input type="number" step="any" min="0" name="lines[{{ $i }}][kg_per_tonne]" value="{{ $n($r['line']->kg_per_tonne) }}" class="form-control form-control-sm" @disabled(! $can)></td>
                                    <td class="text-end">{{ $n($r['pct']) }}</td><td class="text-end">{{ $r['price'] !== null ? number_format($r['price'], 2) : '—' }}</td><td class="text-end">{{ $r['cost'] !== null ? number_format($r['cost']) : '—' }}</td></tr>
                            @endforeach
                            @if ($can)
                                @for ($j = $a['lines']->count(); $j < $a['lines']->count() + 3; $j++)
                                    <tr><td><select name="lines[{{ $j }}][feed_ingredient_id]" class="form-select form-select-sm"><option value="">add ingredient…</option>@foreach ($ingredients as $ing)<option value="{{ $ing->id }}">{{ $ing->name }}</option>@endforeach</select></td>
                                        <td><input type="number" step="any" min="0" name="lines[{{ $j }}][kg_per_tonne]" class="form-control form-control-sm"></td><td colspan="3"></td></tr>
                                @endfor
                            @endif
                        </tbody>
                        <tfoot class="fw-semibold"><tr><td>Total</td><td>{{ $n($a['total_kg']) }} kg</td><td></td><td class="text-end">{{ $a['cost_per_kg'] !== null ? number_format($a['cost_per_kg'], 2) : '' }}</td><td class="text-end">{{ $a['cost_per_kg'] !== null ? number_format($a['cost_per_kg'] * 1000) : '' }}</td></tr></tfoot>
                    </table>
                </div>
                @if ($can)<div class="card-footer"><textarea name="notes" rows="2" class="form-control form-control-sm mb-2" placeholder="Notes">{{ $formula->notes }}</textarea><button class="btn btn-sm btn-primary">Save and recalculate</button> <span class="fs-12 text-muted">To remove an ingredient, set its kg to 0.</span></div>@endif
            </form>
        </div>
        <div class="col-xl-5">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">What the feed contains</h5></div>
                <table class="table table-sm mb-0 fs-13">
                    <thead class="table-light"><tr><th>Nutrient</th><th class="text-end">This formula</th><th class="text-end">Target</th><th></th></tr></thead>
                    @foreach ($rows as [$k, $label, $unit, $min, $max])
                        <tr><td>{{ $label }}</td><td class="text-end fw-medium">{{ $n($a['per_kg'][$k], $k === 'me' ? 0 : 2) }} {{ $unit }}</td><td class="text-end text-muted">{{ $min !== null ? $n($min, $k === 'me' ? 0 : 2) : '' }}{{ $max !== null ? '–' . $n($max, $k === 'me' ? 0 : 2) : ($min !== null ? '+' : '—') }}</td>
                            <td><span class="badge bg-{{ $badge[$a['checks'][$k]] }}">{{ $a['checks'][$k] }}</span></td></tr>
                    @endforeach
                    <tr><td>Lysine</td><td class="text-end">{{ $n($a['per_kg']['lys']) }} %</td><td colspan="2"></td></tr>
                    <tr><td>Methionine</td><td class="text-end">{{ $n($a['per_kg']['met']) }} %</td><td colspan="2"></td></tr>
                    <tr class="fw-semibold"><td>Cost</td><td class="text-end">{{ $a['cost_per_bag'] !== null ? '₦' . number_format($a['cost_per_bag']) . ' / ' . $n($bagKg, 0) . ' kg bag' : 'some prices missing' }}</td><td colspan="2"></td></tr>
                </table>
            </div>
            @can('Mix feed')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Mix a batch</h5><p class="fs-12 text-muted mb-0">Ingredients linked to the store are taken out of it (first to expire first) and the cost charged to poultry feed. The bags go into feed stock.</p></div>
                    <form method="POST" action="{{ route('feed.mix', $formula) }}" class="card-body row g-2">@csrf
                        <div class="col-6"><label class="form-label">Batch (kg)</label><input type="number" step="any" min="1" name="batch_kg" class="form-control form-control-sm" value="1000" required></div>
                        <div class="col-6"><label class="form-label">Date</label><input type="date" name="mixed_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-6"><input name="operator_name" list="staffList" class="form-control form-control-sm" placeholder="Mixed by"><datalist id="staffList">@foreach ($staff as $s)<option value="{{ $s->name }}">@endforeach</datalist></div>
                        <div class="col-6"><input name="notes" class="form-control form-control-sm" placeholder="Notes"></div>
                        <div class="col-12"><button class="btn btn-sm btn-success">Mix and add to stock</button></div>
                    </form>
                    @if ($mixings->isNotEmpty())<ul class="list-group list-group-flush fs-13">@foreach ($mixings as $m)<li class="list-group-item d-flex justify-content-between"><a href="{{ route('feed.mixing', $m) }}">{{ $m->number }} · {{ $m->mixed_on->format('j M') }}</a><span>{{ $n($m->bags) }} bags · ₦{{ number_format($m->cost_per_bag) }}/bag</span></li>@endforeach</ul>@endif
                </div>
            @endcan
        </div>
    </div>
@endsection
