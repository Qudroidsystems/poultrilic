@extends('layouts.page')
@php
    $n = fn ($v) => ($v < -0.004 ? '−' : '') . '₦' . number_format(abs($v));
    $u = auth()->user();
    $actions = ($u->can('Post journals') ? '<a href="' . route('accounts.journals.create') . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> New journal</a> ' : '')
        . '<a href="' . route('accounts.profit-loss') . '" class="btn btn-sm btn-light">Profit & loss</a> <a href="' . route('accounts.balance-sheet') . '" class="btn btn-sm btn-light">Balance sheet</a>';
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-book-2-line', 'title' => 'Accounts',
        'subtitle' => 'Double-entry books kept from the farm\'s own records: every invoice, payment, expense, delivery, store issue and supplier bill posts itself. Use journals only for things the records do not cover, such as opening balances, capital, loans, bank charges and depreciation.',
        'crumbs' => ['Accounts' => null], 'actions' => $actions,
        'pills' => [$lockedUntil ? 'Books closed to ' . \Carbon\Carbon::parse($lockedUntil)->format('j M Y') : 'No months closed yet']])
    @include('accounts._nav')

    <div class="row g-3 mb-3">
        @foreach ($money as $r)
            <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => $r['account']->name, 'value' => $n($r['balance']), 'sub' => 'from the books', 'icon' => 'ri-bank-line', 'tone' => $r['balance'] < 0 ? 'danger' : 'success'])</div>
        @endforeach
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Profit this month', 'value' => $n($month['all']['profit']), 'sub' => $n($month['all']['income']) . ' in · ' . $n($month['all']['expense']) . ' out', 'icon' => 'ri-line-chart-line', 'tone' => $month['all']['profit'] < 0 ? 'danger' : 'info'])</div>
        <div class="col-6 col-xl-3">@include('partials.kpi', ['label' => 'Profit this year', 'value' => $n($year['all']['profit']), 'sub' => 'poultry ' . $n($year['poultry']['profit']) . ' · crops ' . $n($year['crops']['profit']), 'icon' => 'ri-calendar-line', 'tone' => $year['all']['profit'] < 0 ? 'danger' : 'info'])</div>
    </div>

    @if ($money->contains(fn ($r) => $r['balance'] < 0))
        <div class="alert alert-warning fs-13">A cash or bank account shows less than nothing. Usually the opening balance has not been entered yet (New journal › Dr the account, Cr "Opening balances"), or a payment went to the wrong account.</div>
    @endif

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header d-flex"><h5 class="card-title mb-0 flex-grow-1">Checks against the records</h5>
                    @can('Post journals')<form method="POST" action="{{ route('accounts.resync') }}">@csrf<button class="btn btn-sm btn-light"><i class="ri-refresh-line"></i> Re-check postings</button></form>@endcan</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 fs-13">
                        <thead class="table-light"><tr><th>Account</th><th class="text-end">In the books</th><th class="text-end">From the records</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($checks as $c)
                                <tr><td>{{ $c['label'] }}<div class="fs-11 text-muted">{{ $c['note'] }}</div></td><td class="text-end">{{ $n($c['ledger']) }}</td><td class="text-end">{{ $n($c['records']) }}</td>
                                    <td>@if ($c['ok'])<span class="text-success"><i class="ri-checkbox-circle-line"></i> agrees</span>@else<span class="text-danger"><i class="ri-error-warning-line"></i> differs by {{ $n($c['ledger'] - $c['records']) }}</span>@endif</td></tr>
                            @endforeach
                            <tr><td>Trial balance<div class="fs-11 text-muted">every debit has its credit</div></td><td class="text-end">{{ $n($tb['dr']) }}</td><td class="text-end">{{ $n($tb['cr']) }}</td>
                                <td>@if (abs($tb['dr'] - $tb['cr']) < 0.01)<span class="text-success"><i class="ri-checkbox-circle-line"></i> balances</span>@else<span class="text-danger">out by {{ $n($tb['dr'] - $tb['cr']) }}</span>@endif</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer fs-12 text-muted">A difference usually means a record was changed outside the normal pages; "Re-check postings" brings the books back in line with the records (it also runs every night).</div>
            </div>
            <div class="card">
                <div class="card-header d-flex"><h5 class="card-title mb-0 flex-grow-1">Latest entries</h5><a href="{{ route('accounts.journals') }}" class="fs-13">Journal</a></div>
                <ul class="list-group list-group-flush fs-13">
                    @forelse ($recent as $e)
                        <li class="list-group-item d-flex justify-content-between"><span><a href="{{ route('accounts.journal', $e) }}">{{ $e->number }}</a> · {{ $e->entry_date->format('j M') }} · {{ $e->description }}@if ($e->is_adjustment)<span class="badge bg-warning-subtle text-warning ms-1">adjustment</span>@endif</span><span class="text-nowrap">₦{{ number_format($e->total()) }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">No entries yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Where the farm stands today</h5></div>
                <div class="card-body fs-13">
                    <div class="d-flex justify-content-between"><span>Everything the farm has (assets)</span><span>{{ $n($bs['total_assets']) }}</span></div>
                    <div class="d-flex justify-content-between"><span>Everything it owes (liabilities)</span><span>{{ $n($bs['total_liabilities']) }}</span></div>
                    <div class="d-flex justify-content-between fw-semibold border-top pt-1 mt-1"><span>Owner's stake (equity)</span><span>{{ $n($bs['total_equity']) }}</span></div>
                    <div class="fs-11 text-muted mt-2">Only as complete as the records: equipment, buildings, loans and opening bank balances need journals.</div>
                </div>
            </div>
            @can('Close accounting periods')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Close a month</h5></div>
                    <form method="POST" action="{{ route('accounts.lock') }}" class="card-body fs-13">@csrf
                        <p class="mb-2">When a month's figures have been checked (bank statement agreed, stock counted), close it. Closed months never change: a later change to one of their records posts as an adjustment in the first open month.</p>
                        <div class="d-flex gap-1"><input type="month" name="locked_until" class="form-control form-control-sm" value="{{ \Carbon\Carbon::parse($today)->subMonthNoOverflow()->format('Y-m') }}" max="{{ \Carbon\Carbon::parse($today)->subMonthNoOverflow()->format('Y-m') }}">
                            <button name="action" value="close" class="btn btn-sm btn-primary text-nowrap">Close up to this month</button>
                            @if ($lockedUntil)<button name="action" value="reopen" class="btn btn-sm btn-light text-nowrap" onclick="this.form.locked_until.value=''">Reopen all</button>@endif</div>
                    </form>
                </div>
            @endcan
            <div class="card"><div class="card-body fs-13">
                <h6>Getting started</h6>
                <ol class="ps-3 mb-0 text-muted">
                    <li>In the <a href="{{ route('accounts.chart') }}">chart of accounts</a>, rename the bank account to your real bank and add others (a second bank, OPay/Moniepoint) with the payment methods that land in each.</li>
                    <li>Post one opening-balance journal for the day you start: cash and bank balances, equipment, loans, money customers already owed, against "Opening balances".</li>
                    <li>On the Expenses page, choose what each expense was paid from.</li>
                    <li>Each month: agree the bank balance to the bank statement, count the store, then close the month.</li>
                </ol>
            </div></div>
        </div>
    </div>
@endsection
