@extends('layouts.page')
@php use App\Models\TaskRate; use App\Models\DiaryEntry; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-price-tag-3-line', 'title' => 'Task rates', 'subtitle' => 'What a task-paid worker earns per hour, day, crate, kg, plot or job, for each diary activity.', 'crumbs' => ['Labour' => route('labour.index'), 'Task rates' => null]])
    @include('labour._nav')
    <div class="card"><div class="table-responsive">
        <table class="table table-sm align-middle mb-0 fs-13">
            <thead class="table-light"><tr><th>Task</th><th>Diary activity</th><th>Per</th><th>Rate ₦</th><th>In use</th><th></th></tr></thead>
            @foreach ($rates as $r)
                <tr><td><input form="r{{ $r->id }}" name="name" value="{{ $r->name }}" class="form-control form-control-sm" required></td>
                    <td><select form="r{{ $r->id }}" name="activity_type" class="form-select form-select-sm"><option value="">—</option>@foreach (DiaryEntry::TYPES as $k => $l)<option value="{{ $k }}" @selected($r->activity_type === $k)>{{ $l }}</option>@endforeach</select></td>
                    <td><select form="r{{ $r->id }}" name="unit" class="form-select form-select-sm">@foreach (TaskRate::UNITS as $k => $l)<option value="{{ $k }}" @selected($r->unit === $k)>{{ $l }}</option>@endforeach</select></td>
                    <td><input form="r{{ $r->id }}" type="number" step="any" min="0" name="rate" value="{{ $r->rate }}" class="form-control form-control-sm"></td>
                    <td><input form="r{{ $r->id }}" type="hidden" name="active" value="0"><input form="r{{ $r->id }}" type="checkbox" name="active" value="1" class="form-check-input" @checked($r->active)></td>
                    <td><button form="r{{ $r->id }}" class="btn btn-sm btn-light">Save</button></td></tr>
            @endforeach
            <tr><td><input form="rnew" name="name" class="form-control form-control-sm" placeholder="e.g. Weeding by hand" required></td>
                <td><select form="rnew" name="activity_type" class="form-select form-select-sm"><option value="">—</option>@foreach (DiaryEntry::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></td>
                <td><select form="rnew" name="unit" class="form-select form-select-sm">@foreach (TaskRate::UNITS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></td>
                <td><input form="rnew" type="number" step="any" min="0" name="rate" class="form-control form-control-sm" required></td><td></td><td><button form="rnew" class="btn btn-sm btn-success">Add</button></td></tr>
        </table>
    </div></div>
    @foreach ($rates as $r)<form method="POST" action="{{ route('labour.rates.update', $r) }}" id="r{{ $r->id }}">@csrf @method('PUT')</form>@endforeach
    <form method="POST" action="{{ route('labour.rates.store') }}" id="rnew">@csrf</form>
@endsection
