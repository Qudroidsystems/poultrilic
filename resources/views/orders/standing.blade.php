@extends('layouts.page')
@php
    use App\Models\Order;
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $actions = auth()->user()->can('Create orders') ? '<form method="POST" action="' . route('orders.standing.run') . '" class="d-inline">' . csrf_field() . '<button class="btn btn-sm btn-success"><i class="ri-play-line"></i> Create due orders now</button></form>' : '';
    $freq = [1 => 'Every day', 7 => 'Every week', 14 => 'Every 2 weeks', 28 => 'Every 4 weeks'];
@endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-repeat-line', 'title' => 'Standing orders',
        'subtitle' => 'Customers who take the same thing on a schedule. Each morning at 5:30 the orders that are due are created as drafts, ready to confirm. Nothing is reserved or invoiced until you confirm.',
        'crumbs' => ['Order book' => route('orders.index'), 'Standing orders' => null], 'actions' => $actions])

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Customer</th><th>Products</th><th>How often</th><th>Next delivery</th><th class="text-end">Orders made</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($standing as $so)
                                <tr class="{{ $so->active ? '' : 'text-muted' }}">
                                    <td><a href="{{ route('customers.show', $so->customer) }}">{{ $so->customer->name }}</a>@unless ($so->active)<span class="badge bg-light text-muted ms-1">paused</span>@endunless
                                        @if ($so->notes)<div class="fs-11 text-muted">{{ $so->notes }}</div>@endif</td>
                                    <td class="fs-13">{{ collect($so->lines)->map(fn ($l) => $q($l['quantity']) . ' ' . ($productNames[$l['product_id']] ?? '?') . (($l['grade'] ?? null) ? ' (' . $l['grade'] . ')' : '') . (isset($l['unit_price']) && $l['unit_price'] !== null ? ' @ ₦' . number_format($l['unit_price']) : ''))->implode(', ') }}</td>
                                    <td class="fs-13">{{ $so->frequencyLabel() }}<div class="fs-11 text-muted">order made {{ $so->lead_days }} day(s) before · {{ Order::METHODS[$so->delivery_method] }}</div></td>
                                    <td class="fs-13 text-nowrap">{{ $so->next_on->format('D j M') }}@if ($so->ends_on)<div class="fs-11 text-muted">until {{ $so->ends_on->format('j M Y') }}</div>@endif
                                        @if ($so->isDue($today))<div class="fs-11 text-warning">due now</div>@endif</td>
                                    <td class="text-end"><a href="{{ route('orders.index', ['status' => 'all', 'customer' => $so->customer_id]) }}">{{ $so->orders_count }}</a></td>
                                    <td class="text-end text-nowrap">
                                        @can('Create orders')
                                            <form method="POST" action="{{ route('orders.standing.update', $so) }}" class="d-inline">@csrf @method('PUT')<input type="hidden" name="toggle" value="1"><button class="btn btn-sm btn-light">{{ $so->active ? 'Pause' : 'Resume' }}</button></form>
                                            <form method="POST" action="{{ route('orders.standing.destroy', $so) }}" class="d-inline" onsubmit="return confirm('Remove this standing order?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger"><i class="ri-delete-bin-line"></i></button></form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">No standing orders yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            @can('Create orders')
                <div class="card">
                    <div class="card-header"><h5 class="card-title mb-0">Add a standing order</h5></div>
                    <form method="POST" action="{{ route('orders.standing.store') }}" class="card-body row g-2">@csrf
                        <div class="col-12"><label class="form-label">Customer</label><select name="customer_id" class="form-select form-select-sm" required><option value="">Choose…</option>@foreach ($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label">How often</label><select name="every_days" class="form-select form-select-sm">@foreach ($freq as $d => $l)<option value="{{ $d }}" @selected(old('every_days', 7) == $d)>{{ $l }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label">First delivery</label><input type="date" name="next_on" class="form-control form-control-sm" value="{{ old('next_on') }}" required></div>
                        <div class="col-6"><label class="form-label">Make the order</label><div class="input-group input-group-sm"><input type="number" min="0" max="30" name="lead_days" class="form-control" value="{{ old('lead_days', 2) }}"><span class="input-group-text">days before</span></div></div>
                        <div class="col-6"><label class="form-label">Until (optional)</label><input type="date" name="ends_on" class="form-control form-control-sm" value="{{ old('ends_on') }}"></div>
                        <div class="col-12"><label class="form-label">Delivery</label><select name="delivery_method" class="form-select form-select-sm">@foreach (Order::METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                        <div class="col-12"><input name="delivery_address" class="form-control form-control-sm" placeholder="Deliver to (blank = customer's address)" value="{{ old('delivery_address') }}"></div>
                        <div class="col-12"><label class="form-label mb-1">Products</label>
                            @for ($i = 0; $i < 3; $i++)
                                <div class="row g-1 mb-1">
                                    <div class="col-5"><select name="lines[{{ $i }}][product_id]" class="form-select form-select-sm"><option value="">{{ $i ? '(another)' : 'Product…' }}</option>@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->unit }})</option>@endforeach</select></div>
                                    <div class="col-2"><input name="lines[{{ $i }}][grade]" class="form-control form-control-sm" placeholder="Grade"></div>
                                    <div class="col-2"><input type="number" step="any" min="0" name="lines[{{ $i }}][quantity]" class="form-control form-control-sm" placeholder="Qty"></div>
                                    <div class="col-3"><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_price]" class="form-control form-control-sm" placeholder="Price"></div>
                                </div>
                            @endfor
                            <div class="fs-11 text-muted">Leave the price blank to use the price list on the day the order is made.</div></div>
                        <div class="col-12"><input name="notes" class="form-control form-control-sm" placeholder="Notes" value="{{ old('notes') }}"></div>
                        <div class="col-12"><button class="btn btn-success btn-sm">Save standing order</button></div>
                    </form>
                </div>
            @endcan
        </div>
    </div>
@endsection
