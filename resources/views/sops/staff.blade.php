@extends('layouts.page')
@php use App\Models\Worker; $can = auth()->user()->can('Manage staff list'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-team-line', 'title' => 'Staff list', 'subtitle' => 'Everyone who works on the farm, with or without a login. Names here are matched to the workers written on diary entries, sprays and health records.',
        'crumbs' => ['Procedures' => route('sops.index'), 'Staff' => null]])
    @include('sops._nav')
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card"><div class="table-responsive">
                <table class="table table-sm align-middle mb-0 fs-13">
                    <thead class="table-light"><tr><th>Name</th><th>Job</th><th>Kind</th><th>Phone</th><th>Login</th><th>Since</th>@if ($can)<th></th>@endif</tr></thead>
                    @forelse ($workers as $w)
                        <tr class="{{ $w->active ? '' : 'text-muted' }}"><td>{{ $w->name }}{{ $w->active ? '' : ' (left ' . $w->left_on?->format('j M Y') . ')' }}</td><td>{{ $w->job_title }}</td><td>{{ Worker::KINDS[$w->kind] }}</td><td>{{ $w->phone }}</td><td>{{ $w->user?->name }}</td><td>{{ $w->started_on?->format('M Y') }}</td>
                            @if ($can)<td><a href="#w{{ $w->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a></td>@endif</tr>
                        @if ($can)<tr class="collapse" id="w{{ $w->id }}"><td colspan="7"><form method="POST" action="{{ route('staff.update', $w) }}" class="row g-1">@csrf @method('PUT') @include('sops._worker-fields', ['w' => $w])<div class="col-12"><button class="btn btn-sm btn-primary">Save</button></div></form></td></tr>@endif
                    @empty
                        <tr><td colspan="7" class="text-muted text-center">No staff yet.</td></tr>
                    @endforelse
                </table>
            </div></div>
        </div>
        @if ($can)
            <div class="col-xl-4"><div class="card"><div class="card-header"><h5 class="card-title mb-0">Add a person</h5></div>
                <form method="POST" action="{{ route('staff.store') }}" class="card-body row g-2">@csrf @include('sops._worker-fields', ['w' => null])<div class="col-12"><button class="btn btn-sm btn-success">Add</button></div></form></div></div>
        @endif
    </div>
@endsection
