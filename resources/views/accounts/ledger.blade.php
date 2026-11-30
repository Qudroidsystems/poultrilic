@extends('layouts.page')
@php $n = fn ($v) => ($v < -0.004 ? '−' : '') . number_format(abs($v), 2); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-book-open-line', 'title' => $account->label(), 'subtitle' => \App\Models\LedgerAccount::TYPES[$account->type] . ($account->description ? ' · ' . $account->description : ''),
        'crumbs' => ['Accounts' => route('accounts.index'), 'Chart of accounts' => route('accounts.chart'), $account->code => null]])
    @include('accounts._nav')
    <div class="card">
        <div class="card-header"><form method="GET" class="d-flex flex-wrap gap-1">
            <select class="form-select form-select-sm w-auto" onchange="location = this.value">@foreach ($accounts as $a)<option value="{{ route('accounts.ledger', [$a, 'from' => $from, 'to' => $to]) }}" @selected($a->id === $account->id)>{{ $a->label() }}</option>@endforeach</select>
            <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm w-auto"><input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm w-auto"><button class="btn btn-sm btn-light"><i class="ri-search-line"></i></button></form></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 fs-13">
                <thead class="table-light"><tr><th>Date</th><th>Entry</th><th>Details</th><th>Who</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Balance</th></tr></thead>
                <tbody>
                    <tr class="table-light"><td colspan="6">Balance at the start</td><td class="text-end">{{ $n($data['opening']) }}</td></tr>
                    @forelse ($data['rows'] as $r)
                        @php $l = $r['line']; @endphp
                        <tr><td class="text-nowrap">{{ $l->entry->entry_date->format('j M Y') }}</td><td><a href="{{ route('accounts.journal', $l->entry) }}">{{ $l->entry->number }}</a></td>
                            <td>@if ($l->entry->source_url)<a href="{{ $l->entry->source_url }}" class="text-body">{{ $l->entry->description }}</a>@else{{ $l->entry->description }}@endif @if ($l->memo && $l->memo !== $l->entry->description)<span class="text-muted"> · {{ $l->memo }}</span>@endif</td>
                            <td>{{ $l->customer?->name ?? $l->supplier?->name }}</td>
                            <td class="text-end">{{ $l->debit ? number_format($l->debit, 2) : '' }}</td><td class="text-end">{{ $l->credit ? number_format($l->credit, 2) : '' }}</td><td class="text-end">{{ $n($r['balance']) }}</td></tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-3">Nothing in this period.</td></tr>
                    @endforelse
                    <tr class="fw-semibold"><td colspan="6">Balance at {{ \Carbon\Carbon::parse($to)->format('j M Y') }}</td><td class="text-end">₦{{ $n($data['closing']) }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection
