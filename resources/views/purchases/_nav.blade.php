@php
    $tabs = [['purchases.index', 'Overview & orders', 'View purchases'], ['purchases.receipts.index', 'Goods received', 'View purchases'],
        ['purchases.bills.index', 'Supplier bills', 'View purchases'], ['suppliers.index', 'Suppliers', 'View purchases'], ['store.index', 'Input store', 'View store']];
@endphp
<ul class="nav nav-pills gap-1 mb-3 fs-13">
    @foreach ($tabs as [$route, $label, $perm])
        @can($perm)<li class="nav-item"><a href="{{ route($route) }}" class="nav-link py-1 {{ request()->routeIs(Str::beforeLast($route, '.') . '.*') ? 'active' : '' }}">{{ $label }}</a></li>@endcan
    @endforeach
</ul>
