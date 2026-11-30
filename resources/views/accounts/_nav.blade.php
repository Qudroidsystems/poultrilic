@php $tabs = ['accounts.index' => 'Overview', 'accounts.profit-loss' => 'Profit & loss', 'accounts.balance-sheet' => 'Balance sheet', 'accounts.trial-balance' => 'Trial balance', 'accounts.journals' => 'Journal', 'accounts.chart' => 'Chart of accounts']; @endphp
<ul class="nav nav-pills gap-1 mb-3 fs-13 d-print-none">
    @foreach ($tabs as $route => $label)
        <li class="nav-item"><a href="{{ route($route) }}" class="nav-link py-1 {{ request()->routeIs($route) || ($route === 'accounts.journals' && request()->routeIs('accounts.journal*')) || ($route === 'accounts.chart' && request()->routeIs('accounts.ledger')) ? 'active' : '' }}">{{ $label }}</a></li>
    @endforeach
</ul>
