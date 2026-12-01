@php use App\Models\BiosecurityRecord as BR; use App\Support\Area; @endphp
<div class="table-responsive">
    <table class="table table-sm align-middle mb-0 fs-13">
        <thead class="table-light"><tr><th>Date</th><th>What</th><th>Where</th><th>Details</th><th>By</th>@can('Manage biosecurity')<th></th>@endcan</tr></thead>
        <tbody>
            @forelse ($records as $r)
                <tr><td class="text-nowrap">{{ $r->done_on->format('j M') }}</td>
                    <td>{{ $r->kindLabel() }}@if ($r->cleaning_type && $r->cleaning_type !== 'routine')<div class="fs-11 text-muted">{{ BR::CLEANING_TYPES[$r->cleaning_type] }}</div>@endif
                        @if ($r->outcome === 'problem')<span class="badge bg-{{ $r->resolved_on ? 'secondary' : 'danger' }}-subtle text-{{ $r->resolved_on ? 'secondary' : 'danger' }}">{{ $r->resolved_on ? 'dealt with' : 'problem' }}</span>@endif</td>
                    <td>{{ $r->station?->name ?? $r->land?->name ?? '' }}{{ $r->flock ? ($r->station || $r->land ? ' · ' : '') . $r->flock->display_name : '' }}@if ($r->area_m2)<div class="fs-11 text-muted">{{ Area::summary($r->area_m2) }}</div>@endif</td>
                    <td class="fs-12">{{ collect([$r->methodLabel(), $r->count ? number_format($r->count) . ($r->kind === 'disposal' ? ' birds' : '') : null, $r->product ? $r->product . ($r->quantity ? ' ' . rtrim(rtrim(number_format($r->quantity, 2), '0'), '.') . ' ' . $r->unit : '') : null, $r->details, $r->resolved_note ? 'Dealt with: ' . $r->resolved_note : null])->filter()->implode(' · ') }}</td>
                    <td class="fs-12">{{ $r->operator_name }}</td>
                    @can('Manage biosecurity')<td>@unless ($r->expense_id)<form method="POST" action="{{ route('biosecurity.destroy', $r) }}" onsubmit="return confirm('Delete this record?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0"><i class="ri-delete-bin-line"></i></button></form>@endunless</td>@endcan</tr>
            @empty
                <tr><td colspan="6" class="text-muted text-center">Nothing recorded yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
