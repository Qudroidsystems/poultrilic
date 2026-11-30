@extends('layouts.page')
@php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => $event->icon(), 'title' => $event->number . ' · ' . $event->kindLabel(), 'subtitle' => $event->flock->display_name . ' · ' . $event->event_date->format('l j M Y'),
        'crumbs' => ['Poultry health' => route('health.index'), $event->flock->display_name => route('health.flock', $event->flock), $event->number => null],
        'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    @if ($event->eggsWithheld($today))<div class="alert alert-danger">Eggs from {{ $event->flock->display_name }} are not for sale until {{ $event->eggs_ok_from->format('l j M') }}.</div>@endif
    <div class="card"><div class="card-body">
        <table class="table table-sm mb-0">
            @if ($event->productLabel())<tr><th style="width:30%">Product</th><td>{{ $event->productLabel() }}{{ $event->item?->active_ingredient ? ' (' . $event->item->active_ingredient . ')' : '' }}</td></tr>@endif
            @if ($event->programmeItem)<tr><th>Programme</th><td>{{ $event->programmeItem->vaccine }} · {{ $event->programmeItem->ageLabel() }}{{ $event->due_date ? ' · due ' . $event->due_date->format('j M Y') : '' }}</td></tr>@endif
            @if ($event->quantity)<tr><th>Quantity</th><td>{{ $q($event->quantity) }} {{ $event->unit }}{{ $event->route ? ' · ' . (\App\Models\VaccinationProgrammeItem::ROUTES[$event->route] ?? $event->route) : '' }}</td></tr>@endif
            <tr><th>Birds</th><td>{{ $event->birds !== null ? number_format($event->birds) : '—' }}{{ $event->course_days > 1 ? ' · ' . $event->course_days . '-day course' : '' }}</td></tr>
            @if ($event->reason)<tr><th>Reason</th><td>{{ $event->reason }}</td></tr>@endif
            @if ($event->signs)<tr><th>Signs</th><td>{{ $event->signs }}</td></tr>@endif
            @if ($event->deaths !== null)<tr><th>Deaths</th><td>{{ $event->deaths }}</td></tr>@endif
            @if ($event->vet_name)<tr><th>Vet</th><td>{{ $event->vet_name }}</td></tr>@endif
            @if ($event->batch_no)<tr><th>Batch</th><td>{{ $event->batch_no }}</td></tr>@endif
            <tr><th>Withdrawal</th><td>@if ($event->eggs_ok_from || $event->meat_ok_from){{ $event->eggs_ok_from ? 'Eggs: ' . $event->egg_withdrawal_days . ' days, saleable from ' . $event->eggs_ok_from->format('j M Y') : '' }}{{ $event->eggs_ok_from && $event->meat_ok_from ? ' · ' : '' }}{{ $event->meat_ok_from ? 'Meat: ' . $event->meat_withdrawal_days . ' days, from ' . $event->meat_ok_from->format('j M Y') : '' }}@else none @endif</td></tr>
            @if ($event->operator_name)<tr><th>Done by</th><td>{{ $event->operator_name }}</td></tr>@endif
            @can('View expense')@if ($event->expense)<tr><th>Cost</th><td>₦{{ number_format($event->expense->amount, 2) }} charged to the flock</td></tr>@endif @endcan
            @if ($event->diaryEntry)<tr><th>Diary</th><td><a href="{{ route('diary.index', ['date' => $event->event_date->toDateString()]) }}">{{ $event->diaryEntry->title }}</a></td></tr>@endif
            @if ($event->notes)<tr><th>Notes</th><td>{{ $event->notes }}</td></tr>@endif
            <tr><th>Recorded by</th><td>{{ $event->creator?->name }} · {{ $event->created_at->timezone(config('poultrilic.timezone'))->format('j M Y H:i') }}</td></tr>
        </table>
    </div></div>
@endsection
