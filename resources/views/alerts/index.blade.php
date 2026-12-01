@extends('layouts.page')
@php use App\Services\AlertCenter as AC; $icon = ['danger' => 'ri-error-warning-fill text-danger', 'warning' => 'ri-alert-fill text-warning', 'info' => 'ri-information-fill text-info']; $u = auth()->user(); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-notification-3-line', 'title' => 'Alerts',
        'subtitle' => 'Everything on the farm that needs attention now, from every part of Poultrilic you can see. Dismiss what has been dealt with, or snooze it.',
        'crumbs' => ['Alerts' => null], 'actions' => '<form method="POST" action="' . route('alerts.refresh') . '" class="d-inline">' . csrf_field() . '<button class="btn btn-sm btn-light"><i class="ri-refresh-line"></i> Check again</button></form>'])
    <div class="row g-3">
        <div class="col-xl-9">
            <div class="mb-2 d-flex flex-wrap gap-1">
                <a href="{{ route('alerts.index') }}" class="btn btn-sm {{ $module ? 'btn-light' : 'btn-primary' }}">All ({{ $counts->sum() }})</a>
                @foreach ($counts as $m => $n)<a href="{{ route('alerts.index', ['module' => $m]) }}" class="btn btn-sm {{ $module === $m ? 'btn-primary' : 'btn-light' }}">{{ AC::MODULES[$m] ?? $m }} ({{ $n }})</a>@endforeach
                @if ($hiddenCount)<a href="{{ route('alerts.index', ['hidden' => $showHidden ? 0 : 1, 'module' => $module]) }}" class="btn btn-sm btn-light ms-auto">{{ $showHidden ? 'Hide' : 'Show' }} dismissed ({{ $hiddenCount }})</a>@endif
            </div>
            <div class="card">
                <ul class="list-group list-group-flush">
                    @forelse ($alerts as $a)
                        <li class="list-group-item d-flex gap-3 align-items-start {{ $a['hidden'] ? 'opacity-50' : '' }}">
                            <i class="{{ $icon[$a['level']] }} fs-4"></i>
                            <div class="flex-grow-1"><div class="fw-medium">@if ($a['url'])<a href="{{ $a['url'] }}">{{ $a['title'] }}</a>@else{{ $a['title'] }}@endif <span class="badge bg-light text-muted fw-normal">{{ AC::MODULES[$a['module']] ?? $a['module'] }}</span></div>
                                <div class="fs-13 text-muted">{{ $a['message'] }}</div>
                                @if ($a['hidden'])<div class="fs-12">{{ $a['state']->state === 'snoozed' ? 'snoozed until ' . $a['state']->until->timezone(config('poultrilic.timezone'))->format('j M H:i') : 'dismissed' }}</div>@endif</div>
                            <div class="d-flex gap-1">
                                @if ($a['hidden'])
                                    <form method="POST" action="{{ route('alerts.restore') }}">@csrf<input type="hidden" name="key" value="{{ $a['key'] }}"><button class="btn btn-sm btn-light">Show again</button></form>
                                @else
                                    <form method="POST" action="{{ route('alerts.dismiss') }}">@csrf<input type="hidden" name="key" value="{{ $a['key'] }}"><input type="hidden" name="days" value="1"><button class="btn btn-sm btn-light" title="Hide until tomorrow">Snooze</button></form>
                                    <form method="POST" action="{{ route('alerts.dismiss') }}">@csrf<input type="hidden" name="key" value="{{ $a['key'] }}"><button class="btn btn-sm btn-light" title="Dealt with">Dismiss</button></form>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="list-group-item text-center text-muted py-4"><i class="ri-checkbox-circle-line fs-2 text-success d-block"></i>Nothing needs attention.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-xl-3">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Daily email</h5></div>
                <form method="POST" action="{{ route('alerts.digest') }}" class="card-body">@csrf
                    @foreach (['off' => 'No email', 'danger' => 'Only urgent (red) alerts', 'all' => 'All alerts'] as $k => $l)
                        <label class="form-check"><input type="radio" name="alert_digest" value="{{ $k }}" class="form-check-input" @checked(($u->alert_digest ?? 'off') === $k)> {{ $l }}</label>
                    @endforeach
                    <button class="btn btn-sm btn-primary mt-2">Save</button>
                    <p class="fs-11 text-muted mt-2 mb-0">Sent each morning at 06:00 to {{ $u->email }}. Needs the farm's email sending to be set up on the server.</p>
                </form>
            </div>
        </div>
    </div>
@endsection
