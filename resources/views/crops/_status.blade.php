{{-- Week / stage / harvest summary for one season. $season, $status, $calendar --}}
@php
    $tone = ['planned' => 'secondary', 'nursery' => 'info', 'growing' => 'success', 'harvesting' => 'warning', 'closed' => 'light'][$status['phase']] ?? 'secondary';
@endphp
<div class="d-flex align-items-center gap-2 mb-1">
    <span class="badge bg-{{ $tone }}-subtle text-{{ $tone === 'light' ? 'muted' : $tone }} text-uppercase">{{ $status['phase'] }}</span>
    <span class="fw-semibold">{{ $calendar->headline($status) }}</span>
</div>
<div class="progress mb-2" style="height:6px" role="progressbar" aria-valuenow="{{ $status['progress'] }}" aria-valuemin="0" aria-valuemax="100">
    <div class="progress-bar bg-{{ $tone === 'light' ? 'secondary' : $tone }}" style="width: {{ $status['progress'] }}%"></div>
</div>
<div class="text-muted fs-12">
    @if ($status['phase'] === 'harvesting')
        Harvesting{{ $season->actual_first_harvest ? ' since ' . $season->actual_first_harvest->format('j M') : '' }}.
    @elseif ($status['expected_harvest'])
        First harvest expected {{ $status['expected_harvest']->format('j M Y') }}{{ $status['days_to_harvest'] !== null ? ' · in ' . $status['days_to_harvest'] . ' days' : '' }}.
    @endif
    @if ($status['reference_estimated'])<span class="text-warning">Transplant date estimated from the nursery period.</span>@endif
</div>
