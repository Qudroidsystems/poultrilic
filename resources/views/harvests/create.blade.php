@extends('layouts.page')
@php $today = \App\Services\DiaryRecorder::today(); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-shopping-basket-2-line', 'title' => 'Record harvest',
        'subtitle' => $season->name . ' · weigh each plot by grade in kg. Each plot and grade becomes a numbered lot with a QR label, and the pick goes into the daily diary.',
        'crumbs' => ['Crops' => route('crops.index'), $season->name => route('crops.seasons.show', $season), 'Record harvest' => null]])

    <form method="POST" action="{{ route('harvests.store', $season) }}">@csrf
        <div class="card">
            <div class="card-body row g-2">
                <div class="col-md-3"><label class="form-label">Harvest date</label><input type="date" name="harvest_date" id="hDate" max="{{ $today }}" class="form-control" value="{{ old('harvest_date', $today) }}" required></div>
                <div class="col-md-3"><label class="form-label">Store in</label><select name="storage_unit_id" class="form-select"><option value="">—</option>@foreach ($stores as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                <div class="col-md-6" id="lateBox" style="display:none"><label class="form-label text-warning">Why is this recorded after the day?</label><input name="late_reason" class="form-control" value="{{ old('late_reason') }}"></div>
                @if ($phi->contains(fn ($s) => $s['phi']))
                    <div class="col-12"><div class="alert alert-warning mb-2 fs-13"><i class="ri-timer-line"></i> <strong>Still inside a spray waiting period:</strong>
                        {{ $phi->filter(fn ($s) => $s['phi'])->map(fn ($s) => $s['plot']->label . ' until ' . $s['phi']->harvest_allowed_from->format('D j M') . ' (' . $s['phi']->item->name . ')')->implode('; ') }}.
                        Do not pick these plots. If they were picked anyway, record it honestly and say why: the produce goes on hold and cannot be sold.</div>
                        <label class="form-label">Why were plots picked inside the waiting period? <span class="text-muted">(only if they were)</span></label><input name="phi_reason" class="form-control" value="{{ old('phi_reason') }}"></div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Kg by plot and grade</h5><p class="text-muted fs-12 mb-0">Leave plots that were not picked empty. Crate net weight: {{ $season->crate_kg ?: $season->crop->crate_kg }} kg (change it on the season). The fruit sample (number of fruits and their total grams) gives the average fruit weight.</p></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Plot</th><th>Variety</th>@foreach ($grades as $g)<th style="width:100px">{{ $g }} (kg)</th>@endforeach<th style="width:90px">Crates</th><th style="width:100px">Sample fruits</th><th style="width:110px">Sample grams</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                        @foreach ($season->plots as $i => $p)
                            <tr class="h-row {{ isset($phi[$p->id]) && $phi[$p->id]['phi'] ? 'table-warning' : '' }}">
                                <td class="fw-medium">{{ $p->label }}@if (isset($phi[$p->id]) && $phi[$p->id]['phi'])<div class="fs-11 text-warning"><i class="ri-timer-line"></i> wait until {{ $phi[$p->id]['phi']->harvest_allowed_from->format('j M') }}</div>@endif<input type="hidden" name="rows[{{ $i }}][plot_id]" value="{{ $p->id }}"></td>
                                <td class="fs-13">{{ $p->variety?->name }}</td>
                                @foreach ($grades as $g)<td><input type="number" step="any" min="0" name="rows[{{ $i }}][grades][{{ $g }}]" class="form-control form-control-sm kg" value="{{ old("rows.$i.grades.$g") }}"></td>@endforeach
                                <td><input type="number" step="any" min="0" name="rows[{{ $i }}][crates]" class="form-control form-control-sm" value="{{ old("rows.$i.crates") }}"></td>
                                <td><input type="number" min="1" name="rows[{{ $i }}][sample_fruits]" class="form-control form-control-sm" value="{{ old("rows.$i.sample_fruits") }}"></td>
                                <td><input type="number" step="any" min="0" name="rows[{{ $i }}][sample_grams]" class="form-control form-control-sm" value="{{ old("rows.$i.sample_grams") }}"></td>
                                <td class="text-end fw-semibold row-total">0</td>
                            </tr>
                        @endforeach
                        <tr class="table-light fw-semibold"><td colspan="{{ 2 + count($grades) + 3 }}">Total</td><td class="text-end" id="grandTotal">0 kg</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-xl-6">
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Who picked</h5><p class="text-muted fs-12 mb-0">Hours, or crates picked for piece-rate pickers.</p></div>
                    <div class="card-body"><datalist id="staffList">@foreach ($staff as $u)<option value="{{ $u->name }}">@endforeach</datalist>
                        @for ($i = 0; $i < 5; $i++)
                            <div class="row g-1 mb-1"><div class="col-6"><input name="workers[{{ $i }}][name]" list="staffList" class="form-control form-control-sm" value="{{ old("workers.$i.name") }}" placeholder="Name"></div>
                                <div class="col-3"><input type="number" step="any" min="0" name="workers[{{ $i }}][hours]" class="form-control form-control-sm" value="{{ old("workers.$i.hours") }}" placeholder="hours"></div>
                                <div class="col-3"><input type="number" step="any" min="0" name="workers[{{ $i }}][units]" class="form-control form-control-sm" value="{{ old("workers.$i.units") }}" placeholder="crates"></div></div>
                        @endfor
                    </div>
                </div>
            </div>
            <div class="col-xl-6">
                <div class="card"><div class="card-body"><label class="form-label">Notes</label><textarea name="notes" rows="3" class="form-control" placeholder="Condition, ripeness stage, anything unusual">{{ old('notes') }}</textarea>
                    <button class="btn btn-success w-100 mt-3">Save harvest and create lots</button></div></div>
            </div>
        </div>
    </form>
    <script>
        (function () {
            const fmt = n => (Math.round(n * 100) / 100).toLocaleString();
            function sum() { let g = 0; document.querySelectorAll('.h-row').forEach(r => { let t = 0; r.querySelectorAll('.kg').forEach(i => t += parseFloat(i.value) || 0); r.querySelector('.row-total').textContent = fmt(t); g += t; }); document.getElementById('grandTotal').textContent = fmt(g) + ' kg'; }
            document.querySelectorAll('.kg').forEach(i => i.addEventListener('input', sum)); sum();
            const d = document.getElementById('hDate'), late = document.getElementById('lateBox');
            const sync = () => late.style.display = d.value && d.value < '{{ $today }}' ? '' : 'none'; d.addEventListener('change', sync); sync();
        })();
    </script>
@endsection
