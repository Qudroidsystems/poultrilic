@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-book-2-line', 'title' => 'New journal',
        'subtitle' => 'For what the farm records do not post themselves: opening balances, money the owner puts in or takes out, loans, bank charges and interest, transfers between cash and bank, equipment bought and depreciation.',
        'crumbs' => ['Accounts' => route('accounts.index'), 'Journal' => route('accounts.journals'), 'New' => null]])
    @include('accounts._nav')
    <form method="POST" action="{{ route('accounts.journals.store') }}" class="card" id="jForm">@csrf
        <div class="card-body row g-2">
            <div class="col-md-3"><label class="form-label">Date</label><input type="date" name="entry_date" value="{{ old('entry_date', $today) }}" min="{{ $firstOpen > '1900-01-01' ? $firstOpen : '' }}" max="{{ $today }}" class="form-control" required></div>
            <div class="col-md-9"><label class="form-label">Description</label><input name="description" value="{{ old('description') }}" class="form-control" placeholder="e.g. Opening balances at 1 Dec 2026 / Bank charges for November / Cash banked" required></div>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0" id="jLines">
                <thead class="table-light"><tr><th style="min-width:240px">Account</th><th>Details</th><th style="width:130px">Enterprise</th><th style="width:160px">Customer / supplier</th><th style="width:130px">Debit</th><th style="width:130px">Credit</th></tr></thead>
                <tbody>
                    @for ($i = 0; $i < max(4, count(old('lines', []))); $i++)
                        <tr><td><select name="lines[{{ $i }}][ledger_account_id]" class="form-select form-select-sm"><option value="">—</option>@foreach ($accounts as $a)<option value="{{ $a->id }}" @selected(old("lines.$i.ledger_account_id") == $a->id)>{{ $a->label() }}</option>@endforeach</select></td>
                            <td><input name="lines[{{ $i }}][memo]" value="{{ old("lines.$i.memo") }}" class="form-control form-control-sm"></td>
                            <td><select name="lines[{{ $i }}][enterprise]" class="form-select form-select-sm"><option value="">—</option>@foreach ($enterprises as $k => $e)<option value="{{ $k }}" @selected(old("lines.$i.enterprise") === $k)>{{ $e }}</option>@endforeach</select></td>
                            <td><select name="lines[{{ $i }}][customer_id]" class="form-select form-select-sm mb-1"><option value="">customer…</option>@foreach ($customers as $c)<option value="{{ $c->id }}" @selected(old("lines.$i.customer_id") == $c->id)>{{ $c->name }}</option>@endforeach</select>
                                <select name="lines[{{ $i }}][supplier_id]" class="form-select form-select-sm"><option value="">supplier…</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old("lines.$i.supplier_id") == $s->id)>{{ $s->name }}</option>@endforeach</select></td>
                            <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][debit]" value="{{ old("lines.$i.debit") }}" class="form-control form-control-sm dr"></td>
                            <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][credit]" value="{{ old("lines.$i.credit") }}" class="form-control form-control-sm cr"></td></tr>
                    @endfor
                </tbody>
                <tfoot><tr class="fw-semibold"><td colspan="4" class="text-end"><button type="button" class="btn btn-sm btn-link" id="addRow">+ line</button> Totals <span id="diff" class="ms-2"></span></td><td id="tdr">0.00</td><td id="tcr">0.00</td></tr></tfoot>
            </table>
        </div>
        <div class="card-footer d-flex gap-2"><button class="btn btn-success">Post journal</button><span class="fs-12 text-muted align-self-center">Debits must equal credits. Assets and expenses go up with a debit; liabilities, equity and income go up with a credit.</span></div>
    </form>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tb = document.querySelector('#jLines tbody');
    const sum = cls => [...tb.querySelectorAll('.' + cls)].reduce((t, i) => t + (parseFloat(i.value) || 0), 0);
    function totals() {
        const d = sum('dr'), c = sum('cr');
        document.getElementById('tdr').textContent = d.toLocaleString('en-NG', {minimumFractionDigits: 2});
        document.getElementById('tcr').textContent = c.toLocaleString('en-NG', {minimumFractionDigits: 2});
        const el = document.getElementById('diff');
        el.textContent = Math.abs(d - c) < 0.005 ? (d > 0 ? '✓ balanced' : '') : 'out by ' + Math.abs(d - c).toLocaleString('en-NG', {minimumFractionDigits: 2});
        el.className = 'ms-2 ' + (Math.abs(d - c) < 0.005 ? 'text-success' : 'text-danger');
    }
    tb.addEventListener('input', totals);
    document.getElementById('addRow').addEventListener('click', () => {
        const n = tb.children.length, tr = tb.children[0].cloneNode(true);
        tr.querySelectorAll('[name]').forEach(el => { el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + n + ']'); el.value = ''; });
        tb.appendChild(tr);
    });
    totals();
});
</script>
@endpush
