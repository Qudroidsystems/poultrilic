@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-drop-line', 'title' => 'Water · ' . $flock->display_name,
        'subtitle' => 'Birds\' drinking day by day for 4 weeks, with feed eaten and eggs from the daily records. Birds drink less a day or two before they eat less, so a drop is an early warning.',
        'crumbs' => ['Water' => route('water.index'), $flock->display_name => null],
        'actions' => '<a href="' . route('feed.efficiency', $flock) . '" class="btn btn-sm btn-light">Feed</a> <a href="' . route('health.flock', $flock) . '" class="btn btn-sm btn-light">Health</a>'])
    @foreach ($intake['alerts'] as [$tone, $msg])<div class="alert alert-{{ $tone }} fs-13">{{ $msg }}</div>@endforeach
    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Day</th><th class="text-end">Litres</th><th class="text-end">Birds</th><th class="text-end">ml / bird</th><th class="text-end">Feed kg</th><th class="text-end">Water : feed</th><th class="text-end">Eggs</th><th class="text-end">L / 1,000 eggs</th></tr></thead>
                <tbody>
                    @foreach ($intake['rows']->reverse() as $r)
                        <tr class="{{ $r['litres'] === null ? 'text-muted' : '' }}"><td class="text-nowrap">{{ $r['date']->format('D j M') }}</td><td class="text-end">{{ $r['litres'] !== null ? number_format($r['litres']) : '—' }}</td>
                            <td class="text-end">{{ $r['birds'] ? number_format($r['birds']) : '' }}</td><td class="text-end fw-medium">{{ $r['ml_bird'] ?? '' }}</td><td class="text-end">{{ $r['feed_kg'] ?? '' }}</td>
                            <td class="text-end">{{ $r['ratio'] !== null ? number_format($r['ratio'], 2) : '' }}</td><td class="text-end">{{ $r['eggs'] !== null ? number_format($r['eggs']) : '' }}</td><td class="text-end">{{ $r['l_per_1000_eggs'] ?? '' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer fs-12 text-muted">Laying hens usually drink about twice the weight of feed they eat (roughly 200–300 ml a bird a day), more in hot weather. Record the litres on the house meter or tank each day as "Birds drinking".</div>
    </div>
@endsection
