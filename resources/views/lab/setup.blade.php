@extends('layouts.page')
@php use App\Models\LabTestType as LT; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-settings-3-line', 'title' => 'Lab test types',
        'subtitle' => 'Each test type lists what the lab measures and the usual range for each. Results outside the range are flagged. Starter ranges are typical guidelines: check them against your lab and agronomist or vet.',
        'crumbs' => ['Lab tests' => route('lab.index'), 'Test types' => null],
        'actions' => '<form method="POST" action="' . route('lab.starter') . '" class="d-inline">' . csrf_field() . '<button class="btn btn-sm btn-success"><i class="ri-magic-line"></i> Add starter test types</button></form>'])
    @foreach ($types as $t)
        <div class="card">
            <div class="card-header d-flex justify-content-between"><h5 class="card-title mb-0">{{ $t->name }} <span class="fs-12 text-muted">{{ LT::KINDS[$t->sample_kind] }}{{ $t->active ? '' : ' · not in use' }}</span></h5><a href="#ty{{ $t->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a></div>
            <form method="POST" action="{{ route('lab.types.update', $t) }}" class="card-body row g-1 collapse border-bottom" id="ty{{ $t->id }}">@csrf @method('PUT')
                <div class="col-md-4"><input name="name" value="{{ $t->name }}" class="form-control form-control-sm" required></div>
                <div class="col-md-3"><select name="sample_kind" class="form-select form-select-sm">@foreach (LT::KINDS as $k => $l)<option value="{{ $k }}" @selected($t->sample_kind === $k)>{{ $l }}</option>@endforeach</select></div>
                <div class="col-md-5"><input name="notes" value="{{ $t->notes }}" class="form-control form-control-sm" placeholder="Notes"></div>
                <div class="col-12"><input type="hidden" name="active" value="0"><label class="form-check form-check-inline fs-12"><input type="checkbox" name="active" value="1" class="form-check-input" @checked($t->active)> in use</label><button class="btn btn-sm btn-primary">Save</button></div>
            </form>
            <table class="table table-sm align-middle mb-0 fs-13">
                <thead class="table-light"><tr><th>Parameter</th><th>Unit</th><th>Min</th><th>Max</th><th>Text</th><th>Note</th><th></th></tr></thead>
                @foreach ($t->parameters as $p)
                    @php $fid = 'pp' . $p->id; @endphp
                    <tr><td><input form="{{ $fid }}" name="name" value="{{ $p->name }}" class="form-control form-control-sm" required></td><td><input form="{{ $fid }}" name="unit" value="{{ $p->unit }}" class="form-control form-control-sm"></td>
                        <td><input form="{{ $fid }}" type="number" step="any" name="min_ok" value="{{ $p->min_ok }}" class="form-control form-control-sm"></td><td><input form="{{ $fid }}" type="number" step="any" name="max_ok" value="{{ $p->max_ok }}" class="form-control form-control-sm"></td>
                        <td><input form="{{ $fid }}" type="checkbox" name="is_text" value="1" class="form-check-input" @checked($p->is_text)></td><td><input form="{{ $fid }}" name="notes" value="{{ $p->notes }}" class="form-control form-control-sm"></td>
                        <td><input form="{{ $fid }}" type="hidden" name="sort" value="{{ $p->sort }}"><button form="{{ $fid }}" class="btn btn-sm btn-light">Save</button></td></tr>
                @endforeach
                @php $nid = 'np' . $t->id; @endphp
                <tr><td><input form="{{ $nid }}" name="name" class="form-control form-control-sm" placeholder="New parameter" required></td><td><input form="{{ $nid }}" name="unit" class="form-control form-control-sm"></td>
                    <td><input form="{{ $nid }}" type="number" step="any" name="min_ok" class="form-control form-control-sm"></td><td><input form="{{ $nid }}" type="number" step="any" name="max_ok" class="form-control form-control-sm"></td>
                    <td><input form="{{ $nid }}" type="checkbox" name="is_text" value="1" class="form-check-input"></td><td><input form="{{ $nid }}" name="notes" class="form-control form-control-sm"></td><td><button form="{{ $nid }}" class="btn btn-sm btn-success">Add</button></td></tr>
            </table>
            @foreach ($t->parameters as $p)<form method="POST" action="{{ route('lab.parameters.update', $p) }}" id="pp{{ $p->id }}">@csrf @method('PUT')</form>@endforeach
            <form method="POST" action="{{ route('lab.parameters.store', $t) }}" id="np{{ $t->id }}">@csrf</form>
        </div>
    @endforeach
    <form method="POST" action="{{ route('lab.types.store') }}" class="card card-body row g-1 flex-row">@csrf
        <div class="col-md-5"><input name="name" class="form-control form-control-sm" placeholder="New test type, e.g. Leaf analysis (tomato)" required></div>
        <div class="col-md-3"><select name="sample_kind" class="form-select form-select-sm">@foreach (LT::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-sm btn-success w-100">Add test type</button></div>
    </form>
@endsection
