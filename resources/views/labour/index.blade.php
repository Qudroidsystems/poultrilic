@extends('layouts.page')
@php use App\Models\DiaryEntry; use App\Models\Expense; $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-team-line', 'title' => 'Labour and payroll', 'subtitle' => 'Who is at work, work done by the task, advances, pay runs and what labour costs each part of the farm.', 'crumbs' => ['Labour' => null]])
    @include('labour._nav')
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'At work today', 'value' => $present . ' of ' . $staff, 'sub' => 'from attendance', 'icon' => 'ri-user-follow-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Tickets to approve', 'value' => $pending, 'sub' => '₦' . number_format($pendingValue), 'icon' => 'ri-file-list-3-line', 'tone' => $pending ? 'warning' : 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Advances not yet deducted', 'value' => '₦' . number_format($advances), 'sub' => 'come off the next pay', 'icon' => 'ri-hand-coin-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Labour cost', 'value' => '₦' . number_format($costs['total']), 'sub' => \Carbon\Carbon::parse($from)->format('j M') . ' – ' . \Carbon\Carbon::parse($to)->format('j M'), 'icon' => 'ri-money-dollar-circle-line'])</div>
    </div>
    <form class="d-flex gap-1 mb-3"><input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm" style="width:10rem"><input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm" style="width:10rem"><button class="btn btn-sm btn-light">Show</button></form>
    <div class="row g-3">
        <div class="col-xl-4"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">By enterprise</h5></div>
            <ul class="list-group list-group-flush fs-13">@forelse ($costs['by_enterprise'] as $e => $v)<li class="list-group-item d-flex justify-content-between"><span>{{ Expense::ENTERPRISES[$e] ?? $e }}</span><span>₦{{ number_format($v) }}</span></li>@empty<li class="list-group-item text-muted">No labour costs in this period.</li>@endforelse</ul>
            <div class="card-footer fs-11 text-muted">Advances, wages paid and deductions paid over, from Expenses (labour).</div></div></div>
        <div class="col-xl-4"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">Crop seasons</h5></div>
            <ul class="list-group list-group-flush fs-13">@forelse ($costs['seasons'] as $s)<li class="list-group-item d-flex justify-content-between"><span>{{ $s['season']?->name }}</span><span>₦{{ number_format($s['cost']) }}{{ $s['per_acre'] ? ' · ₦' . number_format($s['per_acre']) . '/acre' : '' }}</span></li>@empty<li class="list-group-item text-muted">No wages charged to crop seasons yet.</li>@endforelse</ul></div></div>
        <div class="col-xl-4"><div class="card h-100"><div class="card-header"><h5 class="card-title mb-0">Task work by activity</h5></div>
            <ul class="list-group list-group-flush fs-13">@forelse ($costs['by_activity'] as $a => $r)<li class="list-group-item d-flex justify-content-between"><span>{{ DiaryEntry::TYPES[$a] ?? $a }}<div class="fs-11 text-muted">{{ $r['qty']->map(fn ($v, $u) => $q($v) . ' ' . $u)->implode(', ') }}</div></span><span>₦{{ number_format($r['amount']) }}</span></li>@empty<li class="list-group-item text-muted">No approved tickets.</li>@endforelse</ul></div></div>
        <div class="col-xl-6"><div class="card"><div class="card-header"><h5 class="card-title mb-0">Output per worker (approved tickets)</h5></div>
            <ul class="list-group list-group-flush fs-13">@forelse ($costs['by_worker'] as $r)<li class="list-group-item d-flex justify-content-between"><span>{{ $r['worker']->name }}</span><span>{{ $r['qty']->map(fn ($v, $u) => $q($v) . ' ' . $u)->implode(', ') }} · ₦{{ number_format($r['amount']) }}</span></li>@empty<li class="list-group-item text-muted">None.</li>@endforelse</ul></div></div>
        @can('Run payroll')<div class="col-xl-6"><div class="card"><div class="card-header"><h5 class="card-title mb-0">Recent pay runs</h5></div>
            <ul class="list-group list-group-flush fs-13">@forelse ($runs as $r)<li class="list-group-item d-flex justify-content-between"><a href="{{ route('labour.run', $r) }}">{{ $r->number }} · {{ $r->period_from->format('j M') }} – {{ $r->period_to->format('j M Y') }}</a><span>{{ $r->status }} · ₦{{ number_format($r->lines_sum_net) }} net</span></li>@empty<li class="list-group-item text-muted">None yet.</li>@endforelse</ul></div></div>@endcan
    </div>
@endsection
