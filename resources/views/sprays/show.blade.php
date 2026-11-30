@extends('layouts.page')
@php use App\Models\SprayApplication; $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-drop-line', 'title' => $spray->number . ' · ' . $spray->item->name,
        'subtitle' => $spray->season->name . ' · ' . $spray->applied_on->format('l j M Y') . ($spray->start_time ? ' · ' . substr($spray->start_time, 0, 5) . ($spray->end_time ? '–' . substr($spray->end_time, 0, 5) : '') : ''),
        'crumbs' => ['Spray register' => route('sprays.index'), $spray->number => null],
        'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>',
        'pills' => array_filter([$spray->phiActive($today) ? '<span class="text-warning">no harvest before ' . $spray->harvest_allowed_from->format('D j M') . '</span>' : 'waiting period over',
            $spray->reentry_after && $spray->reentry_after->isFuture() ? 'keep out until ' . $spray->reentry_after->timezone(config('poultrilic.timezone'))->format('j M H:i') : null])])

    @if ($spray->flags)
        <div class="alert alert-warning fs-13"><strong>Flagged:</strong> {{ collect($spray->flags)->map(fn ($f) => SprayApplication::FLAGS[$f] ?? $f)->implode('; ') }}.</div>
    @endif
    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card"><div class="card-body">
                <table class="table table-sm mb-0 fs-14">
                    <tr><th style="width:38%">Product</th><td>{{ $spray->item->name }}@if ($spray->item->active_ingredient)<div class="fs-12 text-muted">{{ $spray->item->active_ingredient }}</div>@endif</td></tr>
                    <tr><th>Against</th><td>{{ $spray->target }}</td></tr>
                    <tr><th>Plots</th><td>{{ $spray->plots->map(fn ($p) => $p->label . ($p->variety ? ' (' . $p->variety->name . ')' : ''))->implode(', ') }}</td></tr>
                    <tr><th>Area</th><td>{{ \App\Support\Area::summary($spray->area_m2) }}</td></tr>
                    <tr><th>Product used</th><td>{{ $q($spray->product_quantity) }} {{ $spray->item->unit }} in {{ $spray->water_litres ? $q($spray->water_litres) . ' L of water' : 'water not recorded' }} · {{ SprayApplication::METHODS[$spray->method] ?? $spray->method }}</td></tr>
                    <tr><th>Rate</th><td>{{ $q($spray->rate_per_ha) }} {{ $spray->item->unit }}/ha @if ($spray->label_rate_per_ha)<span class="text-muted">(label {{ $q($spray->label_rate_per_ha) }}/ha, {{ round($spray->rate_per_ha / $spray->label_rate_per_ha * 100) }}%)</span>@endif</td></tr>
                    <tr><th>Pre-harvest interval</th><td>{{ $spray->phi_days }} days → harvest from <strong>{{ $spray->harvest_allowed_from->format('l j M Y') }}</strong></td></tr>
                    <tr><th>Re-entry</th><td>{{ $spray->rei_hours ? $spray->rei_hours . ' hours → keep out until ' . $spray->reentry_after->timezone(config('poultrilic.timezone'))->format('j M Y H:i') : 'not stated on the product' }}</td></tr>
                    <tr><th>Sprayed by</th><td>{{ $spray->operator_name }}</td></tr>
                    <tr><th>Protective gear</th><td>{{ collect($spray->ppe)->map(fn ($p) => SprayApplication::PPE[$p] ?? $p)->implode(', ') ?: 'none recorded' }}</td></tr>
                    <tr><th>Weather</th><td>{{ SprayApplication::WIND[$spray->wind] ?? '—' }} wind{{ $spray->temperature_c ? ' · ' . $spray->temperature_c . ' °C' : '' }}{{ $spray->rain_expected ? ' · rain expected' : '' }}</td></tr>
                    @if ($spray->notes)<tr><th>Notes</th><td>{{ $spray->notes }}</td></tr>@endif
                    <tr><th>Recorded by</th><td>{{ $spray->creator?->name }} · {{ $spray->created_at->timezone(config('poultrilic.timezone'))->format('j M Y H:i') }}</td></tr>
                </table>
            </div></div>
        </div>
        <div class="col-xl-5">
            <div class="card"><div class="card-body fs-13">
                <div class="mb-1"><i class="ri-book-open-line"></i> Diary: @if ($spray->diaryEntry)<a href="{{ route('diary.index', ['date' => $spray->applied_on->toDateString()]) }}">{{ $spray->diaryEntry->title }}</a>@else — @endif</div>
                <div class="mb-1"><i class="ri-archive-drawer-line"></i> From store: <a href="{{ route('store.show', $spray->item) }}">{{ $spray->item->name }}</a></div>
                @can('View expense')<div><i class="ri-money-dollar-circle-line"></i> Cost to the season: ₦{{ number_format($spray->expense?->amount ?? 0, 2) }}</div>@endcan
            </div></div>
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Produce picked inside the waiting period</h5></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($lots as $l)
                        <li class="list-group-item d-flex justify-content-between"><a href="{{ route('produce.show', $l) }}">{{ $l->lot_code }}</a><span>{{ $q($l->quantity) }} kg · {{ $l->on_hold ? 'on hold' : 'released' }}</span></li>
                    @empty
                        <li class="list-group-item text-success">None.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
@endsection
