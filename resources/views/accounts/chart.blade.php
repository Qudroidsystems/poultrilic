@extends('layouts.page')
@php $n = fn ($v) => ($v < -0.004 ? '−' : '') . '₦' . number_format(abs($v), 2); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-list-ordered', 'title' => 'Chart of accounts', 'subtitle' => 'The accounts the books are kept in. Accounts used by automatic postings can be renamed but not removed or moved to another type.', 'crumbs' => ['Accounts' => route('accounts.index'), 'Chart of accounts' => null]])
    @include('accounts._nav')
    <div class="row g-3">
        <div class="col-xl-8">
            @foreach (\App\Models\LedgerAccount::TYPES as $type => $label)
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">{{ $label }}</h5></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 fs-13">
                            <thead class="table-light"><tr><th style="width:70px">Code</th><th>Account</th><th class="text-end">Balance today</th>@can('Manage chart of accounts')<th style="width:40px"></th>@endcan</tr></thead>
                            <tbody>
                                @foreach ($accounts->get($type, collect()) as $a)
                                    <tr class="{{ $a->active ? '' : 'text-muted' }}">
                                        <td>{{ $a->code }}</td>
                                        <td><a href="{{ route('accounts.ledger', $a) }}">{{ $a->name }}</a>
                                            @if ($a->is_money)<span class="badge bg-success-subtle text-success ms-1">money</span>@endif
                                            @if ($a->system_key)<span class="badge bg-light text-muted ms-1" title="Used by automatic postings">auto</span>@endif
                                            @if ($a->methods)<div class="fs-11 text-muted">receives: {{ collect($a->methods)->map(fn ($m) => $methods[$m] ?? $m)->implode(', ') }}</div>@endif
                                            @if ($a->description)<div class="fs-11 text-muted">{{ $a->description }}</div>@endif</td>
                                        <td class="text-end">{{ isset($bal[$a->id]) && abs($bal[$a->id]['balance']) >= 0.005 ? $n($bal[$a->id]['balance']) : '—' }}</td>
                                        @can('Manage chart of accounts')<td><a href="#edit{{ $a->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a></td>@endcan
                                    </tr>
                                    @can('Manage chart of accounts')
                                        <tr class="collapse" id="edit{{ $a->id }}"><td colspan="4">
                                            <form method="POST" action="{{ route('accounts.chart.update', $a) }}" class="row g-1 align-items-center">@csrf @method('PUT')
                                                <div class="col-2"><input name="code" value="{{ $a->code }}" class="form-control form-control-sm"></div>
                                                <div class="col-4"><input name="name" value="{{ $a->name }}" class="form-control form-control-sm"></div>
                                                <div class="col-2"><select name="type" class="form-select form-select-sm" @disabled($a->system_key)>@foreach (\App\Models\LedgerAccount::TYPES as $k => $l)<option value="{{ $k }}" @selected($a->type === $k)>{{ $l }}</option>@endforeach</select>@if ($a->system_key)<input type="hidden" name="type" value="{{ $a->type }}">@endif</div>
                                                <div class="col-4"><input name="description" value="{{ $a->description }}" class="form-control form-control-sm" placeholder="Description"></div>
                                                @if ($a->type === 'asset')
                                                    <div class="col-12 d-flex flex-wrap gap-3 fs-12"><label class="form-check"><input type="checkbox" name="is_money" value="1" class="form-check-input" @checked($a->is_money)> cash / bank / mobile money</label>
                                                        @foreach ($methods as $mk => $ml)<label class="form-check"><input type="checkbox" name="methods[]" value="{{ $mk }}" class="form-check-input" @checked(in_array($mk, (array) $a->methods))> {{ $ml }} payments land here</label>@endforeach</div>
                                                @endif
                                                <div class="col-12 d-flex gap-3 align-items-center">@unless ($a->system_key)<input type="hidden" name="active" value="0"><label class="form-check fs-12"><input type="checkbox" name="active" value="1" class="form-check-input" @checked($a->active)> active</label>@endunless<button class="btn btn-sm btn-primary">Save</button></div>
                                            </form></td></tr>
                                    @endcan
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="col-xl-4">
            @can('Manage chart of accounts')
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Add an account</h5></div>
                    <form method="POST" action="{{ route('accounts.chart.store') }}" class="card-body row g-2">@csrf
                        <div class="col-4"><label class="form-label">Code</label><input name="code" class="form-control form-control-sm" placeholder="1020" required></div>
                        <div class="col-8"><label class="form-label">Name</label><input name="name" class="form-control form-control-sm" placeholder="e.g. Moniepoint account" required></div>
                        <div class="col-12"><label class="form-label">Type</label><select name="type" class="form-select form-select-sm">@foreach (\App\Models\LedgerAccount::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                        <div class="col-12"><label class="form-check"><input type="checkbox" name="is_money" value="1" class="form-check-input"> This is cash, a bank or mobile money account</label></div>
                        <div class="col-12 fs-12">@foreach ($methods as $mk => $ml)<label class="form-check form-check-inline"><input type="checkbox" name="methods[]" value="{{ $mk }}" class="form-check-input"> {{ $ml }}</label>@endforeach<div class="text-muted">Payment methods that land in it (moves them from their current account).</div></div>
                        <div class="col-12"><input name="description" class="form-control form-control-sm" placeholder="Description"></div>
                        <div class="col-12"><button class="btn btn-success btn-sm">Add account</button></div>
                    </form></div>
            @endcan
        </div>
    </div>
@endsection
