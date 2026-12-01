@extends('layouts.page')
@php
    use App\Models\LossEvent as LE;
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $l = $loss;
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-spy-line', 'title' => $l->number . ' · ' . $l->label(),
        'subtitle' => (LE::KINDS[$l->kind] ?? $l->kind) . ' · found ' . $l->found_on->format('l j M Y') . ($l->occurred_on ? ' · happened ' . $l->occurred_on->format('j M') : ''),
        'crumbs' => ['Losses' => route('losses.index'), $l->number => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <table class="table mb-0 fs-13">
                    <tr><th class="w-25">Lost</th><td>{{ $l->item_type === 'cash' ? '₦' . number_format($l->quantity, 2) . ' cash' : $q($l->quantity) . ' ' . $l->unit . ' of ' . $l->label() }}{{ $l->flock ? ' · ' . $l->flock->display_name : '' }}{{ $l->lot ? ' · lot ' . $l->lot->lot_code : '' }}{{ $l->feedType ? ' · ' . $l->feedType->name : '' }}@if ($l->equipment) · <a href="{{ route('equipment.show', $l->equipment) }}">equipment record</a>@endif</td></tr>
                    <tr><th>Value</th><td>₦{{ number_format($l->value, 2) }} <span class="text-muted">({{ $l->item_type === 'cash' ? 'cash' : '₦' . number_format($l->unit_value, 2) . ' each' }})</span>
                        @if ($l->recovered_value > 0)<div>Recovered: {{ $q($l->recovered_quantity) }} {{ $l->unit }}, ₦{{ number_format($l->recovered_value, 2) }} → net loss <strong>₦{{ number_format($l->netValue(), 2) }}</strong></div>@endif</td></tr>
                    <tr><th>Where</th><td>{{ $l->land?->name ?? '—' }}</td></tr>
                    <tr><th>What happened</th><td>{{ $l->description ?: '—' }}</td></tr>
                    <tr><th>Suspected</th><td>{{ $l->suspected ?: '—' }}</td></tr>
                    <tr><th>Police</th><td>{{ $l->reported_to_police ? 'Reported' . ($l->police_reference ? ' · ref ' . $l->police_reference : '') : 'Not reported' }}</td></tr>
                    <tr><th>Records</th><td>@if ($l->stock_adjusted)Taken off the records{{ $l->expense ? ' · expense ₦' . number_format($l->expense->amount, 2) : '' }}.@else Not taken off the records{{ in_array($l->item_type, ['equipment', 'other']) ? ' (value recorded only)' : '' }}.@endif
                        @if ($l->stockCount)<div>From the stock count of {{ $l->stockCount->counted_on->format('j M') }}: records {{ $q($l->stockCount->expected) }}, counted {{ $q($l->stockCount->counted) }} ({{ $l->stockCount->counted_by }}{{ $l->stockCount->witness ? ', witness ' . $l->stockCount->witness : '' }}).</div>@endif</td></tr>
                    <tr><th>Found by</th><td>{{ $l->found_by ?: '—' }} · recorded by {{ $l->recorder?->name }}</td></tr>
                    <tr><th>Action taken</th><td>{{ $l->action_taken ?: '—' }}</td></tr>
                    <tr><th>Status</th><td><span class="badge bg-{{ $l->status === 'open' ? 'warning' : 'secondary' }}">{{ $l->status }}</span>{{ $l->closed_on ? ' · closed ' . $l->closed_on->format('j M Y') : '' }}</td></tr>
                </table>
            </div>
        </div>
        <div class="col-xl-5">
            @can('Manage losses')
                @if ($l->status === 'open')
                    <div class="card">
                        <div class="card-header"><h5 class="card-title mb-0">Close the case</h5></div>
                        <form method="POST" action="{{ route('losses.close', $l) }}" class="card-body row g-2">@csrf
                            <div class="col-12"><textarea name="action_taken" rows="3" class="form-control form-control-sm" placeholder="What was done (repairs, staff talk, lock changed, police outcome)" required>{{ $l->action_taken }}</textarea></div>
                            <div class="col-6"><input type="number" step="any" min="0" max="{{ $l->quantity }}" name="recovered_quantity" class="form-control form-control-sm" placeholder="Recovered ({{ $l->unit }})"></div>
                            <div class="col-6"><input type="number" step="any" min="0" name="recovered_value" class="form-control form-control-sm" placeholder="or recovered ₦"></div>
                            <div class="col-12"><button class="btn btn-sm btn-primary">Close case</button></div>
                        </form>
                    </div>
                @else
                    <form method="POST" action="{{ route('losses.reopen', $l) }}">@csrf<button class="btn btn-sm btn-light">Reopen case</button></form>
                @endif
            @endcan
        </div>
    </div>
@endsection
