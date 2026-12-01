@extends('layouts.page')
@php $l = $line; $n = fn ($v) => '₦' . number_format((float) $v, 2); $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-file-text-line', 'title' => 'Payslip · ' . $l->worker->name, 'subtitle' => $l->run->number . ' · ' . $l->run->period_from->format('j M') . ' – ' . $l->run->period_to->format('j M Y'),
        'crumbs' => ['Pay runs' => route('labour.runs'), $l->run->number => route('labour.run', $l->run), 'Payslip' => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    <div class="card" style="max-width:640px"><div class="card-body fs-14">
        <h5>{{ \App\Support\FarmSettings::text('farm_name') }}</h5>
        <p class="mb-2">{{ $l->worker->name }}{{ $l->worker->job_title ? ' · ' . $l->worker->job_title : '' }}</p>
        <table class="table table-sm mb-2">
            @if ($l->salary)<tr><td>Salary</td><td class="text-end">{{ $n($l->salary) }}</td></tr>@endif
            @if ($l->day_pay)<tr><td>Days worked ({{ $q($l->days_worked) }})</td><td class="text-end">{{ $n($l->day_pay) }}</td></tr>@endif
            @if ($l->ticket_pay)<tr><td>Task work</td><td class="text-end">{{ $n($l->ticket_pay) }}</td></tr>@endif
            @if ($l->bonus)<tr><td>Bonus{{ $l->bonus_note ? ' – ' . $l->bonus_note : '' }}</td><td class="text-end">{{ $n($l->bonus) }}</td></tr>@endif
            <tr class="fw-semibold"><td>Gross pay</td><td class="text-end">{{ $n($l->gross) }}</td></tr>
            @if ($l->advances)<tr><td>Less advances</td><td class="text-end">−{{ $n($l->advances) }}</td></tr>@endif
            @if ($l->paye)<tr><td>Less PAYE</td><td class="text-end">−{{ $n($l->paye) }}</td></tr>@endif
            @if ($l->pension)<tr><td>Less pension</td><td class="text-end">−{{ $n($l->pension) }}</td></tr>@endif
            @if ($l->other_deductions)<tr><td>Less {{ $l->worker->other_deduction_label ?: 'other deductions' }}</td><td class="text-end">−{{ $n($l->other_deductions) }}</td></tr>@endif
            <tr class="fw-bold fs-15"><td>Net pay</td><td class="text-end">{{ $n($l->net) }}</td></tr>
        </table>
        @if ($tickets->isNotEmpty())<div class="fs-12 text-muted mb-2">Task work: @foreach ($tickets as $t){{ $t->worked_on->format('j M') }} {{ $t->description }} {{ $q($t->quantity) }} {{ $t->unit }} ({{ $n($t->amount) }}){{ $loop->last ? '' : '; ' }}@endforeach</div>@endif
        <p class="fs-13">{{ $l->paid ? 'Paid ' . $l->paid_on->format('j M Y') . ' by ' . strtolower(\App\Models\Worker::PAY_METHODS[$l->method]) . ($l->reference ? ' (' . $l->reference . ')' : '') : 'Not yet paid' }}</p>
        <div class="d-flex justify-content-between mt-4 fs-12"><span>Received by: ____________________</span><span>Paid by: ____________________</span></div>
    </div></div>
@endsection
