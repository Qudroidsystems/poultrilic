@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-book-2-line', 'title' => 'Journal', 'subtitle' => 'Every entry in the books, newest first. Automatic entries link back to the record they came from.',
        'crumbs' => ['Accounts' => route('accounts.index'), 'Journal' => null],
        'actions' => auth()->user()->can('Post journals') ? '<a href="' . route('accounts.journals.create') . '" class="btn btn-sm btn-success"><i class="ri-add-line"></i> New journal</a>' : ''])
    @include('accounts._nav')
    <div class="card">
        <div class="card-header"><form method="GET" class="d-flex flex-wrap gap-1">
            <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm w-auto"><input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm w-auto">
            <select name="kind" class="form-select form-select-sm w-auto"><option value="">All entries</option><option value="manual" @selected(request('kind') === 'manual')>Manual journals</option><option value="adjustments" @selected(request('kind') === 'adjustments')>Adjustments to closed months</option></select>
            <input name="q" value="{{ request('q') }}" class="form-control form-control-sm w-auto" placeholder="Search"><button class="btn btn-sm btn-light"><i class="ri-search-line"></i></button></form></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 fs-13">
                <thead class="table-light"><tr><th>Entry</th><th>Date</th><th>Description</th><th>Accounts</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                    @forelse ($entries as $e)
                        <tr><td class="text-nowrap"><a href="{{ route('accounts.journal', $e) }}">{{ $e->number }}</a></td><td class="text-nowrap">{{ $e->entry_date->format('j M Y') }}</td>
                            <td>{{ $e->description }}@if ($e->isManual())<span class="badge bg-info-subtle text-info ms-1">manual</span>@endif @if ($e->is_adjustment)<span class="badge bg-warning-subtle text-warning ms-1">adjustment</span>@endif</td>
                            <td class="fs-12 text-muted">{{ $e->lines->map(fn ($l) => ($l->debit > 0 ? 'Dr ' : 'Cr ') . $l->account->name)->unique()->implode(' · ') }}</td>
                            <td class="text-end">₦{{ number_format($e->total(), 2) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No entries in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($entries->hasPages())<div class="card-footer">{{ $entries->links() }}</div>@endif
    </div>
@endsection
