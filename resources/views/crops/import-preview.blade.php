@extends('layouts.page')
@php $s = $parsed['summary']; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-file-excel-2-line', 'title' => 'Check the import',
        'subtitle' => $batch->filename . ' → ' . $season->name . '. Nothing is saved until you confirm.',
        'crumbs' => ['Crops' => route('crops.index'), $season->name => route('crops.seasons.show', $season), 'Scorecard' => route('crops.scorecard', $season), 'Import' => null]])

    @if ($already)<div class="alert alert-danger">This exact file has already been imported into this season. Importing it again would count everything twice.</div>@endif

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Harvest rows', 'value' => $s['harvest_rows'], 'sub' => rtrim(rtrim(number_format($s['harvest_kg'], 2), '0'), '.') . ' kg harvested · ' . rtrim(rtrim(number_format($s['sold_kg'], 2), '0'), '.') . ' kg sold', 'icon' => 'ri-shopping-basket-2-line', 'tone' => 'success'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Costs', 'value' => $s['costs'], 'sub' => '₦' . number_format($s['cost_total']) . ' · ₦' . number_format($s['shared_costs']) . ' shared', 'icon' => 'ri-money-dollar-circle-line'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Weekly counts', 'value' => $s['weekly'], 'sub' => 'plot rows', 'icon' => 'ri-calendar-check-line', 'tone' => 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Dashboard', 'value' => $s['established'] ? number_format($s['established']) . ' established' : 'no established plants', 'sub' => 'crate ' . ($s['crate_kg'] ? $s['crate_kg'] . ' kg' : 'not set'), 'icon' => 'ri-dashboard-line', 'tone' => 'warning'])</div>
    </div>

    @if ($parsed['errors'])
        <div class="card border-warning"><div class="card-header"><h5 class="card-title mb-0">{{ count($parsed['errors']) }} rows will be skipped</h5></div>
            <ul class="list-group list-group-flush">@foreach (array_slice($parsed['errors'], 0, 50) as $e)<li class="list-group-item fs-13">{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="card"><div class="card-body d-flex gap-2 align-items-center">
        <form method="POST" action="{{ route('crops.import.confirm', [$season, $batch]) }}">@csrf<button class="btn btn-success" @disabled($s['harvest_rows'] + $s['costs'] + $s['weekly'] + $s['established'] === 0)>Import into {{ $season->name }}</button></form>
        <a href="{{ route('crops.scorecard', $season) }}" class="btn btn-light">Cancel</a>
        <span class="text-muted fs-13">Harvests become lots and diary entries; sales are recorded against those lots; costs go to the season.</span>
    </div></div>
@endsection
