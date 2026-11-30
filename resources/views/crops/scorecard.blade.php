@extends('layouts.page')
@php
    use App\Services\CropCosts;
    $rows = $card['rows'];
    $f = fn ($v, $d = 1) => $v === null ? '—' : rtrim(rtrim(number_format($v, $d), '0'), '.');
    $n = fn ($v) => $v === null ? '—' : ($v < 0 ? '−' : '') . '₦' . number_format(abs($v));
    $n2 = fn ($v) => $v === null ? '—' : ($v < 0 ? '−' : '') . '₦' . number_format(abs($v), 2);
    $best = function ($key, $high = true) use ($rows) {
        $vals = $rows->pluck($key)->filter(fn ($v) => $v !== null);
        return $vals->count() > 1 ? ($high ? $vals->max() : $vals->min()) : null;
    };
    $cell = function ($r, $key, $fmt, $high = true) use ($best) {
        $b = $best($key, $high);
        return '<td class="text-end' . ($b !== null && $r[$key] === $b ? ' fw-semibold text-success' : '') . '">' . e($fmt($r[$key])) . '</td>';
    };
    $today = \App\Services\DiaryRecorder::today();
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-trophy-line', 'title' => 'Variety scorecard',
        'subtitle' => $season->name . ' · yield, quality, pest and disease pressure, cost and profit for each variety, from the season\'s records.',
        'crumbs' => ['Crops' => route('crops.index'), $season->name => route('crops.seasons.show', $season), 'Scorecard' => null],
        'pills' => array_filter([
            $canMoney && $card['leader_per_plant'] ? 'Best profit per plant: ' . $card['leader_per_plant'] : null,
            $canMoney && $card['leader_per_m2'] ? 'Best profit per m²: ' . $card['leader_per_m2'] : null,
        ])])

    @foreach ($card['missing'] as $m)<div class="alert alert-warning py-2 fs-13 mb-2">{{ $m }}</div>@endforeach

    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">Side by side</h5><p class="text-muted fs-12 mb-0">Best value in each row is in green. Marketable = all grades except Reject. Disease and pest % add up repeated weekly counts, so they show pressure over the season, not plants ever affected.</p></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Measure</th>@foreach ($rows as $r)<th class="text-end">{{ $r['name'] }}</th>@endforeach</tr></thead>
                <tbody>
                    <tr><td>{{ $rows->every(fn ($r) => $r['established_entered']) ? 'Established plants' : 'Plants (planted)' }}</td>@foreach ($rows as $r)<td class="text-end">{{ number_format($r['plants']) }}</td>@endforeach</tr>
                    <tr><td>Area</td>@foreach ($rows as $r)<td class="text-end">{{ $f($r['area_m2']) }} m²</td>@endforeach</tr>
                    <tr><td>Marketable kg</td>@foreach ($rows as $r)<td class="text-end">{{ $f($r['harvest']['marketable_kg'] ?? 0) }}</td>@endforeach</tr>
                    <tr><td>Reject kg</td>@foreach ($rows as $r)<td class="text-end">{{ $f($r['harvest']['reject_kg'] ?? 0) }}</td>@endforeach</tr>
                    <tr><td>Grade A share</td>@foreach ($rows as $r)<td class="text-end">{{ isset($r['harvest']['grade_a_share']) ? $f($r['harvest']['grade_a_share']) . '%' : '—' }}</td>@endforeach</tr>
                    <tr><td>Crate equivalents</td>@foreach ($rows as $r)<td class="text-end">{{ $f($r['harvest']['crates'] ?? null) }}</td>@endforeach</tr>
                    <tr><td>kg per plant</td>@foreach ($rows as $r)<td class="text-end">{{ $f($r['harvest']['kg_per_plant'] ?? null, 3) }}</td>@endforeach</tr>
                    <tr><td>kg per m²</td>@foreach ($rows as $r)<td class="text-end">{{ $f($r['harvest']['kg_per_m2'] ?? null, 2) }}</td>@endforeach</tr>
                    <tr><td>Average fruit weight</td>@foreach ($rows as $r)<td class="text-end">{{ isset($r['harvest']['avg_fruit_g']) ? $f($r['harvest']['avg_fruit_g']) . ' g' : '—' }}</td>@endforeach</tr>
                    <tr><td>Disease-affected</td>@foreach ($rows as $r)<td class="text-end">{{ $r['disease_pct'] !== null ? $f($r['disease_pct']) . '%' : '—' }}</td>@endforeach</tr>
                    <tr><td>Pest-affected</td>@foreach ($rows as $r)<td class="text-end">{{ $r['pest_pct'] !== null ? $f($r['pest_pct']) . '%' : '—' }}</td>@endforeach</tr>
                    @if ($canMoney)
                        <tr class="table-light"><td colspan="{{ 1 + $rows->count() }}" class="fw-semibold fs-12 text-uppercase text-muted">Money</td></tr>
                        <tr><td>Gross revenue (sold)</td>@foreach ($rows as $r){!! $cell($r, 'revenue', $n) !!}@endforeach</tr>
                        <tr><td>Direct costs</td>@foreach ($rows as $r)<td class="text-end">{{ $n($r['direct']) }}</td>@endforeach</tr>
                        <tr><td>Share of shared costs</td>@foreach ($rows as $r)<td class="text-end">{{ $n($r['shared']) }}</td>@endforeach</tr>
                        <tr><td>Total cost</td>@foreach ($rows as $r){!! $cell($r, 'cost', $n, false) !!}@endforeach</tr>
                        <tr class="fw-semibold"><td>Net profit</td>@foreach ($rows as $r){!! $cell($r, 'profit', $n) !!}@endforeach</tr>
                        <tr class="fw-semibold"><td>Net profit per plant</td>@foreach ($rows as $r){!! $cell($r, 'profit_per_plant', $n2) !!}@endforeach</tr>
                        <tr class="fw-semibold"><td>Net profit per m²</td>@foreach ($rows as $r){!! $cell($r, 'profit_per_m2', $n2) !!}@endforeach</tr>
                        <tr><td>Cost per marketable kg (break-even price)</td>@foreach ($rows as $r){!! $cell($r, 'cost_per_kg', $n2, false) !!}@endforeach</tr>
                        <tr><td>Average price received</td>@foreach ($rows as $r)<td class="text-end">{{ isset($r['harvest']['avg_price']) ? $n2($r['harvest']['avg_price']) . '/kg' : '—' }}</td>@endforeach</tr>
                    @endif
                    <tr><td>Checks</td>@foreach ($rows as $r)<td class="text-end fs-12 {{ $r['flags'] ? 'text-warning' : 'text-muted' }}">{{ $r['flags'] ? implode('; ', $r['flags']) : 'none' }}</td>@endforeach</tr>
                </tbody>
            </table>
        </div>
        @if ($canMoney)<div class="card-footer fs-12 text-muted">Season: revenue {{ $n($card['totals']['revenue']) }} · costs {{ $n($card['totals']['cost']) }} · profit {{ $n($card['totals']['profit']) }}. Check thresholds are in Prices &amp; Costs.</div>@endif
    </div>

    <div class="row g-3">
        @if ($canMoney)
            <div class="col-xl-7">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Costs</h5><p class="text-muted fs-12 mb-0">Every cost once: to one variety, or shared. Shared costs ({{ $n($card['costs']['shared']) }}) are split by {{ strtolower($card['costs']['method_label']) }}.</p></div>
                    <div class="table-responsive" style="max-height: 360px">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Date</th><th>For</th><th>Category</th><th>Description</th><th class="text-end">Amount</th><th></th></tr></thead>
                            <tbody>
                                @forelse ($season->expenses as $e)
                                    <tr><td class="text-nowrap">{{ $e->expense_date->format('j M') }}</td><td>{{ $e->variety?->name ?? 'Shared' }}</td><td>{{ $e->category_label }}</td>
                                        <td class="fs-13">{{ $e->description }}{{ $e->quantity ? ' · ' . $f($e->quantity, 3) . ' ' . $e->unit . ($e->unit_cost ? ' × ₦' . number_format($e->unit_cost) : '') : '' }}</td>
                                        <td class="text-end">{{ $n2($e->amount) }}</td>
                                        <td>@can('Delete expense')<form method="POST" action="{{ route('crops.costs.destroy', [$season, $e]) }}" onsubmit="return confirm('Delete this cost?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0"><i class="ri-delete-bin-line"></i></button></form>@endcan</td></tr>
                                @empty
                                    <tr><td colspan="6" class="text-muted text-center py-3">No costs yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @can('Create expense')
                        <form method="POST" action="{{ route('crops.costs.store', $season) }}" class="card-body border-top row g-2">@csrf
                            <div class="col-6 col-md-3"><input type="date" name="expense_date" class="form-control form-control-sm" value="{{ old('expense_date', $today) }}" max="{{ $today }}"></div>
                            <div class="col-6 col-md-3"><select name="crop_variety_id" class="form-select form-select-sm"><option value="">Shared</option>@foreach ($season->crop->varieties as $v)<option value="{{ $v->id }}">{{ $v->name }}</option>@endforeach</select></div>
                            <div class="col-6 col-md-3"><select name="category" class="form-select form-select-sm">@foreach ($categories as $k => $l)<option value="{{ $k }}" @selected(old('category') === $k)>{{ $l }}</option>@endforeach</select></div>
                            <div class="col-6 col-md-3"><input name="vendor" class="form-control form-control-sm" placeholder="Supplier"></div>
                            <div class="col-md-5"><input name="description" class="form-control form-control-sm" placeholder="e.g. NPK 20-10-10, drip tape"></div>
                            <div class="col-4 col-md-2"><input type="number" step="any" min="0" name="quantity" class="form-control form-control-sm" placeholder="Qty"></div>
                            <div class="col-4 col-md-2"><input name="unit" class="form-control form-control-sm" placeholder="Unit"></div>
                            <div class="col-4 col-md-3"><input type="number" step="any" min="0" name="unit_cost" class="form-control form-control-sm" placeholder="₦ per unit"></div>
                            <div class="col-8 col-md-4"><input type="number" step="any" min="0" name="amount" class="form-control form-control-sm" placeholder="Total ₦ (or qty × unit cost)"></div>
                            <div class="col-4 col-md-2"><button class="btn btn-sm btn-success w-100">Add cost</button></div>
                        </form>
                    @endcan
                </div>
            </div>
            <div class="col-xl-5">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">How shared costs are split</h5></div>
                    <div class="card-body">
                        <table class="table table-sm mb-3"><thead><tr><th>Variety</th><th class="text-end">Share</th><th class="text-end">Shared ₦</th></tr></thead><tbody>
                            @foreach ($rows as $r)<tr><td>{{ $r['name'] }}</td><td class="text-end">{{ $card['costs']['varieties'][$r['variety']?->id]['share_pct'] ?? '—' }}%</td><td class="text-end">{{ $n($r['shared']) }}</td></tr>@endforeach
                        </tbody></table>
                        @can('Manage crop seasons')
                            <form method="POST" action="{{ route('crops.split', $season) }}" class="row g-2">@csrf @method('PUT')
                                <div class="col-12"><select name="cost_allocation" class="form-select form-select-sm">@foreach (CropCosts::METHODS as $k => $l)<option value="{{ $k }}" @selected($season->cost_allocation === $k)>{{ $l }}</option>@endforeach</select></div>
                                @foreach ($season->crop->varieties->whereIn('id', $season->plots->pluck('crop_variety_id')) as $v)
                                    <div class="col-6 fs-13">{{ $v->name }}</div><div class="col-6"><div class="input-group input-group-sm"><input type="number" step="any" min="0" max="100" name="split[{{ $v->id }}]" class="form-control" value="{{ $season->manual_split[$v->id] ?? '' }}"><span class="input-group-text">%</span></div></div>
                                @endforeach
                                <div class="col-12 fs-12 text-muted">Percentages are used only for the manual and measured-use methods, and must add to 100. Use one method for the whole season.</div>
                                <div class="col-12"><button class="btn btn-sm btn-light">Save split</button></div>
                            </form>
                        @endcan
                        @if ($card['costs']['by_category'])
                            <div class="mt-3 fs-13"><div class="fw-medium mb-1">By category</div>@foreach ($card['costs']['by_category'] as $cat => $amt)<div class="d-flex justify-content-between"><span>{{ $categories[$cat] ?? $cat }}</span><span>{{ $n($amt) }}</span></div>@endforeach</div>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Weekly plot counts</h5><p class="text-muted fs-12 mb-0">The trial's weekly monitoring: living, flowering, assessed, disease- and pest-affected plants.</p></div>
                @can('Record crop observations')
                    <form method="POST" action="{{ route('crops.counts.store', $season) }}">@csrf
                        <div class="card-body pb-0"><input type="date" name="counted_on" class="form-control form-control-sm w-auto" value="{{ $today }}" max="{{ $today }}"></div>
                        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Plot</th><th>Living</th><th>Flowering</th><th>Assessed</th><th>Diseased</th><th>Pest-affected</th><th>Notes</th></tr></thead><tbody>
                            @foreach ($season->plots as $i => $p)
                                <tr><td class="fw-medium text-nowrap">{{ $p->label }}<input type="hidden" name="rows[{{ $i }}][plot_id]" value="{{ $p->id }}"></td>
                                    @foreach (['living', 'flowering', 'assessed', 'diseased', 'pest_affected'] as $k)<td><input type="number" min="0" name="rows[{{ $i }}][{{ $k }}]" class="form-control form-control-sm" style="width:80px"></td>@endforeach
                                    <td><input name="rows[{{ $i }}][notes]" class="form-control form-control-sm"></td></tr>
                            @endforeach
                        </tbody></table></div>
                        <div class="card-footer text-end"><button class="btn btn-sm btn-success">Save counts</button></div>
                    </form>
                @endcan
                @if ($counts->isNotEmpty())
                    <details class="card-body border-top"><summary class="fs-13 fw-medium">Recent counts</summary>
                        <table class="table table-sm mt-2 mb-0"><thead><tr><th>Date</th><th>Wk</th><th>Plot</th><th class="text-end">Living</th><th class="text-end">Flowering</th><th class="text-end">Assessed</th><th class="text-end">Diseased</th><th class="text-end">Pest</th></tr></thead><tbody>
                        @foreach ($counts as $c)<tr><td>{{ $c->counted_on->format('j M') }}</td><td>{{ $c->week_no }}</td><td>{{ $c->plot->label }}</td><td class="text-end">{{ $c->living }}</td><td class="text-end">{{ $c->flowering }}</td><td class="text-end">{{ $c->assessed }}</td><td class="text-end">{{ $c->diseased }}</td><td class="text-end">{{ $c->pest_affected }}</td></tr>@endforeach
                        </tbody></table></details>
                @endif
            </div>
        </div>

        @can('Manage crop seasons')
            <div class="col-xl-5">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Import the Excel tracker</h5><p class="text-muted fs-12 mb-0">The Tomato Trial Harvest and Profit Tracker: weekly log, harvest and sales log, costs, crate weight and established plants. You see a preview before anything is saved.</p></div>
                    <form method="POST" action="{{ route('crops.import.preview', $season) }}" enctype="multipart/form-data" class="card-body d-flex gap-2">@csrf
                        <input type="file" name="workbook" accept=".xlsx,.xlsm,.xls" class="form-control form-control-sm" required><button class="btn btn-sm btn-primary">Preview</button></form>
                    @if ($imports->isNotEmpty())
                        <div class="list-group list-group-flush">
                            @foreach ($imports as $b)
                                <div class="list-group-item fs-13">{{ $b->filename }} <span class="badge bg-light text-muted">{{ $b->status }}</span> <span class="text-muted">{{ $b->created_at->format('j M H:i') }}</span>
                                    @foreach ($b->summary['sale_errors'] ?? [] as $err)<div class="text-warning fs-12">{{ $err }}</div>@endforeach</div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endcan
    </div>
@endsection
