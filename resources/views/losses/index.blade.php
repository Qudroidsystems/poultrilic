@extends('layouts.page')
@php
    use App\Models\LossEvent as LE;
    use App\Models\StockCount as SC;
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $sm = $summary;
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-spy-line', 'title' => 'Losses and stock counts',
        'subtitle' => 'Count what is really there (eggs, birds, feed, produce, store items) and compare it with the records. A shortage opens a loss case. Theft, predators, damage, spoilage and cash shortages are recorded with their value and follow-up.',
        'crumbs' => ['Losses' => null]])

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Lost, last 30 days', 'value' => '₦' . number_format($sm['month_value']), 'sub' => '₦' . number_format($sm['year_value']) . ' this year (after recoveries)', 'icon' => 'ri-money-dollar-circle-line', 'tone' => $sm['month_value'] > 0 ? 'danger' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Open cases', 'value' => $sm['open'], 'sub' => 'still being followed up', 'icon' => 'ri-folder-warning-line', 'tone' => $sm['open'] ? 'warning' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Eggs missing (30 days)', 'value' => number_format($sm['eggs_missing']), 'sub' => $sm['eggs_missing_pct'] !== null ? $sm['eggs_missing_pct'] . '% of ' . number_format($sm['eggs_laid']) . ' laid' : 'no eggs recorded', 'icon' => 'ri-egg-line', 'tone' => ($sm['eggs_missing_pct'] ?? 0) > 0.5 ? 'danger' : 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Birds stolen / missing (30 days)', 'value' => number_format($sm['birds_stolen']), 'sub' => 'from the daily records', 'icon' => 'ri-footprint-line', 'tone' => $sm['birds_stolen'] ? 'danger' : 'success'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2"><h5 class="card-title mb-0">Loss cases</h5>
                    <div class="btn-group btn-group-sm">@foreach (['open' => 'Open', 'closed' => 'Closed', 'all' => 'All'] as $k => $l)<a href="{{ route('losses.index', ['status' => $k]) }}" class="btn {{ $status === $k ? 'btn-primary' : 'btn-light' }}">{{ $l }}</a>@endforeach</div></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Case</th><th>Found</th><th>What</th><th>Kind</th><th class="text-end">Quantity</th><th class="text-end">Value</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($cases as $c)
                                <tr><td><a href="{{ route('losses.show', $c) }}" class="fw-medium">{{ $c->number }}</a></td><td class="text-nowrap">{{ $c->found_on->format('j M') }}</td>
                                    <td>{{ $c->label() }}<div class="fs-11 text-muted">{{ collect([$c->flock?->display_name, $c->land?->name])->filter()->implode(' · ') }}</div></td>
                                    <td>{{ LE::KINDS[$c->kind] ?? $c->kind }}{{ $c->reported_to_police ? ' · police' : '' }}</td>
                                    <td class="text-end">{{ $c->item_type === 'cash' ? '₦' . number_format($c->quantity) : $q($c->quantity) . ' ' . $c->unit }}</td><td class="text-end">₦{{ number_format($c->netValue()) }}</td>
                                    <td><span class="badge bg-{{ $c->status === 'open' ? 'warning' : 'secondary' }}-subtle text-{{ $c->status === 'open' ? 'warning' : 'secondary' }}">{{ $c->status }}</span></td></tr>
                            @empty
                                <tr><td colspan="7" class="text-muted text-center">No {{ $status === 'all' ? '' : $status }} loss cases.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($cases->hasPages())<div class="card-footer">{{ $cases->links() }}</div>@endif
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Stock counts</h5><p class="fs-12 text-muted mb-0">Last count: @foreach (SC::ITEMS as $k => $l){{ strtolower(explode(' ', $l)[0]) }} {{ isset($sm['last_counts'][$k]) ? $sm['last_counts'][$k]->format('j M') : 'never' }}{{ $loop->last ? '' : ' · ' }}@endforeach</p></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Date</th><th>Counted</th><th class="text-end">Records</th><th class="text-end">Counted</th><th class="text-end">Difference</th><th>By</th></tr></thead>
                        <tbody>
                            @forelse ($counts as $c)
                                <tr class="{{ $c->difference < 0 ? 'table-danger' : '' }}"><td class="text-nowrap">{{ $c->counted_on->format('j M') }}</td><td>{{ $c->item_name }}@if ($c->explanation)<div class="fs-11 text-muted">{{ $c->explanation }}</div>@endif</td>
                                    <td class="text-end">{{ $q($c->expected) }}</td><td class="text-end">{{ $q($c->counted) }}</td>
                                    <td class="text-end fw-medium">{{ abs($c->difference) < 0.0005 ? '✓' : ($c->difference > 0 ? '+' : '') . $q($c->difference) . ' ' . $c->unit }}@if ($c->value_difference < 0)<div class="fs-11">₦{{ number_format(-$c->value_difference) }}</div>@endif @if ($c->loss)<div class="fs-11"><a href="{{ route('losses.show', $c->loss) }}">{{ $c->loss->number }}</a></div>@endif</td>
                                    <td class="fs-12">{{ $c->counted_by }}{{ $c->witness ? ' / ' . $c->witness : '' }}</td></tr>
                            @empty
                                <tr><td colspan="6" class="text-muted text-center">No counts yet. Count the egg store daily and feed and store items weekly.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-6"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">This year by kind</h5></div>
                    <ul class="list-group list-group-flush fs-13">@forelse ($sm['by_kind'] as $k => $r)<li class="list-group-item d-flex justify-content-between"><span>{{ LE::KINDS[$k] ?? $k }} ({{ $r['count'] }})</span><span>₦{{ number_format($r['value']) }}</span></li>@empty<li class="list-group-item text-muted">None.</li>@endforelse</ul></div></div>
                <div class="col-md-6"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">Where it happens</h5></div>
                    <ul class="list-group list-group-flush fs-13">@forelse ($sm['by_place'] as $r)<li class="list-group-item d-flex justify-content-between"><span>{{ $r['land']?->name }}</span><span>{{ $r['count'] }} case(s) · ₦{{ number_format($r['value']) }}</span></li>@empty<li class="list-group-item text-muted">Record the place on each case to see patterns.</li>@endforelse</ul></div></div>
            </div>
        </div>

        <div class="col-xl-5">
            @can('Record losses')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Count stock</h5><p class="fs-12 text-muted mb-0">Count first, then see the records: don't look at the figure before counting.</p></div>
                    <form method="POST" action="{{ route('losses.counts.store') }}" class="card-body row g-2" id="countForm">@csrf
                        <div class="col-7"><label class="form-label">What</label><select name="item_type" class="form-select form-select-sm" id="cType">@foreach (SC::ITEMS as $k => $l)<option value="{{ $k }}" @selected(old('item_type') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-5"><label class="form-label">Date</label><input type="date" name="counted_on" value="{{ old('counted_on', $today) }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-12 cnt-birds"><select name="flock_id" class="form-select form-select-sm" disabled>@foreach ($flocks as $f)<option value="{{ $f->id }}">{{ $f->display_name }}</option>@endforeach</select></div>
                        <div class="col-12 cnt-produce"><select name="produce_lot_id" class="form-select form-select-sm" disabled>@foreach ($lots as $l)<option value="{{ $l->id }}">{{ $l->lot_code }} · {{ $l->product->name }}{{ $l->grade ? ' ' . $l->grade : '' }}</option>@endforeach</select></div>
                        <div class="col-12 cnt-store"><select name="store_item_id" class="form-select form-select-sm" disabled>@foreach ($storeItems as $i)<option value="{{ $i->id }}">{{ $i->name }} ({{ $i->unit }})</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label">Counted</label><input type="number" step="any" min="0" name="counted" value="{{ old('counted') }}" class="form-control form-control-sm" required></div>
                        <div class="col-6 align-self-end"><button type="button" class="btn btn-sm btn-light w-100" id="cShow">Show the records</button></div>
                        <div class="col-12 fs-13" id="cExpected"></div>
                        <div class="col-6"><input name="counted_by" value="{{ old('counted_by') }}" class="form-control form-control-sm" placeholder="Counted by" required></div>
                        <div class="col-6"><input name="witness" value="{{ old('witness') }}" class="form-control form-control-sm" placeholder="Witness"></div>
                        <div class="col-12"><input name="explanation" value="{{ old('explanation') }}" class="form-control form-control-sm" placeholder="Explanation for any difference"></div>
                        <div class="col-12"><label class="form-check fs-12"><input type="checkbox" name="not_a_loss" value="1" class="form-check-input"> Difference is not a loss (records were wrong); don't open a loss case</label></div>
                        <div class="col-12 fs-11 text-muted cnt-eggs">Eggs and birds are taken off that day's daily record, so enter the day's record first.</div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">Save count</button></div>
                    </form>
                </div>

                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Record a loss</h5></div>
                    <form method="POST" action="{{ route('losses.store') }}" class="card-body row g-2" id="lossForm">@csrf
                        <div class="col-6"><label class="form-label">What was lost</label><select name="item_type" class="form-select form-select-sm" id="lType">@foreach (LE::ITEMS as $k => $l)<option value="{{ $k }}" @selected(old('item_type') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label">How</label><select name="kind" class="form-select form-select-sm">@foreach (LE::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label">Found on</label><input type="date" name="found_on" value="{{ old('found_on', $today) }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label">Happened on (if known)</label><input type="date" name="occurred_on" value="{{ old('occurred_on') }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-12 los-eggs los-birds"><select name="flock_id" class="form-select form-select-sm" disabled><option value="">Flock…</option>@foreach ($flocks as $f)<option value="{{ $f->id }}">{{ $f->display_name }}</option>@endforeach</select></div>
                        <div class="col-12 los-feed"><select name="feed_type_id" class="form-select form-select-sm" disabled><option value="">Feed…</option>@foreach ($feedTypes as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
                        <div class="col-12 los-produce"><select name="produce_lot_id" class="form-select form-select-sm" disabled>@foreach ($lots as $l)<option value="{{ $l->id }}">{{ $l->lot_code }} · {{ $l->product->name }}{{ $l->grade ? ' ' . $l->grade : '' }}</option>@endforeach</select></div>
                        <div class="col-12 los-store"><select name="store_item_id" class="form-select form-select-sm" disabled>@foreach ($storeItems as $i)<option value="{{ $i->id }}">{{ $i->name }} ({{ $i->unit }})</option>@endforeach</select></div>
                        <div class="col-12 los-equipment"><select name="equipment_id" class="form-select form-select-sm" disabled><option value="">From the equipment register… (or type below)</option>@foreach ($equipmentList as $e)<option value="{{ $e->id }}">{{ $e->label() }}</option>@endforeach</select></div>
                        <div class="col-12 los-equipment los-other"><input name="item_name" class="form-control form-control-sm" placeholder="Item, e.g. knapsack sprayer, generator battery" disabled></div>
                        <div class="col-4"><input type="number" step="any" min="0" name="quantity" value="{{ old('quantity') }}" class="form-control form-control-sm" placeholder="Quantity" required></div>
                        <div class="col-3 los-equipment los-other"><input name="unit" class="form-control form-control-sm" placeholder="Unit" disabled></div>
                        <div class="col-5 los-noncash"><input type="number" step="any" min="0" name="unit_value" class="form-control form-control-sm" placeholder="₦ each (blank = usual price)"></div>
                        <div class="col-12"><select name="land_unit_id" class="form-select form-select-sm"><option value="">Where…</option>@foreach ($lands as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>
                        <div class="col-12"><textarea name="description" rows="2" class="form-control form-control-sm" placeholder="What happened">{{ old('description') }}</textarea></div>
                        <div class="col-12"><input name="suspected" value="{{ old('suspected') }}" class="form-control form-control-sm" placeholder="Suspected cause or person (keep it factual)"></div>
                        <div class="col-6"><label class="form-check fs-12 mt-1"><input type="checkbox" name="reported_to_police" value="1" class="form-check-input"> reported to police</label></div>
                        <div class="col-6"><input name="police_reference" class="form-control form-control-sm" placeholder="Police / report no."></div>
                        <div class="col-12"><input name="found_by" class="form-control form-control-sm" placeholder="Found by"></div>
                        <div class="col-12 los-stock"><label class="form-check fs-12"><input type="checkbox" name="adjust_stock" value="1" class="form-check-input" checked> Take it off the records now (eggs and birds: from that day's daily record; equipment: marked stolen or written off)</label></div>
                        <div class="col-12 los-cash fs-11 text-muted">A cash loss is added to Expenses.</div>
                        <div class="col-12"><button class="btn btn-sm btn-danger">Record loss</button></div>
                    </form>
                </div>
            @endcan

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Eggs on the records</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @foreach ($eggBook as $b)<li class="list-group-item d-flex justify-content-between"><span>{{ $b['flock']->display_name }}</span><span>{{ number_format($b['stock']) }} eggs <span class="text-muted">({{ \App\Support\Eggs::format($b['stock']) }}{{ $b['last'] ? ', ' . \Carbon\Carbon::parse($b['last'])->format('j M') : '' }})</span></span></li>@endforeach
                    <li class="list-group-item d-flex justify-content-between fw-medium"><span>Total</span><span>{{ number_format($eggBook->sum('stock')) }} eggs</span></li>
                </ul>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
<script>
(function () {
    const show = (form, prefix, val) => document.querySelectorAll('#' + form + ' [class*="' + prefix + '"]').forEach(el => {
        const on = el.classList.contains(prefix + val);
        el.classList.toggle('d-none', !on);
        el.querySelectorAll('select,input').forEach(i => i.disabled = !on);
    });
    const ct = document.getElementById('cType');
    if (ct) {
        const sync = () => { show('countForm', 'cnt-', ct.value); document.getElementById('cExpected').textContent = ''; };
        ct.addEventListener('change', sync); sync();
        document.querySelectorAll('#countForm select').forEach(s => s.addEventListener('change', () => document.getElementById('cExpected').textContent = ''));
        document.getElementById('cShow').addEventListener('click', async () => {
            const f = new FormData(document.getElementById('countForm')), p = new URLSearchParams();
            ['item_type', 'flock_id', 'produce_lot_id', 'store_item_id'].forEach(k => f.get(k) && p.set(k, f.get(k)));
            const r = await fetch(@json(route('losses.expected')) + '?' + p, {headers: {Accept: 'application/json'}});
            const j = await r.json(), counted = parseFloat(f.get('counted'));
            let t = 'Records: ' + Number(j.qty).toLocaleString() + ' ' + j.unit;
            if (!isNaN(counted)) { const d = counted - j.qty; t += ' · difference ' + (d > 0 ? '+' : '') + d.toLocaleString() + ' ' + j.unit + (d < 0 ? ' (about ₦' + Math.round(-d * j.value).toLocaleString() + ')' : ''); }
            document.getElementById('cExpected').textContent = t;
        });
    }
    const lt = document.getElementById('lType');
    if (lt) {
        const sync = () => {
            show('lossForm', 'los-', lt.value);
            const stock = ['eggs', 'birds', 'feed', 'produce', 'store', 'equipment'].includes(lt.value);
            document.querySelectorAll('#lossForm .los-stock').forEach(e => { e.classList.toggle('d-none', !stock); e.querySelectorAll('input').forEach(i => i.disabled = !stock); });
            document.querySelectorAll('#lossForm .los-noncash').forEach(e => { e.classList.toggle('d-none', lt.value === 'cash'); e.querySelectorAll('input').forEach(i => i.disabled = lt.value === 'cash'); });
            document.querySelectorAll('#lossForm .los-cash').forEach(e => e.classList.toggle('d-none', lt.value !== 'cash'));
        };
        lt.addEventListener('change', sync); sync();
    }
})();
</script>
@endpush
