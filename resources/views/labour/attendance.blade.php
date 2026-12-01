@extends('layouts.page')
@php use App\Models\Attendance as A; $short = ['present' => 'P', 'half' => '½', 'absent' => 'A', 'leave' => 'L', 'sick' => 'S', 'off' => 'O']; $tone = ['present' => 'success', 'half' => 'info', 'absent' => 'danger', 'leave' => 'secondary', 'sick' => 'warning', 'off' => 'secondary']; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-user-follow-line', 'title' => 'Attendance', 'subtitle' => 'Roll call for the day, or scan each worker\'s staff card with a supervisor\'s phone to clock them in and out.',
        'crumbs' => ['Labour' => route('labour.index'), 'Attendance' => null], 'actions' => auth()->user()->can('Record attendance') ? '<a href="' . route('labour.cards') . '" class="btn btn-sm btn-light"><i class="ri-qr-code-line"></i> Staff cards</a>' : ''])
    @include('labour._nav')
    <form class="d-flex gap-1 mb-3"><input type="date" name="date" value="{{ $date }}" max="{{ $today }}" class="form-control form-control-sm" style="width:10rem"><button class="btn btn-sm btn-light">Show day</button></form>
    <form method="POST" action="{{ route('labour.attendance.save') }}" class="card">@csrf <input type="hidden" name="date" value="{{ $date }}">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 fs-13">
                <thead class="table-light"><tr><th>Worker</th><th>{{ \Carbon\Carbon::parse($date)->format('D j M') }}</th><th>In</th><th>Out</th><th>Notes</th>@foreach ($days as $d)<th class="text-center text-muted">{{ $d->format('D') }}</th>@endforeach</tr></thead>
                @forelse ($workers as $w)
                    @php $m = $marks[$w->id] ?? null; @endphp
                    <tr><td>{{ $w->name }}<div class="fs-11 text-muted">{{ $w->job_title }}</div></td>
                        <td><select name="rows[{{ $w->id }}][status]" class="form-select form-select-sm" @cannot('Record attendance') disabled @endcannot><option value="">—</option>@foreach (A::STATUSES as $k => $l)<option value="{{ $k }}" @selected($m?->status === $k)>{{ $l }}</option>@endforeach</select></td>
                        <td><input type="time" name="rows[{{ $w->id }}][clock_in]" value="{{ $m?->clock_in ? substr($m->clock_in, 0, 5) : '' }}" class="form-control form-control-sm"></td>
                        <td><input type="time" name="rows[{{ $w->id }}][clock_out]" value="{{ $m?->clock_out ? substr($m->clock_out, 0, 5) : '' }}" class="form-control form-control-sm"></td>
                        <td><input name="rows[{{ $w->id }}][notes]" value="{{ $m?->notes }}" class="form-control form-control-sm"></td>
                        @foreach ($days as $d)@php $x = ($week[$w->id] ?? collect())->first(fn ($a) => $a->day->isSameDay($d)); @endphp<td class="text-center">@if ($x)<span class="badge bg-{{ $tone[$x->status] }}-subtle text-{{ $tone[$x->status] }}">{{ $short[$x->status] }}</span>@endif</td>@endforeach</tr>
                @empty
                    <tr><td colspan="12" class="text-muted text-center">Add staff on the staff list first.</td></tr>
                @endforelse
            </table>
        </div>
        @can('Record attendance')<div class="card-footer"><button class="btn btn-sm btn-primary">Save roll call</button></div>@endcan
    </form>
@endsection
