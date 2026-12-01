@extends('layouts.page')
@php use App\Models\Expense; $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); $can = auth()->user()->can('Approve work'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-file-list-3-line', 'title' => 'Work tickets', 'subtitle' => 'Pay for work done by the task. Tickets are made from the diary (hours or units for each worker × the task rate), checked and approved by a supervisor, then paid in the next pay run.',
        'crumbs' => ['Labour' => route('labour.index'), 'Work tickets' => null]])
    @include('labour._nav')
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="mb-2 btn-group btn-group-sm">@foreach (['pending' => 'To approve', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $l)<a href="{{ route('labour.tickets', ['status' => $k]) }}" class="btn {{ $status === $k ? 'btn-primary' : 'btn-light' }}">{{ $l }}</a>@endforeach</div>
            <form method="POST" action="{{ route('labour.tickets.decide') }}" class="card">@csrf
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr>@if ($can && $status === 'pending')<th><input type="checkbox" class="form-check-input" onclick="document.querySelectorAll('.tk').forEach(c => c.checked = this.checked)"></th>@endif<th>Date</th><th>Worker</th><th>Work</th><th class="text-end">Quantity</th><th class="text-end">Rate</th><th class="text-end">Pay</th><th>Status</th></tr></thead>
                        @forelse ($tickets as $t)
                            <tr>@if ($can && $status === 'pending')<td><input type="checkbox" name="ids[]" value="{{ $t->id }}" class="form-check-input tk"></td>@endif
                                <td class="text-nowrap">{{ $t->worked_on->format('j M') }}</td><td>{{ $t->worker->name }}</td>
                                <td>{{ $t->description }}<div class="fs-11 text-muted">{{ collect([Expense::ENTERPRISES[$t->enterprise] ?? null, $t->season?->name, $t->area_m2 ? \App\Support\Area::summary($t->area_m2) : null, $t->entry ? 'from diary' : 'added by hand'])->filter()->implode(' · ') }}</div></td>
                                <td class="text-end">{{ $q($t->quantity) }} {{ $t->unit }}</td><td class="text-end">₦{{ number_format($t->rate) }}</td><td class="text-end fw-medium">₦{{ number_format($t->amount) }}</td>
                                <td>{{ $t->status }}{{ $t->pay_run_id ? ' · paid' : '' }}</td></tr>
                        @empty
                            <tr><td colspan="8" class="text-muted text-center">No tickets.</td></tr>
                        @endforelse
                    </table>
                </div>
                @if ($can && $status === 'pending' && $tickets->isNotEmpty())<div class="card-footer d-flex gap-1"><button name="decision" value="approved" class="btn btn-sm btn-success">Approve ticked</button><button name="decision" value="rejected" class="btn btn-sm btn-light">Reject ticked</button></div>@endif
            </form>
            {{ $tickets->links() }}
        </div>
        @if ($can)
            <div class="col-xl-4">
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Make tickets from the diary</h5></div>
                    <form method="POST" action="{{ route('labour.tickets.make') }}" class="card-body row g-2">@csrf
                        <div class="col-6"><input type="date" name="from" value="{{ \Carbon\Carbon::parse($today)->subDays(6)->toDateString() }}" class="form-control form-control-sm"></div>
                        <div class="col-6"><input type="date" name="to" value="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">Make tickets</button></div>
                        <div class="col-12 fs-11 text-muted">Only for staff paid by the task, named on diary entries with hours or units, where a task rate exists for the activity.</div>
                    </form></div>
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Add a ticket by hand</h5></div>
                    <form method="POST" action="{{ route('labour.tickets.store') }}" class="card-body row g-2">@csrf
                        <div class="col-12"><select name="worker_id" class="form-select form-select-sm" required>@foreach ($workers as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select></div>
                        <div class="col-12"><select name="task_rate_id" class="form-select form-select-sm" required>@foreach ($rates as $r)<option value="{{ $r->id }}">{{ $r->name }} · ₦{{ number_format($r->rate) }}/{{ $r->unit }}</option>@endforeach</select></div>
                        <div class="col-6"><input type="date" name="worked_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                        <div class="col-6"><input type="number" step="any" min="0" name="quantity" class="form-control form-control-sm" placeholder="Quantity" required></div>
                        <div class="col-12"><select name="enterprise" class="form-select form-select-sm">@foreach (Expense::ENTERPRISES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                        <div class="col-12"><input name="description" class="form-control form-control-sm" placeholder="Work done"></div>
                        <div class="col-12"><button class="btn btn-sm btn-success">Add</button></div>
                    </form></div>
            </div>
        @endif
    </div>
@endsection
