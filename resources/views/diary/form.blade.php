@extends('layouts.page')
@php use App\Models\DiaryEntry; use App\Support\Area; $isNew = ! $entry->exists; $today = \App\Services\DiaryRecorder::today(); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-book-open-line', 'title' => $isNew ? 'Record work' : 'Edit diary entry',
        'subtitle' => 'Record the work on the day it is done. Work on land needs the area; leave it blank on crop work and Poultrilic uses the plots chosen (or the whole season).',
        'crumbs' => ['Daily farm diary' => route('diary.index', ['date' => $entry->entry_date?->toDateString()]), ($isNew ? 'Record work' : 'Edit') => null]])

    @if ($locked)<div class="alert alert-warning"><i class="ri-lock-line"></i> This day is approved and locked. Your change needs a reason and will be kept in the audit trail.</div>@endif

    <form method="POST" action="{{ $isNew ? route('diary.store') : route('diary.update', $entry) }}" enctype="multipart/form-data">@csrf @unless ($isNew) @method('PUT') @endunless
        <div class="row g-3">
            <div class="col-xl-7">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">The work</h5></div>
                    <div class="card-body row g-2">
                        <div class="col-md-4"><label class="form-label">Date</label><input type="date" name="entry_date" id="entryDate" max="{{ $today }}" class="form-control" value="{{ old('entry_date', $entry->entry_date?->toDateString()) }}" required></div>
                        <div class="col-6 col-md-4"><label class="form-label">Start</label><input type="time" name="start_time" class="form-control" value="{{ old('start_time', $entry->start_time ? substr($entry->start_time, 0, 5) : '') }}"></div>
                        <div class="col-6 col-md-4"><label class="form-label">End</label><input type="time" name="end_time" class="form-control" value="{{ old('end_time', $entry->end_time ? substr($entry->end_time, 0, 5) : '') }}"></div>
                        <div class="col-12" id="lateBox" style="display:none"><label class="form-label text-warning">Why is this being recorded after the day?</label><input name="late_reason" class="form-control" value="{{ old('late_reason', $entry->late_reason) }}" placeholder="e.g. no network on the field; paper record copied in"></div>
                        <div class="col-md-5"><label class="form-label">Kind of work</label><select name="activity_type" class="form-select">@foreach (DiaryEntry::TYPES as $k => $label)<option value="{{ $k }}" @selected(old('activity_type', $entry->activity_type) === $k)>{{ $label }}</option>@endforeach</select></div>
                        <div class="col-md-7"><label class="form-label">What was done</label><input name="title" class="form-control" value="{{ old('title', $entry->title) }}" placeholder="Weeded blocks 1 and 2; Collected eggs, house 2" required></div>
                        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control">{{ old('notes', $entry->notes) }}</textarea></div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Where</h5></div>
                    <div class="card-body row g-2">
                        <div class="col-md-6"><label class="form-label">Crop season</label><select name="crop_season_id" id="seasonSel" class="form-select"><option value="">— not crop work —</option>
                            @foreach ($seasons as $s)<option value="{{ $s->id }}" @selected((int) old('crop_season_id', $entry->crop_season_id) === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label">Planned activity it completes</label><select name="crop_activity_template_id" id="templateSel" class="form-select"><option value="">— none —</option>
                            @foreach ($seasons as $s)@foreach ($s->crop->activities as $a)<option value="{{ $a->id }}" data-season="{{ $s->id }}" @selected((int) old('crop_activity_template_id', $entry->crop_activity_template_id) === $a->id)>{{ $a->name }}</option>@endforeach @endforeach</select></div>
                        <div class="col-12" id="plotBox">
                            @foreach ($seasons as $s)
                                <div class="plot-group" data-season="{{ $s->id }}" style="display:none"><label class="form-label">Plots (leave all unticked for the whole season)</label>
                                    <div class="d-flex flex-wrap gap-2">@foreach ($s->plots as $p)<label class="border rounded px-2 py-1 fs-13"><input type="checkbox" class="form-check-input me-1" name="plot_ids[]" value="{{ $p->id }}" @checked(in_array($p->id, old('plot_ids', $entry->plot_ids ?? [])))>{{ $p->label }}</label>@endforeach</div></div>
                            @endforeach
                        </div>
                        <div class="col-md-4"><label class="form-label">Flock</label><select name="flock_id" class="form-select"><option value="">—</option>@foreach ($flocks as $f)<option value="{{ $f->id }}" @selected((int) old('flock_id', $entry->flock_id) === $f->id)>{{ $f->name }}</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label">Livestock unit</label><select name="livestock_unit_id" class="form-select"><option value="">—</option>@foreach ($livestockUnits as $lu)<option value="{{ $lu->id }}" @selected((int) old('livestock_unit_id', $entry->livestock_unit_id) === $lu->id)>{{ $lu->name }} ({{ $lu->type?->name }})</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label">Land / unit</label><select name="land_unit_id" class="form-select"><option value="">—</option>@foreach ($land as $l)<option value="{{ $l->id }}" @selected((int) old('land_unit_id', $entry->land_unit_id) === $l->id)>{{ $l->name }}</option>@endforeach</select></div>
                        <div class="col-6 col-md-3"><label class="form-label">Area worked</label><input type="number" step="any" min="0" name="area_value" class="form-control" value="{{ old('area_value', $entry->area_value) }}"></div>
                        <div class="col-6 col-md-3"><label class="form-label">Unit</label><select name="area_unit" class="form-select">@foreach (Area::UNITS as $k => $label)<option value="{{ $k }}" @selected(old('area_unit', $entry->area_unit ?? 'm2') === $k)>{{ $label }}</option>@endforeach</select></div>
                        <div class="col-6 col-md-3"><label class="form-label">Result</label><input type="number" step="any" min="0" name="quantity" class="form-control" value="{{ old('quantity', $entry->quantity) }}" placeholder="e.g. 120"></div>
                        <div class="col-6 col-md-3"><label class="form-label">Result unit</label><input name="quantity_unit" class="form-control" value="{{ old('quantity_unit', $entry->quantity_unit) }}" placeholder="kg, crates, birds"></div>
                        <div class="col-6 col-md-3"><label class="form-label">Water used (L)</label><input type="number" step="any" min="0" name="water_litres" class="form-control" value="{{ old('water_litres', $entry->water_litres) }}"></div>
                    </div>
                </div>
            </div>

            <div class="col-xl-5">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Who worked</h5><p class="text-muted fs-12 mb-0">Hours, or units for piece work (crates, plots, bags).</p></div>
                    <div class="card-body">
                        <datalist id="staffList">@foreach ($staff as $u)<option value="{{ $u->name }}">@endforeach</datalist>
                        @php($workers = old('workers', $entry->workers?->map(fn ($w) => ['name' => $w->name, 'hours' => $w->hours, 'units' => $w->units])->all() ?? []))
                        @foreach (array_pad($workers, max(4, count($workers) + 1), []) as $i => $w)
                            <div class="row g-1 mb-1"><div class="col-6"><input name="workers[{{ $i }}][name]" list="staffList" class="form-control form-control-sm" value="{{ $w['name'] ?? '' }}" placeholder="Name"></div>
                                <div class="col-3"><input type="number" step="any" min="0" name="workers[{{ $i }}][hours]" class="form-control form-control-sm" value="{{ $w['hours'] ?? '' }}" placeholder="hours"></div>
                                <div class="col-3"><input type="number" step="any" min="0" name="workers[{{ $i }}][units]" class="form-control form-control-sm" value="{{ $w['units'] ?? '' }}" placeholder="units"></div></div>
                        @endforeach
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Inputs used</h5><p class="text-muted fs-12 mb-0">Fertiliser, chemicals, feed, vaccines, fuel… with batch numbers.</p></div>
                    <div class="card-body">
                        @php($inputs = old('inputs', $entry->inputs?->map(fn ($i) => ['item' => $i->item, 'quantity' => $i->quantity, 'unit' => $i->unit, 'batch' => $i->batch])->all() ?? []))
                        @foreach (array_pad($inputs, max(3, count($inputs) + 1), []) as $i => $in)
                            <div class="row g-1 mb-1"><div class="col-5"><input name="inputs[{{ $i }}][item]" class="form-control form-control-sm" value="{{ $in['item'] ?? '' }}" placeholder="Product"></div>
                                <div class="col-2"><input type="number" step="any" min="0" name="inputs[{{ $i }}][quantity]" class="form-control form-control-sm" value="{{ $in['quantity'] ?? '' }}" placeholder="qty"></div>
                                <div class="col-2"><input name="inputs[{{ $i }}][unit]" class="form-control form-control-sm" value="{{ $in['unit'] ?? '' }}" placeholder="unit"></div>
                                <div class="col-3"><input name="inputs[{{ $i }}][batch]" class="form-control form-control-sm" value="{{ $in['batch'] ?? '' }}" placeholder="batch"></div></div>
                        @endforeach
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Photos</h5></div>
                    <div class="card-body"><input type="file" name="photos[]" accept="image/*" multiple class="form-control">
                        @if (! $isNew && $entry->photos->isNotEmpty())<div class="d-flex gap-1 mt-2">@foreach ($entry->photos as $ph)<img src="{{ asset('storage/' . $ph->path) }}" alt="Photo" class="rounded" style="width:48px;height:48px;object-fit:cover">@endforeach</div>@endif</div>
                </div>
                @if ($locked)
                    <div class="card"><div class="card-body"><label class="form-label">Reason for changing a locked day</label><input name="change_reason" class="form-control" required></div></div>
                @endif
                <button class="btn btn-success w-100">{{ $isNew ? 'Save to the diary' : 'Save changes' }}</button>
            </div>
        </div>
    </form>

    @unless ($isNew)
        @can('Delete diary entry')
            <form method="POST" action="{{ route('diary.destroy', $entry) }}" class="mt-3 d-flex gap-2 justify-content-end" onsubmit="return confirm('Delete this entry? It stays in the audit trail.')">@csrf @method('DELETE')
                @if ($locked)<input name="change_reason" class="form-control form-control-sm w-auto" placeholder="Reason" required>@endif
                <button class="btn btn-sm btn-soft-danger">Delete entry</button></form>
        @endcan
        @if ($history->isNotEmpty())
            <div class="card mt-3"><div class="card-header"><h5 class="card-title mb-0">Change history</h5></div>
                <div class="list-group list-group-flush">@foreach ($history as $c)<div class="list-group-item fs-13"><span class="text-muted">{{ $c->created_at->timezone(config('poultrilic.timezone'))->format('j M Y H:i') }} · {{ $c->user?->name }}</span>@if ($c->reason) · {{ $c->reason }}@endif
                    <div class="text-muted">{{ collect($c->changes)->map(fn ($v, $k) => str_replace('_', ' ', $k) . ': ' . ($v[0] ?? '—') . ' → ' . ($v[1] ?? '—'))->implode('; ') }}</div></div>@endforeach</div></div>
        @endif
    @endunless

    <script>
        (function () {
            const season = document.getElementById('seasonSel'), tpl = document.getElementById('templateSel'), date = document.getElementById('entryDate'), late = document.getElementById('lateBox');
            function sync() {
                const sid = season.value;
                document.querySelectorAll('.plot-group').forEach(g => g.style.display = g.dataset.season === sid ? '' : 'none');
                tpl.querySelectorAll('option[data-season]').forEach(o => { o.hidden = o.dataset.season !== sid; if (o.hidden && o.selected) tpl.value = ''; });
            }
            function syncLate() { late.style.display = date.value && date.value < '{{ $today }}' ? '' : 'none'; }
            season.addEventListener('change', sync); date.addEventListener('change', syncLate); sync(); syncLate();
        })();
    </script>
@endsection
