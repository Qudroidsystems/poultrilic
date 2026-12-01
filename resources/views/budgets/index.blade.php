@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-pie-chart-2-line', 'title' => 'Budgets', 'subtitle' => 'Plan income and spending by account, enterprise and month, then see actual figures from the accounts against the plan.',
        'crumbs' => ['Budgets' => null], 'actions' => '<a href="' . route('budgets.cash') . '" class="btn btn-sm btn-light"><i class="ri-funds-line"></i> Cash-flow forecast</a>'])
    <div class="row g-3">
        <div class="col-xl-8"><div class="card"><ul class="list-group list-group-flush">
            @forelse ($budgets as $b)<li class="list-group-item d-flex justify-content-between"><a href="{{ route('budgets.show', $b) }}" class="fw-medium">{{ $b->name }} ({{ $b->year }})</a><span class="fs-13 text-muted">{{ $b->status }} · {{ $b->lines_count }} lines</span></li>
            @empty<li class="list-group-item text-muted">No budgets yet.</li>@endforelse
        </ul></div></div>
        @can('Manage budgets')<div class="col-xl-4"><div class="card"><div class="card-header"><h5 class="card-title mb-0">New budget</h5></div>
            <form method="POST" action="{{ route('budgets.store') }}" class="card-body row g-2">@csrf
                <div class="col-8"><input name="name" value="Farm budget {{ $year }}" class="form-control form-control-sm" required></div>
                <div class="col-4"><input type="number" name="year" value="{{ $year }}" class="form-control form-control-sm" required></div>
                <div class="col-12"><label class="form-check fs-13"><input type="checkbox" name="from_last_year" value="1" class="form-check-input" checked> Start from last year's actual figures</label></div>
                <div class="col-12"><div class="input-group input-group-sm"><span class="input-group-text">plus</span><input type="number" step="any" name="uplift" value="0" class="form-control"><span class="input-group-text">% (e.g. inflation)</span></div></div>
                <div class="col-12"><button class="btn btn-sm btn-success">Create</button></div>
            </form></div></div>@endcan
    </div>
@endsection
