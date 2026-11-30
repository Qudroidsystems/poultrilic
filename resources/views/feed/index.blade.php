@extends('layouts.master')
@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                        <h4 class="mb-sm-0">Feed Stock</h4>
                        <div class="page-title-right">
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="javascript:void(0);">Finance</a></li>
                                <li class="breadcrumb-item active">Feed Stock</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>

            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if (! $stock['tracking'])
                <div class="alert alert-info">
                    Feed tracking starts with your first entry. Add what is on the farm now as <strong>opening stock</strong>
                    (leave the cost per bag at 0), then add each purchase as you buy. Daily feeding from the daily entries
                    is deducted automatically from the date of the first entry.
                </div>
            @elseif ($stock['needs_reorder'])
                <div class="alert alert-danger">
                    <strong>Time to reorder feed.</strong>
                    @if ($stock['on_hand'] <= 0)
                        Recorded stock has run out.
                    @else
                        About {{ $stock['days_remaining'] }} days left (reorder warning is {{ $stock['reorder_days'] }} days).
                    @endif
                </div>
            @endif

            <div class="row">
                <div class="col-md-3">
                    <div class="card"><div class="card-body">
                        <p class="text-muted mb-1">Feed on hand</p>
                        <h3 class="mb-0">{{ number_format($stock['on_hand'], 1) }} <small class="text-muted fs-6">bags</small></h3>
                    </div></div>
                </div>
                <div class="col-md-3">
                    <div class="card"><div class="card-body">
                        <p class="text-muted mb-1">Days remaining</p>
                        <h3 class="mb-0">{{ $stock['days_remaining'] !== null ? $stock['days_remaining'] : '—' }}</h3>
                        @if ($stock['run_out_date'])
                            <small class="text-muted">runs out around {{ $stock['run_out_date'] }}</small>
                        @endif
                    </div></div>
                </div>
                <div class="col-md-3">
                    <div class="card"><div class="card-body">
                        <p class="text-muted mb-1">Average daily use</p>
                        <h3 class="mb-0">{{ number_format($stock['avg_daily_use'], 1) }} <small class="text-muted fs-6">bags/day</small></h3>
                        <small class="text-muted">last {{ \App\Services\FeedStockService::USAGE_WINDOW_DAYS }} days with entries</small>
                    </div></div>
                </div>
                <div class="col-md-3">
                    <div class="card"><div class="card-body">
                        <p class="text-muted mb-1">Bought / fed (since {{ $stock['since'] ?? '—' }})</p>
                        <h3 class="mb-0">{{ number_format($stock['purchased'], 1) }} / {{ number_format($stock['consumed'], 1) }}</h3>
                        <small class="text-muted">bags</small>
                    </div></div>
                </div>
            </div>

            @php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
            <div class="d-flex flex-wrap gap-2 mb-3">
                <a href="{{ route('feed.setup') }}" class="btn btn-sm btn-soft-primary"><i class="ri-flask-line"></i> Feed types, ingredients &amp; own-mix formulas</a>
            </div>
            <div class="row">
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Stock by feed</h5><p class="text-muted fs-12 mb-0">Bought and own-mixed bags, less daily feeding of the flocks on each feed.</p></div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 fs-13">
                                <thead class="table-light"><tr><th>Feed</th><th class="text-end">In</th><th class="text-end">Fed</th><th class="text-end">On hand</th><th class="text-end">Cost / bag</th></tr></thead>
                                <tbody>
                                    @forelse ($byType as $b)
                                        <tr class="{{ $b['on_hand'] < 0 ? 'table-danger' : '' }}"><td>{{ $b['type']?->name ?? 'Feed type not given' }}</td><td class="text-end">{{ $q($b['in']) }}</td><td class="text-end">{{ $q($b['used']) }}</td>
                                            <td class="text-end fw-medium">{{ $q($b['on_hand']) }}</td><td class="text-end">₦{{ number_format($b['cost_per_bag']) }}</td></tr>
                                    @empty
                                        <tr><td colspan="5" class="text-muted text-center">No feed recorded yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if ($byType->contains(fn ($b) => $b['on_hand'] < 0))<div class="card-footer fs-12 text-danger">A feed below zero means flocks were set on it before its stock was entered, or a purchase is missing its feed type.</div>@endif
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">What each flock is eating</h5><p class="text-muted fs-12 mb-0">Set the feed when a flock changes ration (chick → grower → layer); its daily feeding is then counted against that feed.</p></div>
                        <ul class="list-group list-group-flush fs-13">
                            @forelse ($rations as $r)
                                <li class="list-group-item">
                                    <div class="d-flex justify-content-between"><a href="{{ route('feed.efficiency', $r['flock']) }}">{{ $r['flock']->display_name }}</a>
                                        <span>{{ $r['type']?->name ?? 'not set' }}{{ $r['since'] ? ' since ' . \Carbon\Carbon::parse($r['since'])->format('j M') : '' }} · <a href="{{ route('feed.efficiency', $r['flock']) }}">efficiency</a></span></div>
                                    @can('Update feed')
                                        @if ($types->isNotEmpty())
                                            <form method="POST" action="{{ route('feed.ration', $r['flock']) }}" class="d-flex gap-1 mt-1">@csrf
                                                <select name="feed_type_id" class="form-select form-select-sm">@foreach ($types as $t)<option value="{{ $t->id }}" @selected($r['type']?->id === $t->id)>{{ $t->name }}</option>@endforeach</select>
                                                <input type="date" name="from_date" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm" style="max-width:150px">
                                                <button class="btn btn-sm btn-light text-nowrap">Change feed</button></form>
                                        @endif
                                    @endcan
                                </li>
                            @empty
                                <li class="list-group-item text-muted">No active flocks.</li>
                            @endforelse
                        </ul>
                        @if ($types->isEmpty())<div class="card-footer fs-12">Add feed types first on the <a href="{{ route('feed.setup') }}">feed setup</a> page.</div>@endif
                    </div>
                    @if ($mixings->isNotEmpty())
                        <div class="card">
                            <div class="card-header"><h5 class="card-title mb-0">Own-mixed batches</h5></div>
                            <ul class="list-group list-group-flush fs-13">@foreach ($mixings as $m)<li class="list-group-item d-flex justify-content-between"><a href="{{ route('feed.mixing', $m) }}">{{ $m->number }} · {{ $m->mixed_on->format('j M') }}</a><span>{{ $q($m->bags) }} bags {{ $m->feedType->name }} · ₦{{ number_format($m->cost_per_bag) }}/bag</span></li>@endforeach</ul>
                        </div>
                    @endif
                </div>
            </div>

            <div class="row">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Purchases</h5>
                            @can('Create feed')
                                <button type="button" class="btn btn-success btn-sm" id="add-feed-btn">Add purchase / opening stock</button>
                            @endcan
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-nowrap align-middle mb-0">
                                    <thead class="table-active">
                                        <tr>
                                            <th>Date</th>
                                            <th class="text-end">Bags</th>
                                            <th class="text-end">Cost / bag (₦)</th>
                                            <th class="text-end">Total (₦)</th>
                                            <th>Vendor · feed</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($purchases as $p)
                                            <tr>
                                                <td>{{ $p->purchase_date->format('Y-m-d') }}</td>
                                                <td class="text-end">{{ rtrim(rtrim(number_format($p->bags, 2, '.', ''), '0'), '.') }}</td>
                                                <td class="text-end">{{ $p->is_opening_stock ? 'Opening stock' : number_format($p->cost_per_bag, 2) }}</td>
                                                <td class="text-end">{{ $p->is_opening_stock ? '—' : number_format($p->total_cost, 2) }}</td>
                                                <td>{{ $p->vendor }}@if ($p->feedType)<div class="fs-11 text-muted">{{ $p->feedType->name }}</div>@endif @if ($p->goods_receipt_line_id)<div class="fs-11 text-muted">via purchase order</div>@endif</td>
                                                <td class="text-end">
                                                    @if (! $p->goods_receipt_line_id) @can('Update feed')
                                                        <button type="button" class="btn btn-sm btn-subtle-primary edit-feed-btn"
                                                            data-url="{{ route('feed.update', $p) }}"
                                                            data-feed="{{ json_encode([
                                                                'purchase_date' => $p->purchase_date->format('Y-m-d'),
                                                                'bags' => rtrim(rtrim(number_format($p->bags, 2, '.', ''), '0'), '.'),
                                                                'cost_per_bag' => (string) $p->cost_per_bag,
                                                                'vendor' => $p->vendor,
                                                                'notes' => $p->notes,
                                                                'feed_type_id' => $p->feed_type_id,
                                                            ]) }}">Edit</button>
                                                    @endcan
                                                    @can('Delete feed')
                                                        <form method="POST" action="{{ route('feed.destroy', $p) }}" class="d-inline"
                                                              onsubmit="return confirm('Delete this purchase? Its feed expense is removed too.');">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="btn btn-sm btn-subtle-danger">Delete</button>
                                                        </form>
                                                    @endcan @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="6" class="text-center text-muted py-4">No feed purchases yet.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            <div class="mt-3">{{ $purchases->links() }}</div>
                            <p class="text-muted small mt-3 mb-0">Each purchase with a cost also appears as a Feed expense on the Expenses page. Editing or deleting it here updates that expense.</p>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Feed used, last 14 days</h5></div>
                        <div class="card-body">
                            <table class="table table-sm mb-0">
                                <thead><tr><th>Date</th><th class="text-end">Bags</th></tr></thead>
                                <tbody>
                                    @forelse ($usage as $row)
                                        <tr><td>{{ \Illuminate\Support\Carbon::parse($row->entry_date)->format('Y-m-d') }}</td><td class="text-end">{{ number_format($row->bags, 2) }}</td></tr>
                                    @empty
                                        <tr><td colspan="2" class="text-muted text-center">No daily entries in this period.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="feedModal" tabindex="-1" aria-labelledby="feedModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('feed.store') }}" id="feed-form" class="modal-content" autocomplete="off">
            @csrf
            <input type="hidden" name="_method" value="POST" id="feed-method">
            <div class="modal-header">
                <h5 class="modal-title" id="feedModalLabel">Add feed purchase</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="purchase_date" class="form-label">Date</label>
                    <input type="date" class="form-control" id="purchase_date" name="purchase_date" max="{{ \App\Services\DiaryRecorder::today() }}" required>
                </div>
                @if ($types->isNotEmpty())
                    <div class="mb-3">
                        <label for="feed_type_id" class="form-label">Feed</label>
                        <select class="form-select" id="feed_type_id" name="feed_type_id"><option value="">—</option>@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
                    </div>
                @endif
                <div class="mb-3">
                    <label for="bags" class="form-label">Bags</label>
                    <input type="number" step="0.01" min="0.01" class="form-control" id="bags" name="bags" required>
                </div>
                <div class="mb-3">
                    <label for="cost_per_bag" class="form-label">Cost per bag (₦)</label>
                    <input type="number" step="0.01" min="0" class="form-control" id="cost_per_bag" name="cost_per_bag" placeholder="0 = opening stock already on the farm">
                    <div class="form-text">Total: <strong id="feed-total">₦0.00</strong></div>
                </div>
                <div class="mb-3">
                    <label for="vendor" class="form-label">Vendor</label>
                    <input type="text" class="form-control" id="vendor" name="vendor" maxlength="255">
                </div>
                <div class="mb-3">
                    <label for="notes" class="form-label">Notes</label>
                    <input type="text" class="form-control" id="notes" name="notes" maxlength="255">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('feedModal');
    const form = document.getElementById('feed-form');
    const method = document.getElementById('feed-method');
    const title = document.getElementById('feedModalLabel');
    const total = document.getElementById('feed-total');
    const storeUrl = @json(route('feed.store'));
    const fields = ['purchase_date', 'bags', 'cost_per_bag', 'vendor', 'notes'].concat(form.elements['feed_type_id'] ? ['feed_type_id'] : []);

    function updateTotal() {
        const v = (parseFloat(form.elements['bags'].value) || 0) * (parseFloat(form.elements['cost_per_bag'].value) || 0);
        total.textContent = '₦' + v.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }
    ['bags', 'cost_per_bag'].forEach(f => form.elements[f].addEventListener('input', updateTotal));

    function open(url, httpMethod, heading, values) {
        form.action = url;
        method.value = httpMethod;
        title.textContent = heading;
        fields.forEach(f => { form.elements[f].value = (values && values[f] != null) ? values[f] : ''; });
        if (!values) { form.elements['purchase_date'].value = @json(\App\Services\DiaryRecorder::today()); }
        updateTotal();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    const addBtn = document.getElementById('add-feed-btn');
    if (addBtn) addBtn.addEventListener('click', () => open(storeUrl, 'POST', 'Add feed purchase', null));

    document.querySelectorAll('.edit-feed-btn').forEach(btn => {
        btn.addEventListener('click', () => open(btn.dataset.url, 'PUT', 'Edit feed purchase', JSON.parse(btn.dataset.feed)));
    });
});
</script>
@endsection
