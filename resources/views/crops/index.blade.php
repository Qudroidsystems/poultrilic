@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-plant-line', 'title' => 'Crops',
        'subtitle' => 'Every running crop with its week, growth stage, work due this week and expected harvest.',
        'crumbs' => ['Overview' => route('poultry.overview'), 'Crops' => null],
        'actions' => (auth()->user()->can('Manage crop setup') ? '<a href="' . route('crops.setup.index') . '" class="btn btn-sm btn-light"><i class="ri-settings-3-line align-bottom"></i> Crop profiles</a> ' : '')
            . (auth()->user()->can('Manage crop seasons') && $hasProfiles ? '<a href="' . route('crops.seasons.create') . '" class="btn btn-sm btn-primary"><i class="ri-add-line align-bottom"></i> New season</a>' : '')])

    @unless ($hasProfiles)
        <div class="alert alert-info">No crop profiles yet. @can('Manage crop setup')<a href="{{ route('crops.setup.index') }}">Add the tomato profile</a> to start, then create the trial season.@endcan</div>
    @endunless

    <div class="row g-3">
        @forelse ($running as $card)
            @php([$s, $st] = [$card["season"], $card["status"]])
            <div class="col-md-6 col-xxl-4">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div><a href="{{ route('crops.seasons.show', $s) }}" class="fs-16 fw-semibold">{{ $s->name }}</a>
                                <div class="text-muted fs-12">{{ $s->crop->name }} · {{ ucfirst($s->type) }} · {{ $s->land?->name ?? 'no land set' }} · {{ number_format($s->plots->sum('planted_stands')) }} plants</div></div>
                            <i class="{{ $s->crop->icon }} fs-22" style="color: {{ $s->crop->color }}"></i>
                        </div>
                        @include('crops._status', ['season' => $s, 'status' => $st, 'calendar' => $calendar])
                        @if ($st['stage']?->watch_for)<div class="fs-12 mt-2"><i class="ri-eye-line text-warning"></i> Watch for: {{ $st['stage']->watch_for }}</div>@endif
                        @if ($st['due']->isNotEmpty())
                            <div class="mt-2 fs-13 fw-medium">Due this week</div>
                            <ul class="fs-13 mb-0 ps-3">@foreach ($st['due']->take(5) as $a)<li>{{ $a->name }} <span class="text-muted">({{ $a->frequencyLabel() }})</span></li>@endforeach
                                @if ($st['due']->count() > 5)<li class="text-muted">and {{ $st['due']->count() - 5 }} more</li>@endif</ul>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            @if ($hasProfiles)<div class="col-12"><div class="card"><div class="card-body text-muted">No crops running. @can('Manage crop seasons')<a href="{{ route('crops.seasons.create') }}">Create a season</a>.@endcan</div></div></div>@endif
        @endforelse
    </div>

    @if ($running->isNotEmpty())
        <div class="card mt-3">
            <div class="card-header"><h5 class="card-title mb-0">Crop calendar</h5></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Season</th><th>Week</th><th>Stage</th><th>Next stage</th><th>First harvest</th></tr></thead>
                    <tbody>
                        @foreach ($running as $card)
                            @php([$s, $st] = [$card["season"], $card["status"]])
                            <tr><td><a href="{{ route('crops.seasons.show', $s) }}">{{ $s->name }}</a></td>
                                <td>{{ $st['week'] === null ? '—' : ($st['week'] === 0 ? 'Nursery' : $st['week'] . ' / ' . $st['cycle_weeks']) }}</td>
                                <td>{{ $st['stage']?->name ?? '—' }}</td>
                                <td>{{ $st['next_stage']?->name ?? '—' }}{{ $st['next_stage_on'] ? ' · ' . $st['next_stage_on']->format('j M') : '' }}</td>
                                <td>{{ $st['expected_harvest']?->format('j M Y') ?? '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($closed->isNotEmpty())
        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Closed seasons</h5></div>
            <div class="list-group list-group-flush">
                @foreach ($closed as $card)
                    <a href="{{ route('crops.seasons.show', $card['season']) }}" class="list-group-item list-group-item-action">{{ $card['season']->name }} <span class="text-muted fs-12">{{ $card['season']->crop->name }} · {{ $card['season']->final_harvest?->format('M Y') }}</span></a>
                @endforeach
            </div>
        </div>
    @endif
@endsection
