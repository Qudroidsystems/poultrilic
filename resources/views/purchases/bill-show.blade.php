@extends('layouts.page')
@php
    use App\Models\SalePayment;
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $u = auth()->user();
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-bill-line', 'title' => $bill->bill_number . ' · ' . $bill->supplier->name,
        'subtitle' => ($bill->supplier_invoice_no ? 'Their invoice ' . $bill->supplier_invoice_no . ' · ' : '') . 'dated ' . $bill->bill_date->format('j M Y') . ($bill->due_on ? ' · due ' . $bill->due_on->format('j M Y') : ''),
        'crumbs' => ['Purchasing' => route('purchases.index'), 'Supplier bills' => route('purchases.bills.index'), $bill->bill_number => null],
        'pills' => array_filter([e($bill->paymentStatus()), $bill->order ? '<a class="text-white" href="' . route('purchases.orders.show', $bill->order) . '">' . e($bill->order->po_number) . '</a>' : null,
            $bill->poster ? 'posted by ' . e($bill->poster->name) : null, $bill->isOverdue($today) ? '<span class="text-warning">overdue</span>' : null])])

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex"><h5 class="card-title mb-0 flex-grow-1">Lines</h5>@if ($bill->status === 'draft')@can('Create purchases')<a href="{{ route('purchases.bills.edit', $bill) }}" class="btn btn-sm btn-soft-primary"><i class="ri-edit-line"></i> Edit</a>@endcan @endif</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Item</th><th>Charged to</th><th class="text-end">Quantity</th><th class="text-end">Price</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            @foreach ($bill->lines as $l)
                                <tr class="{{ isset($checks[$l->id]) ? 'table-warning' : '' }}">
                                    <td>{{ $l->description }}@if (isset($checks[$l->id]))<div class="fs-11 text-danger"><i class="ri-error-warning-line"></i> {{ $checks[$l->id] }}</div>@endif</td>
                                    <td class="fs-13">@if ($l->item)<span class="text-muted">store (charged when issued)</span>@else{{ \App\Models\Expense::ENTERPRISES[$l->enterprise] ?? $l->enterprise }} · {{ \App\Models\Expense::CATEGORIES[$l->category] ?? $l->category }}@endif</td>
                                    <td class="text-end text-nowrap">{{ $q($l->quantity) }} {{ $l->unit }}</td><td class="text-end">₦{{ number_format($l->unit_price, 2) }}</td><td class="text-end">₦{{ number_format($l->amount, 2) }}</td></tr>
                            @endforeach
                        </tbody>
                        <tfoot class="fs-13">
                            @if ($bill->delivery_cost > 0)<tr><td colspan="4" class="text-end">Delivery (expensed as transport)</td><td class="text-end">₦{{ number_format($bill->delivery_cost, 2) }}</td></tr>@endif
                            <tr class="fw-semibold"><td colspan="4" class="text-end">Total</td><td class="text-end">₦{{ number_format($bill->total, 2) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            @if (isset($checks[0]))<div class="alert alert-warning">{{ $checks[0] }}</div>@endif

            @if ($bill->status === 'draft')
                @can('Approve purchases')
                    <form method="POST" action="{{ route('purchases.bills.post', $bill) }}" class="card border-primary card-body">@csrf
                        <h5 class="card-title">Post the bill</h5>
                        <p class="fs-13 mb-2">Posting records that the farm owes ₦{{ number_format($bill->total, 2) }} to {{ $bill->supplier->name }}. If a price differs from what the goods were received at, the stock still in store takes the billed price.</p>
                        @if ($checks)<label class="form-check mb-2"><input type="checkbox" name="accept" value="1" class="form-check-input"> I have checked the flagged lines; post anyway</label>@else<div class="text-success fs-13 mb-2"><i class="ri-checkbox-circle-line"></i> Matches the order and what was received.</div>@endif
                        <div><button class="btn btn-primary btn-sm">Post bill</button></div>
                    </form>
                @endcan
            @elseif ($bill->status === 'void')
                <div class="alert alert-dark">This bill was voided.</div>
            @endif
        </div>
        <div class="col-xl-4">
            @if ($bill->status === 'posted')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Payments</h5></div>
                    <div class="card-body fs-13">
                        @foreach ($bill->payments as $p)
                            <div class="d-flex justify-content-between border-bottom py-1"><span>{{ $p->voucher_number }} · {{ $p->paid_on->format('j M') }} · {{ $p->method_label }}{{ $p->reference ? ' · ' . $p->reference : '' }}</span>
                                <span class="text-nowrap">₦{{ number_format($p->amount, 2) }} @can('Record supplier payment')<form method="POST" action="{{ route('suppliers.payments.destroy', $p) }}" class="d-inline" onsubmit="return confirm('Delete this payment?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm p-0 text-danger"><i class="ri-delete-bin-line"></i></button></form>@endcan</span></div>
                        @endforeach
                        <div class="d-flex justify-content-between pt-1 fw-semibold"><span>Still owed</span><span>₦{{ number_format($bill->balance, 2) }}</span></div>
                    </div>
                    @if ($bill->balance > 0.004)
                        @can('Record supplier payment')
                            <form method="POST" action="{{ route('suppliers.payments.store', $bill->supplier) }}" class="card-footer row g-2">@csrf
                                <input type="hidden" name="supplier_bill_id" value="{{ $bill->id }}">
                                <div class="col-6"><input type="date" name="paid_on" value="{{ $today }}" max="{{ $today }}" class="form-control form-control-sm"></div>
                                <div class="col-6"><input type="number" step="any" min="0" name="amount" value="{{ $bill->balance }}" class="form-control form-control-sm"></div>
                                <div class="col-6"><select name="method" class="form-select form-select-sm">@foreach (SalePayment::METHODS as $k => $l)<option value="{{ $k }}" @selected($k === 'transfer')>{{ $l }}</option>@endforeach</select></div>
                                <div class="col-6"><input name="reference" class="form-control form-control-sm" placeholder="Bank reference"></div>
                                <div class="col-12"><button class="btn btn-success btn-sm">Record payment</button></div>
                            </form>
                            @if ($advances->isNotEmpty())
                                <form method="POST" action="{{ route('purchases.bills.advance', $bill) }}" class="card-footer d-flex gap-1">@csrf
                                    <select name="payment_id" class="form-select form-select-sm">@foreach ($advances as $a)<option value="{{ $a->id }}">{{ $a->voucher_number }} · ₦{{ number_format($a->amount) }} paid {{ $a->paid_on->format('j M') }}</option>@endforeach</select>
                                    <button class="btn btn-sm btn-light text-nowrap">Use advance</button></form>
                            @endif
                        @endcan
                    @endif
                </div>
                @if ($bill->payments->isEmpty())@can('Approve purchases')
                    <form method="POST" action="{{ route('purchases.bills.void', $bill) }}" onsubmit="return confirm('Void this bill? Its expenses are removed.')">@csrf<button class="btn btn-sm btn-soft-danger">Void bill</button></form>
                @endcan @endif
            @endif
            <div class="card mt-3"><div class="card-body fs-13">
                <h6><a href="{{ route('suppliers.show', $bill->supplier) }}">{{ $bill->supplier->name }}</a></h6>
                @if ($bill->supplier->bank_name)<div>{{ $bill->supplier->bank_name }} · {{ $bill->supplier->account_name }}</div><div class="font-monospace">{{ $bill->supplier->account_number }}</div>@endif
                <div>{{ $bill->supplier->termsLabel() }}</div>
                @if ($bill->notes)<div class="mt-2 text-muted">{{ $bill->notes }}</div>@endif
            </div></div>
        </div>
    </div>
@endsection
