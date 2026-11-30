@extends('layouts.page')
@php use App\Models\ProduceMovement as PM; $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); $u = $lot->product->unit; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-archive-line', 'title' => 'Lot ' . $lot->lot_code,
        'subtitle' => $lot->product->name . ($lot->grade ? ' · grade ' . $lot->grade : '') . ' · ' . $lot->sourceLabel(),
        'crumbs' => ['Produce register' => route('produce.index'), $lot->lot_code => null],
        'actions' => '<a href="' . route('produce.labels', ['lots' => [$lot->id]]) . '" target="_blank" class="btn btn-sm btn-light"><i class="ri-qr-code-line"></i> Label</a> <a href="' . $lot->traceUrl() . '" target="_blank" class="btn btn-sm btn-light"><i class="ri-external-link-line"></i> Buyer page</a>'])

    @if ($lot->recalled)<div class="alert alert-danger"><i class="ri-alarm-warning-line"></i> This lot is recalled. It cannot be sold, and the buyer page shows a warning.</div>@endif
    @if ($lot->on_hold)
        <div class="alert alert-danger"><i class="ri-lock-line"></i> <strong>On hold – cannot be sold or sent out.</strong> {{ $lot->hold_reason }}
            @can('Release held produce')
                <form method="POST" action="{{ route('produce.release', $lot) }}" class="d-flex gap-1 mt-2">@csrf<input name="release_note" class="form-control form-control-sm" placeholder="Why it is safe now, e.g. residue test passed (lab and report no.)" required><button class="btn btn-sm btn-light text-nowrap">Release for sale</button></form>
                <div class="fs-12 mt-1">If it is not safe, record it as spoiled/destroyed below.</div>
            @endcan
        </div>
    @elseif ($lot->hold_released_at)
        <div class="alert alert-light fs-13"><i class="ri-lock-unlock-line"></i> Was on hold; released {{ $lot->hold_released_at->timezone(config('poultrilic.timezone'))->format('j M Y') }}{{ $lot->hold_released_by ? ' by ' . \App\Models\User::find($lot->hold_released_by)?->name : '' }}: {{ $lot->release_note }}</div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'In store', 'value' => $q($lot->on_hand) . ' ' . $u, 'sub' => 'of ' . $q($lot->quantity) . ' ' . $u . ' produced' . (($r = $lot->reserved()) > 0 ? '<br><span class="text-warning">' . $q($r) . ' ' . $u . ' reserved for orders</span>' : ''), 'icon' => 'ri-archive-line', 'tone' => 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Produced', 'value' => $lot->produced_on->format('j M Y'), 'sub' => $lot->ageDays() . ' days ago', 'icon' => 'ri-calendar-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Use by', 'value' => $lot->best_before?->format('j M Y') ?? '—', 'sub' => $lot->best_before ? ($lot->best_before->isPast() ? 'past its shelf life' : $lot->best_before->diffInDays(now()) . ' days left') : 'no shelf life set', 'icon' => 'ri-time-line', 'tone' => 'warning'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Sold', 'value' => $q(abs($lot->movements->where('type', 'sold')->sum('quantity'))) . ' ' . $u, 'sub' => '₦' . number_format($lot->movements->where('type', 'sold')->sum('amount')), 'icon' => 'ri-money-dollar-circle-line', 'tone' => 'info'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Movements</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Date</th><th>Movement</th><th class="text-end">Quantity</th><th>Buyer / reason</th><th class="text-end">Amount</th><th>By</th></tr></thead>
                        <tbody>
                            @php $bal = 0; @endphp
                            @foreach ($lot->movements as $m)
                                @php $bal += $m->quantity; @endphp
                                <tr><td>{{ $m->moved_on->format('j M Y') }}</td><td>{{ $m->typeLabel() }}</td>
                                    <td class="text-end {{ $m->quantity < 0 ? 'text-danger' : 'text-success' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ $q($m->quantity) }}<div class="text-muted fs-11">left {{ $q($bal) }}</div></td>
                                    <td class="fs-13">{{ $m->customer?->name }}@if ($m->order_id) · <a href="{{ route('orders.show', $m->order_id) }}">{{ $m->reference }}</a>@else{{ $m->reference ? ' · ' . $m->reference : '' }}@endif{{ $m->reason ? ' · ' . $m->reason : '' }}</td>
                                    <td class="text-end">{{ $m->amount !== null ? '₦' . number_format($m->amount, 2) : '' }}{!! $m->unit_price !== null ? '<div class="text-muted fs-11">₦' . number_format($m->unit_price, 2) . '/' . e($u) . '</div>' : '' !!}</td>
                                    <td class="fs-13">{{ $m->user?->name }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            @can('Move produce')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Record a movement</h5></div>
                    <form method="POST" action="{{ route('produce.move', $lot) }}" class="card-body row g-2">@csrf
                        <div class="col-6"><label class="form-label">Movement</label><select name="type" id="mvType" class="form-select">@foreach (PM::TYPES as $k => [$label])@if ($k !== 'harvested')<option value="{{ $k }}" @selected(old('type') === $k)>{{ $label }}</option>@endif @endforeach</select></div>
                        <div class="col-6"><label class="form-label">Date</label><input type="date" name="moved_on" class="form-control" value="{{ old('moved_on', \App\Services\DiaryRecorder::today()) }}" max="{{ \App\Services\DiaryRecorder::today() }}"></div>
                        <div class="col-6"><label class="form-label" id="qtyLabel">Quantity ({{ $u }})</label><input type="number" step="any" min="0" name="quantity" class="form-control" value="{{ old('quantity') }}" required></div>
                        <div class="col-6"><label class="form-label">Price per {{ $u }} (₦)</label><input type="number" step="any" min="0" name="unit_price" class="form-control" value="{{ old('unit_price', $lot->product->default_price) }}"></div>
                        <div class="col-6"><label class="form-label">Buyer</label><select name="customer_id" class="form-select"><option value="">—</option>@foreach ($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label">Reference</label><input name="reference" class="form-control" placeholder="Receipt / invoice no."></div>
                        <div class="col-12"><label class="form-label">Reason / notes</label><input name="reason" class="form-control" placeholder="Required for spoilage, theft and adjustments"></div>
                        <div class="col-12 fs-12 text-muted">For a stock count adjustment, enter the quantity you counted; the difference is recorded.</div>
                        <div class="col-12"><button class="btn btn-success btn-sm">Save</button></div>
                    </form>
                    @can('Release held produce')@unless ($lot->on_hold)
                        <form method="POST" action="{{ route('produce.hold', $lot) }}" class="card-footer d-flex gap-1">@csrf<input name="hold_reason" class="form-control form-control-sm" placeholder="Reason, e.g. complaint, test pending" required><button class="btn btn-sm btn-soft-warning text-nowrap">Put on hold</button></form>
                    @endunless @endcan
                    <div class="card-footer"><form method="POST" action="{{ route('produce.recall', $lot) }}" onsubmit="return confirm('{{ $lot->recalled ? 'Lift the recall?' : 'Recall this lot? It cannot be sold and the buyer page will show a warning.' }}')">@csrf<button class="btn btn-sm {{ $lot->recalled ? 'btn-light' : 'btn-soft-danger' }}">{{ $lot->recalled ? 'Lift recall' : 'Recall this lot' }}</button></form></div>
                </div>
            @endcan
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Where it came from</h5></div>
                <div class="card-body fs-13">
                    @if ($lot->season)<div>Season: <a href="{{ route('crops.seasons.show', $lot->season) }}">{{ $lot->season->name }}</a></div>@endif
                    @if ($lot->plot)<div>Plot: {{ $lot->plot->label }} · {{ $lot->plot->variety?->name }}</div>@endif
                    @if ($lot->flock)<div>Flock: {{ $lot->flock->name }}</div>@endif
                    <div>Stored in: {{ $lot->storage?->name ?? '—' }}</div>
                    @if ($lot->notes)<div class="text-muted mt-1">{{ $lot->notes }}</div>@endif
                </div>
            </div>
        </div>
    </div>
@endsection
