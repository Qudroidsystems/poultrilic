@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-scales-3-line', 'title' => 'Trial balance', 'subtitle' => 'Every account\'s balance at a date. Debits and credits must agree.',
        'crumbs' => ['Accounts' => route('accounts.index'), 'Trial balance' => null],
        'actions' => '<a href="' . route('accounts.trial-balance', ['as_at' => $asAt, 'format' => 'csv']) . '" class="btn btn-sm btn-light"><i class="ri-file-excel-2-line"></i> CSV for the accountant</a>'])
    @include('accounts._nav')
    <div class="card">
        <div class="card-header"><form method="GET" class="d-flex gap-1"><label class="align-self-center fs-13 me-1">As at</label><input type="date" name="as_at" value="{{ $asAt }}" class="form-control form-control-sm w-auto"><button class="btn btn-sm btn-light"><i class="ri-search-line"></i></button></form></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th style="width:80px">Code</th><th>Account</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
                <tbody>
                    @foreach ($tb['rows'] as $r)
                        <tr><td>{{ $r['account']->code }}</td><td><a href="{{ route('accounts.ledger', [$r['account'], 'to' => $asAt]) }}">{{ $r['account']->name }}</a></td>
                            <td class="text-end">{{ $r['dr'] ? number_format($r['dr'], 2) : '' }}</td><td class="text-end">{{ $r['cr'] ? number_format($r['cr'], 2) : '' }}</td></tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="fw-semibold {{ abs($tb['dr'] - $tb['cr']) < 0.01 ? '' : 'text-danger' }}"><td colspan="2" class="text-end">Totals</td><td class="text-end">{{ number_format($tb['dr'], 2) }}</td><td class="text-end">{{ number_format($tb['cr'], 2) }}</td></tr></tfoot>
            </table>
        </div>
    </div>
@endsection
