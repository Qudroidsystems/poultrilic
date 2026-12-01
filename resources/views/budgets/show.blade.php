@extends('layouts.page')
@php use App\Models\Expense; $n = fn ($v) => number_format((float) $v); $mon = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']; $can = auth()->user()->can('Manage budgets'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-pie-chart-2-line', 'title' => $budget->name, 'subtitle' => $budget->year . ' · ' . $budget->status . ' · actual figures from the accounts' . ($c['upTo'] ? ' to end of ' . $mon[$c['upTo'] - 1] : ''),
        'crumbs' => ['Budgets' => route('budgets.index'), $budget->name => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    <div class="row g-3 mb-3">
        <div class="col-md-4">@include('partials.kpi', ['label' => 'Income to date', 'value' => '₦' . $n($c['income']['actual']), 'sub' => 'budget ₦' . $n($c['income']['budget']) . ' · year ₦' . $n($c['income']['year']), 'icon' => 'ri-arrow-down-circle-line', 'tone' => $c['income']['actual'] >= $c['income']['budget'] ? 'success' : 'warning'])</div>
        <div class="col-md-4">@include('partials.kpi', ['label' => 'Spending to date', 'value' => '₦' . $n($c['expense']['actual']), 'sub' => 'budget ₦' . $n($c['expense']['budget']) . ' · year ₦' . $n($c['expense']['year']), 'icon' => 'ri-arrow-up-circle-line', 'tone' => $c['expense']['actual'] <= $c['expense']['budget'] ? 'success' : 'warning'])</div>
        <div class="col-md-4">@include('partials.kpi', ['label' => 'Profit to date', 'value' => '₦' . $n($c['income']['actual'] - $c['expense']['actual']), 'sub' => 'budget ₦' . $n($c['income']['budget'] - $c['expense']['budget']), 'icon' => 'ri-scales-3-line'])</div>
    </div>
    <div class="card"><div class="table-responsive">
        <table class="table table-sm align-middle mb-0 fs-12">
            <thead class="table-light"><tr><th>Account</th>@foreach ($mon as $m)<th class="text-end">{{ $m }}</th>@endforeach<th class="text-end">Budget to date</th><th class="text-end">Actual to date</th><th class="text-end">Difference</th>@if ($can)<th></th>@endif</tr></thead>
            @foreach ($c['rows'] as $i => $r)
                <tr class="{{ $r['bad'] ? 'table-warning' : '' }}"><td class="text-nowrap">{{ $r['account']->code }} {{ $r['account']->name }}{{ $r['enterprise'] ? ' · ' . (Expense::ENTERPRISES[$r['enterprise']] ?? $r['enterprise']) : '' }}{{ $r['line'] ? '' : ' (not budgeted)' }}</td>
                    @foreach (range(0, 11) as $m)<td class="text-end">@if ($r['line'] && $can)<input form="bl{{ $r['line']->id }}" type="number" step="any" name="months[{{ $m }}]" value="{{ $r['budget'][$m] ?: '' }}" class="form-control form-control-sm px-1 text-end" style="width:5.5rem">@else{{ $r['budget'][$m] ? $n($r['budget'][$m]) : '' }}@endif
                        @if ($m < $c['upTo'])<div class="text-muted" style="font-size:10px">{{ $r['actual'][$m] ? $n($r['actual'][$m]) : '–' }}</div>@endif</td>@endforeach
                    <td class="text-end">{{ $n($r['budget_ytd']) }}</td><td class="text-end fw-medium">{{ $n($r['actual_ytd']) }}</td>
                    <td class="text-end {{ $r['bad'] ? 'text-danger fw-semibold' : '' }}">{{ $r['diff'] > 0 ? '+' : '' }}{{ $n($r['diff']) }}{{ $r['pct'] !== null ? ' (' . $r['pct'] . '%)' : '' }}</td>
                    @if ($can)<td class="text-nowrap">@if ($r['line'])<input form="bl{{ $r['line']->id }}" type="hidden" name="ledger_account_id" value="{{ $r['account']->id }}"><input form="bl{{ $r['line']->id }}" type="hidden" name="enterprise" value="{{ $r['enterprise'] }}"><button form="bl{{ $r['line']->id }}" class="btn btn-sm btn-light px-1" title="Save">✓</button><button form="bd{{ $r['line']->id }}" class="btn btn-sm btn-light px-1 text-danger" title="Remove">✗</button>@endif</td>@endif</tr>
            @endforeach
        </table>
    </div><div class="card-footer fs-11 text-muted">Small grey figures under each month are the actuals. Rows in yellow are more than 10% worse than budget to date.</div></div>
    @if ($can)
        @foreach ($c['rows'] as $r)@if ($r['line'])<form method="POST" action="{{ route('budgets.lines.update', $r['line']) }}" id="bl{{ $r['line']->id }}">@csrf @method('PUT')</form><form method="POST" action="{{ route('budgets.lines.destroy', $r['line']) }}" id="bd{{ $r['line']->id }}" onsubmit="return confirm('Remove this line?')">@csrf @method('DELETE')</form>@endif @endforeach
        <div class="row g-3">
            <div class="col-xl-6"><div class="card"><div class="card-header"><h5 class="card-title mb-0">Add a line</h5></div>
                <form method="POST" action="{{ route('budgets.lines.store', $budget) }}" class="card-body row g-2">@csrf
                    <div class="col-7"><select name="ledger_account_id" class="form-select form-select-sm">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->code }} {{ $a->name }}</option>@endforeach</select></div>
                    <div class="col-5"><select name="enterprise" class="form-select form-select-sm"><option value="">All enterprises</option>@foreach (Expense::ENTERPRISES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                    <div class="col-6"><input type="number" step="any" name="annual" class="form-control form-control-sm" placeholder="Year total ₦ (spread evenly)"></div>
                    <div class="col-6"><input name="note" class="form-control form-control-sm" placeholder="Basis, e.g. 2,000 birds × ₦…"></div>
                    <div class="col-12"><button class="btn btn-sm btn-success">Add</button></div>
                </form></div></div>
            <div class="col-xl-6"><div class="card"><div class="card-header"><h5 class="card-title mb-0">Budget</h5></div>
                <form method="POST" action="{{ route('budgets.update', $budget) }}" class="card-body row g-2">@csrf @method('PUT')
                    <div class="col-8"><input name="name" value="{{ $budget->name }}" class="form-control form-control-sm"></div>
                    <div class="col-4"><select name="status" class="form-select form-select-sm"><option value="draft" @selected($budget->status === 'draft')>Draft</option><option value="approved" @selected($budget->status === 'approved')>Approved</option></select></div>
                    <div class="col-12"><textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="Assumptions">{{ $budget->notes }}</textarea></div>
                    <div class="col-12"><button class="btn btn-sm btn-primary">Save</button></div>
                </form>
                <form method="POST" action="{{ route('budgets.last-year', $budget) }}" class="card-footer d-flex gap-1">@csrf<input type="number" step="any" name="uplift" value="0" class="form-control form-control-sm" style="width:6rem"><button class="btn btn-sm btn-light">Fill from last year + %</button></form></div></div>
        </div>
    @endif
@endsection
