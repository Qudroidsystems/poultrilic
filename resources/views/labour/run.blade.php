@extends('layouts.page')
@php use App\Models\Worker; $n = fn ($v) => number_format((float) $v); $L = $run->lines; $ded = $L->sum(fn ($l) => $l->paye + $l->pension + $l->other_deductions); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-wallet-3-line', 'title' => $run->number . ' · ' . $run->period_from->format('j M') . ' – ' . $run->period_to->format('j M Y'),
        'subtitle' => ucfirst($run->status) . ($run->approver ? ' · approved by ' . $run->approver->name . ' ' . $run->approved_at->timezone(config('poultrilic.timezone'))->format('j M H:i') : ''),
        'crumbs' => ['Labour' => route('labour.index'), 'Pay runs' => route('labour.runs'), $run->number => null], 'actions' => '<a href="' . route('labour.run.sheet', $run) . '" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Pay sheet</a>'])
    @include('labour._nav')
    @if ($run->status === 'draft')
        <div class="d-flex gap-1 mb-3">
            <form method="POST" action="{{ route('labour.run.refresh', $run) }}">@csrf<button class="btn btn-sm btn-light"><i class="ri-refresh-line"></i> Work out again</button></form>
            <form method="POST" action="{{ route('labour.run.approve', $run) }}" onsubmit="return confirm('Approve this pay run? Tickets and advance deductions will be taken by it.')">@csrf<button class="btn btn-sm btn-success">Approve</button></form>
            <form method="POST" action="{{ route('labour.run.destroy', $run) }}" onsubmit="return confirm('Delete this draft?')">@csrf @method('DELETE')<button class="btn btn-sm btn-light text-danger">Delete draft</button></form>
        </div>
    @endif
    <div class="card"><div class="table-responsive">
        <table class="table table-sm align-middle mb-0 fs-13">
            <thead class="table-light"><tr><th>Worker</th><th class="text-end">Days</th><th class="text-end">Salary</th><th class="text-end">Day pay</th><th class="text-end">Tasks</th><th class="text-end">Bonus</th><th class="text-end">Gross</th><th class="text-end">Advances</th><th class="text-end">PAYE</th><th class="text-end">Pension</th><th class="text-end">Other</th><th class="text-end">Net</th><th>Payment</th></tr></thead>
            @foreach ($L as $l)
                <tr><td>{{ $l->worker->name }}<div class="fs-11 text-muted">{{ Worker::PAY_TYPES[$l->worker->pay_type] }}</div></td><td class="text-end">{{ $l->days_worked ?: '' }}</td>
                    <td class="text-end">{{ $l->salary ? $n($l->salary) : '' }}</td><td class="text-end">{{ $l->day_pay ? $n($l->day_pay) : '' }}</td><td class="text-end">{{ $l->ticket_pay ? $n($l->ticket_pay) : '' }}</td>
                    <td class="text-end">@if ($run->status === 'draft')<form method="POST" action="{{ route('labour.line.update', $l) }}" class="d-flex gap-1">@csrf @method('PUT')<input type="number" step="any" min="0" name="bonus" value="{{ $l->bonus ?: '' }}" class="form-control form-control-sm" style="width:6rem"><input type="hidden" name="method" value="{{ $l->method }}"><button class="btn btn-sm btn-light px-1">✓</button></form>@else{{ $l->bonus ? $n($l->bonus) : '' }}@endif</td>
                    <td class="text-end fw-medium">{{ $n($l->gross) }}</td><td class="text-end">{{ $l->advances ? '−' . $n($l->advances) : '' }}</td><td class="text-end">{{ $l->paye ? '−' . $n($l->paye) : '' }}</td><td class="text-end">{{ $l->pension ? '−' . $n($l->pension) : '' }}</td><td class="text-end">{{ $l->other_deductions ? '−' . $n($l->other_deductions) : '' }}</td>
                    <td class="text-end fw-bold">₦{{ $n($l->net) }}</td>
                    <td>@if ($l->paid)<span class="text-success">paid {{ $l->paid_on->format('j M') }}</span> · {{ Worker::PAY_METHODS[$l->method] }}{{ $l->reference ? ' ' . $l->reference : '' }} · <a href="{{ route('labour.payslip', $l) }}">payslip</a>
                        @elseif ($run->status !== 'draft')
                            <form method="POST" action="{{ route('labour.line.pay', $l) }}" class="d-flex flex-wrap gap-1">@csrf
                                <select name="method" class="form-select form-select-sm" style="width:7.5rem">@foreach (Worker::PAY_METHODS as $k => $lab)<option value="{{ $k }}" @selected($l->method === $k)>{{ $lab }}</option>@endforeach</select>
                                <input type="date" name="paid_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm" style="width:9rem">
                                <input name="reference" class="form-control form-control-sm" style="width:7rem" placeholder="Ref.">
                                <label class="form-check fs-11 mb-0"><input type="checkbox" name="signed" value="1" class="form-check-input"> signed</label>
                                <button class="btn btn-sm btn-success">Paid</button></form>
                        @else<span class="text-muted">{{ Worker::PAY_METHODS[$l->method] }}{{ $l->worker->account_number ? ' · ' . $l->worker->bank_name . ' ' . $l->worker->account_number : '' }}</span>@endif</td></tr>
            @endforeach
            <tfoot class="fw-semibold"><tr><td>Total ({{ $L->count() }})</td><td></td><td class="text-end">{{ $n($L->sum('salary')) }}</td><td class="text-end">{{ $n($L->sum('day_pay')) }}</td><td class="text-end">{{ $n($L->sum('ticket_pay')) }}</td><td class="text-end">{{ $n($L->sum('bonus')) }}</td><td class="text-end">{{ $n($L->sum('gross')) }}</td><td class="text-end">{{ $n($L->sum('advances')) }}</td><td class="text-end">{{ $n($L->sum('paye')) }}</td><td class="text-end">{{ $n($L->sum('pension')) }}</td><td class="text-end">{{ $n($L->sum('other_deductions')) }}</td><td class="text-end">₦{{ $n($L->sum('net')) }}</td><td></td></tr></tfoot>
        </table>
    </div></div>
    @if ($run->status !== 'draft' && $ded > 0)
        <div class="card"><div class="card-body d-flex flex-wrap gap-2 align-items-center fs-13">
            @if ($run->deductions_remitted_on)Deductions of ₦{{ $n($ded) }} paid over on {{ $run->deductions_remitted_on->format('j M Y') }}.
            @else<span>PAYE, pension and other deductions to pay over: <strong>₦{{ $n($ded) }}</strong></span>
                <form method="POST" action="{{ route('labour.run.remit', $run) }}" class="d-flex gap-1">@csrf<input type="date" name="paid_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"><select name="method" class="form-select form-select-sm"><option value="transfer">Transfer</option><option value="cash">Cash</option></select><button class="btn btn-sm btn-primary text-nowrap">Record as paid over</button></form>@endif
        </div></div>
    @endif
@endsection
