@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-book-2-line', 'title' => $entry->number, 'subtitle' => $entry->entry_date->format('j M Y') . ' · ' . $entry->description,
        'crumbs' => ['Accounts' => route('accounts.index'), 'Journal' => route('accounts.journals'), $entry->number => null],
        'actions' => $entry->source_url ? '<a href="' . $entry->source_url . '" class="btn btn-sm btn-light"><i class="ri-external-link-line"></i> Open the record</a>' : '',
        'pills' => array_filter([$entry->isManual() ? 'manual journal' . ($entry->creator ? ' by ' . e($entry->creator->name) : '') : 'posted automatically', $entry->is_adjustment ? 'adjustment to a closed month' : null, $locked ? 'month closed' : null])])
    @include('accounts._nav')
    @if ($entry->reverses)<div class="alert alert-info">This reverses <a href="{{ route('accounts.journal', $entry->reverses) }}">{{ $entry->reverses->number }}</a>.</div>@endif
    @if ($reversedBy)<div class="alert alert-secondary">Reversed by <a href="{{ route('accounts.journal', $reversedBy) }}">{{ $reversedBy->number }}</a>.</div>@endif
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light"><tr><th>Account</th><th>Details</th><th>Enterprise</th><th>Customer / supplier</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
                <tbody>
                    @foreach ($entry->lines as $l)
                        <tr><td><a href="{{ route('accounts.ledger', $l->account) }}">{{ $l->account->label() }}</a></td><td>{{ $l->memo }}</td><td>{{ $l->enterprise ? (\App\Models\Expense::ENTERPRISES[$l->enterprise] ?? $l->enterprise) : '' }}</td>
                            <td>{{ $l->customer?->name ?? $l->supplier?->name }}</td><td class="text-end">{{ $l->debit ? number_format($l->debit, 2) : '' }}</td><td class="text-end">{{ $l->credit ? number_format($l->credit, 2) : '' }}</td></tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="fw-semibold"><td colspan="4" class="text-end">Total</td><td class="text-end">{{ number_format($entry->lines->sum('debit'), 2) }}</td><td class="text-end">{{ number_format($entry->lines->sum('credit'), 2) }}</td></tr></tfoot>
            </table>
        </div>
    </div>
    @if ($entry->isManual() && ! $entry->reverses_id && ! $reversedBy)
        @can('Post journals')
            <form method="POST" action="{{ route('accounts.journals.reverse', $entry) }}" onsubmit="return confirm('Post a reversing journal dated today?')">@csrf<button class="btn btn-sm btn-soft-danger">Reverse this journal</button>
                <span class="fs-12 text-muted ms-2">Journals are never edited or deleted; a reversal cancels it and you can post a corrected one.</span></form>
        @endcan
    @endif
@endsection
