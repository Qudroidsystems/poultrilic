@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-message-2-line', 'title' => 'SMS entry', 'subtitle' => 'Staff with basic phones text the day\'s flock figures. Their phone number must be on their login or on the staff list (linked to a login that can record daily figures).',
        'crumbs' => ['Settings' => route('settings.index'), 'SMS entry' => null]])
    <div class="alert alert-{{ $provider === 'log' || ! $hasToken ? 'warning' : 'success' }} fs-13">
        @if ($provider === 'log')No SMS provider set yet: replies are only written to the log. @else Provider: {{ $provider }}. @endif
        @if (! $hasToken) Set SMS_WEBHOOK_TOKEN in .env. @endif
        Point the provider's incoming-message URL to <code>{{ url('/api/v1/sms/inbound') }}?token=YOUR_TOKEN</code> (set SMS_PROVIDER, SMS_API_KEY, SMS_USERNAME, SMS_FROM in .env).</div>
    <div class="row g-3">
        <div class="col-xl-5">
            <div class="card"><div class="card-header"><h5 class="card-title mb-0">How to text</h5></div><div class="card-body fs-13">
                <p class="mb-1"><code>A D2 F3.5 E1240 B12</code></p>
                <p class="mb-1">Flock code, then D = deaths, F = feed bags, E = eggs collected; optional S = eggs sold, B = broken, X = bad eggs, Y = for yesterday.</p>
                <p class="mb-0">Text <code>HELP</code> for the format.</p></div></div>
            <form method="POST" action="{{ route('mobile.sms.codes') }}" class="card">@csrf
                <div class="card-header"><h5 class="card-title mb-0">Flock codes</h5></div>
                <ul class="list-group list-group-flush fs-13">@foreach ($flocks as $f)<li class="list-group-item d-flex justify-content-between align-items-center"><span>{{ $f->display_name }}</span><input name="codes[{{ $f->id }}]" value="{{ $f->sms_code }}" class="form-control form-control-sm" style="width:6rem" maxlength="10"></li>@endforeach</ul>
                <div class="card-footer"><button class="btn btn-sm btn-primary">Save codes</button></div></form>
            <form method="POST" action="{{ route('mobile.sms.test') }}" class="card card-body row g-2 flex-row">@csrf
                <div class="col-12 fs-12 fw-semibold">Try a message</div>
                <div class="col-5"><input name="phone" class="form-control form-control-sm" placeholder="From phone" required></div>
                <div class="col-7"><input name="text" class="form-control form-control-sm" placeholder="A D2 F3.5 E1240" required></div>
                <div class="col-12"><button class="btn btn-sm btn-light">Send test</button> <span class="fs-11 text-muted">This really records the figures.</span></div></form>
        </div>
        <div class="col-xl-7"><div class="card"><div class="card-header"><h5 class="card-title mb-0">Messages</h5></div>
            <ul class="list-group list-group-flush fs-13">@forelse ($messages as $m)<li class="list-group-item"><span class="badge bg-{{ $m->direction === 'in' ? 'primary' : 'secondary' }}-subtle text-{{ $m->direction === 'in' ? 'primary' : 'secondary' }}">{{ $m->direction }}</span>
                {{ $m->created_at->timezone(config('poultrilic.timezone'))->format('j M H:i') }} · {{ $m->phone }}{{ $m->user ? ' (' . $m->user->name . ')' : '' }} · {{ $m->body }} <span class="text-muted">{{ $m->status }}{{ $m->result ? ': ' . $m->result : '' }}</span></li>@empty<li class="list-group-item text-muted">No messages yet.</li>@endforelse</ul></div></div>
    </div>
@endsection
