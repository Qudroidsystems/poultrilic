@extends('layouts.page')
@php
    use App\Models\Equipment as EQ;
    use App\Models\EquipmentLog as EL;
    $u = auth()->user();
    $unit = $eq->meter === 'hours' ? 'h' : 'km';
    $actions = '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>' . ($u->can('Manage equipment') ? ' <a href="' . route('equipment.edit', $eq) . '" class="btn btn-sm btn-light"><i class="ri-edit-line"></i> Edit</a>' : '');
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-tools-line', 'title' => $eq->label(),
        'subtitle' => collect([EQ::CATEGORIES[$eq->category] ?? null, trim($eq->make . ' ' . $eq->model) ?: null, $eq->serial_no ? 'S/N ' . $eq->serial_no : null, $eq->land?->name, $eq->responsible])->filter()->implode(' · '),
        'crumbs' => ['Equipment' => route('equipment.index'), $eq->name => null], 'actions' => $actions])
    @foreach ($costs['open'] as $b)<div class="alert alert-danger fs-13 py-2 mb-2">Broken down since {{ $b->logged_on->format('j M') }}: {{ $b->description }}</div>@endforeach

    <div class="row g-3 my-1">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Status', 'value' => EQ::STATUSES[$eq->status], 'sub' => $eq->meter !== 'none' ? 'meter ' . number_format((float) $eq->meter_reading, 1) . ' ' . $unit : ($eq->warranty_until ? 'warranty to ' . $eq->warranty_until->format('j M Y') : ''), 'icon' => 'ri-pulse-line', 'tone' => in_array($eq->status, ['broken', 'stolen']) ? 'danger' : ($eq->status === 'in_use' ? 'success' : 'warning')])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Value now', 'value' => $eq->capitalised ? '₦' . number_format($eq->bookValue()) : 'expensed', 'sub' => 'cost ₦' . number_format($eq->cost) . ($eq->depreciable() ? ' · ₦' . number_format($eq->monthlyDepreciation()) . '/month' : ''), 'icon' => 'ri-safe-2-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Maintenance spent', 'value' => '₦' . number_format($costs['maintenance']), 'sub' => number_format($costs['downtime'], 1) . ' hours out of action', 'icon' => 'ri-hammer-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Fuel', 'value' => number_format($costs['fuel_l']) . ' L', 'sub' => '₦' . number_format($costs['fuel']) . ($fuelRate ? ' · ' . $fuelRate . ' L per ' . ($eq->meter === 'hours' ? 'hour' : 'km') . ' (90 days)' : ''), 'icon' => 'ri-gas-station-line'])</div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Service plan</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Task</th><th>Every</th><th>Last done</th><th>Next due</th><th></th></tr></thead>
                        @forelse ($due as $r)
                            @php $sc = $r['schedule']; @endphp
                            <tr><td>{{ $sc->task }}</td><td>{{ collect([$sc->every_days ? $sc->every_days . ' days' : null, $sc->every_meter ? number_format($sc->every_meter) . ' ' . $unit : null])->filter()->implode(' or ') }}</td>
                                <td>{{ $sc->last_done_on?->format('j M Y') }}{{ $sc->last_done_meter !== null && $sc->every_meter ? ' @ ' . number_format($sc->last_done_meter) . ' ' . $unit : '' }}</td>
                                <td><span class="badge bg-{{ ['overdue' => 'danger', 'soon' => 'warning', 'ok' => 'success'][$r['status']] }}-subtle text-{{ ['overdue' => 'danger', 'soon' => 'warning', 'ok' => 'success'][$r['status']] }}">{{ $r['status'] }}</span>
                                    {{ collect([$r['due_on']?->format('j M'), $r['due_at'] !== null ? number_format($r['due_at']) . ' ' . $unit : null])->filter()->implode(' / ') }}</td>
                                <td>@can('Record maintenance')<a href="#sc{{ $sc->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a>@endcan</td></tr>
                            @can('Record maintenance')<tr class="collapse" id="sc{{ $sc->id }}"><td colspan="5"><form method="POST" action="{{ route('equipment.schedules.update', $sc) }}" class="row g-1">@csrf @method('PUT') @include('equipment._schedule-fields', ['sc' => $sc])
                                <div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check form-check-inline fs-12"><input type="checkbox" name="active" value="1" class="form-check-input" checked> in use</label><button class="btn btn-sm btn-primary">Save</button></div></form></td></tr>@endcan
                        @empty
                            <tr><td colspan="5" class="text-muted">No service plan yet.</td></tr>
                        @endforelse
                    </table>
                </div>
                @can('Record maintenance')<form method="POST" action="{{ route('equipment.schedules.store', $eq) }}" class="card-footer row g-1">@csrf @include('equipment._schedule-fields', ['sc' => null])<div class="col-12"><button class="btn btn-sm btn-success">Add to service plan</button></div></form>@endcan
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Log</h5></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Date</th><th>What</th><th>Details</th><th class="text-end">Meter</th><th class="text-end">Cost</th></tr></thead>
                        <tbody>
                            @forelse ($logs as $l)
                                <tr class="{{ $l->kind === 'breakdown' && ! $l->fixed ? 'table-danger' : '' }}"><td class="text-nowrap">{{ $l->logged_on->format('j M Y') }}</td><td>{{ $l->kindLabel() }}{{ $l->schedule ? ': ' . $l->schedule->task : '' }}@if ($l->kind === 'breakdown')<div class="fs-11">{{ $l->fixed ? 'fixed ' . $l->fixed_on?->format('j M') : 'not fixed yet' }}</div>@endif</td>
                                    <td>{{ collect([$l->fuel_litres ? rtrim(rtrim(number_format($l->fuel_litres, 2), '0'), '.') . ' L' . ($l->from_fuel_stock ? ' from drums' : '') : null, $l->run_hours ? $l->run_hours . ' h run' : null, $l->description, $l->parts ? 'Parts: ' . $l->parts : null,
                                        $l->storeItem ? $l->storeItem->name . ' × ' . rtrim(rtrim(number_format($l->store_quantity, 2), '0'), '.') . ' from store' : null, $l->downtime_hours ? $l->downtime_hours . ' h down' : null, $l->done_by])->filter()->implode(' · ') }}</td>
                                    <td class="text-end">{{ $l->meter_reading !== null ? number_format($l->meter_reading, 1) : '' }}</td><td class="text-end">{{ $l->cost ? '₦' . number_format($l->cost) : '' }}</td></tr>
                            @empty
                                <tr><td colspan="5" class="text-muted text-center">Nothing logged yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($logs->hasPages())<div class="card-footer">{{ $logs->links() }}</div>@endif
            </div>

            @if ($eq->depreciable())
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Depreciation</h5><p class="fs-12 text-muted mb-0">Straight line: (₦{{ number_format($eq->cost) }} − ₦{{ number_format($eq->salvage_value) }}) over {{ rtrim(rtrim(number_format($eq->useful_life_years, 2), '0'), '.') }} years = ₦{{ number_format($eq->monthlyDepreciation(), 2) }} a month, posted to the accounts each month.</p></div>
                    <div class="card-body fs-13">
                        @php $byYear = $eq->depreciations->groupBy(fn ($d) => $d->month_end->year); @endphp
                        @forelse ($byYear as $y => $rows)<div class="d-flex justify-content-between"><span>{{ $y }} ({{ $rows->count() }} months)</span><span>₦{{ number_format($rows->sum('amount'), 2) }}</span></div>@empty<span class="text-muted">Nothing posted yet (posted after each month ends).</span>@endforelse
                        <div class="d-flex justify-content-between fw-medium border-top mt-1 pt-1"><span>Total so far</span><span>₦{{ number_format($eq->accumulated(), 2) }}</span></div>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-xl-5">
            @can('Record maintenance')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Record</h5></div>
                    <form method="POST" action="{{ route('equipment.logs.store', $eq) }}" class="card-body row g-2" id="logForm">@csrf
                        <div class="col-7"><label class="form-label">What</label><select name="kind" class="form-select form-select-sm" id="logKind">@foreach (EL::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-5"><label class="form-label">Date</label><input type="date" name="logged_on" value="{{ old('logged_on', $today) }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-12 lk-service lk-inspection lk-repair"><select name="equipment_schedule_id" class="form-select form-select-sm"><option value="">Service plan task… (optional)</option>@foreach ($due as $r)<option value="{{ $r['schedule']->id }}">{{ $r['schedule']->task }}{{ $r['status'] !== 'ok' ? ' (' . $r['status'] . ')' : '' }}</option>@endforeach</select></div>
                        @if ($eq->meter !== 'none')
                            <div class="col-6"><input type="number" step="any" min="0" name="meter_reading" class="form-control form-control-sm" placeholder="Meter reading ({{ $unit }})"></div>
                            <div class="col-6 lk-meter lk-fuel">@if ($eq->meter === 'hours')<input type="number" step="any" min="0" max="24" name="run_hours" class="form-control form-control-sm" placeholder="or hours run today">@endif</div>
                        @endif
                        <div class="col-6 lk-fuel"><input type="number" step="any" min="0" name="fuel_litres" class="form-control form-control-sm" placeholder="Fuel litres"></div>
                        <div class="col-12 lk-fuel"><label class="form-check fs-12"><input type="checkbox" name="from_fuel_stock" value="1" class="form-check-input"> From the farm's fuel drums (already paid for: no cost here)</label></div>
                        <div class="col-12 lk-service lk-repair lk-breakdown lk-inspection"><textarea name="description" rows="2" class="form-control form-control-sm" placeholder="What was done / the fault"></textarea></div>
                        <div class="col-12 lk-service lk-repair"><input name="parts" class="form-control form-control-sm" placeholder="Parts bought (e.g. oil filter, 5 L engine oil)"></div>
                        <div class="col-8 lk-service lk-repair"><select name="store_item_id" class="form-select form-select-sm"><option value="">Part from the store…</option>@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }} ({{ $i->unit }})</option>@endforeach</select></div>
                        <div class="col-4 lk-service lk-repair"><input type="number" step="any" min="0" name="store_quantity" class="form-control form-control-sm" placeholder="Qty"></div>
                        <div class="col-6 lk-service lk-repair lk-fuel lk-inspection"><input type="number" step="any" min="0" name="cost" class="form-control form-control-sm" placeholder="Cost paid ₦"></div>
                        <div class="col-6 lk-service lk-repair lk-fuel lk-inspection"><input name="vendor" class="form-control form-control-sm" placeholder="Paid to (mechanic, filling station)"></div>
                        <div class="col-6"><input name="done_by" class="form-control form-control-sm" placeholder="Done by"></div>
                        <div class="col-6 lk-service lk-repair lk-breakdown"><input type="number" step="any" min="0" name="downtime_hours" class="form-control form-control-sm" placeholder="Hours out of action"></div>
                        <div class="col-12 lk-repair lk-service"><label class="form-check fs-12"><input type="checkbox" name="fixed" value="1" class="form-check-input" checked> Working again (closes open breakdowns)</label></div>
                        <div class="col-12 lk-breakdown"><label class="form-check fs-12"><input type="checkbox" name="being_repaired" value="1" class="form-check-input"> Already with a mechanic</label></div>
                        <div class="col-12"><button class="btn btn-sm btn-success">Save</button> <span class="fs-11 text-muted">Costs go into Expenses (maintenance or fuel).</span></div>
                    </form>
                </div>
            @endcan
            <div class="card">
                <table class="table table-sm mb-0 fs-13">
                    <tr><th>Bought</th><td>{{ $eq->bought_on?->format('j M Y') ?? '—' }}{{ $eq->supplier ? ' from ' . $eq->supplier->name : '' }}</td></tr>
                    <tr><th>Fuel</th><td>{{ $eq->fuel_type ? ucfirst($eq->fuel_type) : '—' }}{{ $eq->fuel_capacity_l ? ' · tank ' . number_format($eq->fuel_capacity_l) . ' L' : '' }}</td></tr>
                    <tr><th>Warranty</th><td>{{ $eq->warranty_until?->format('j M Y') ?? '—' }}</td></tr>
                    @if ($eq->disposed_on)<tr><th>Left the farm</th><td>{{ $eq->disposed_on->format('j M Y') }}{{ $eq->disposal_value ? ' · sold for ₦' . number_format($eq->disposal_value) : '' }} <div class="fs-11 text-muted">Post the sale or write-off to the accounts by journal.</div></td></tr>@endif
                    @if ($eq->notes)<tr><th>Notes</th><td>{{ $eq->notes }}</td></tr>@endif
                </table>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
<script>
(function () {
    const k = document.getElementById('logKind');
    if (!k) return;
    const sync = () => document.querySelectorAll('#logForm [class*="lk-"]').forEach(el => el.classList.toggle('d-none', !el.classList.contains('lk-' + k.value)));
    k.addEventListener('change', sync); sync();
})();
</script>
@endpush
