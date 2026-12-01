@extends('layouts.page')
@php use App\Models\BiosecurityStation as BS; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-settings-3-line', 'title' => 'Biosecurity stations',
        'subtitle' => 'Footbaths at each house door, hand-wash points, the gate vehicle dip and rodent bait stations, and how often each is refreshed or checked. The visitor contact rule (' . $contactHours . ' hours) is set in Prices & Costs.',
        'crumbs' => ['Biosecurity' => route('biosecurity.index'), 'Stations' => null]])
    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 fs-13">
                <thead class="table-light"><tr><th>Station</th><th>Kind</th><th>Where</th><th>Refresh every</th><th>Product</th><th>Last</th><th></th></tr></thead>
                <tbody>
                    @forelse ($stations as $s)
                        <tr class="{{ $s->active ? '' : 'text-muted' }}"><td>{{ $s->name }}{{ $s->active ? '' : ' (not in use)' }}</td><td>{{ BS::KINDS[$s->kind] }}</td><td>{{ $s->land?->name }}</td><td>{{ $s->change_every_days }} days</td><td>{{ $s->product }}</td>
                            <td>{{ $s->lastChange?->done_on->format('j M') ?? '—' }}</td><td><a href="#st{{ $s->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a></td></tr>
                        <tr class="collapse" id="st{{ $s->id }}"><td colspan="7"><form method="POST" action="{{ route('biosecurity.stations.update', $s) }}" class="row g-1">@csrf @method('PUT') @include('biosecurity._station-fields', ['s' => $s])
                            <div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check form-check-inline fs-12"><input type="checkbox" name="active" value="1" class="form-check-input" @checked($s->active)> in use</label><button class="btn btn-sm btn-primary">Save</button></div></form></td></tr>
                    @empty
                        <tr><td colspan="7" class="text-muted text-center">No stations yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <form method="POST" action="{{ route('biosecurity.stations.store') }}" class="card-footer row g-1">@csrf @include('biosecurity._station-fields', ['s' => null])<div class="col-12"><button class="btn btn-sm btn-success">Add station</button></div></form>
    </div>
@endsection
