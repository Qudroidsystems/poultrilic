{{-- Sidebar menu in the csskabba-portal structure: section titles, collapsible groups (menu-dropdown / nav-sm).
     The active item and its group are highlighted by layouts/inc/layout-scripts (initActiveSidebar). --}}
@php
    $u = auth()->user();
    $livestockTypes = \Illuminate\Support\Facades\Schema::hasTable('livestock_types')
        ? \App\Models\LivestockType::where('active', true)->orderBy('sort')->get() : collect();
@endphp
<ul class="navbar-nav" id="navbar-nav">

    <li class="menu-title"><span data-key="t-menu">Menu</span></li>

    {{-- Dashboards --}}
    @if ($u?->can('View flock') || $u?->can('dashboard'))
        <li class="nav-item">
            <a class="nav-link menu-link collapsed" href="#sidebarDashboards" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarDashboards">
                <i class="ph-gauge"></i> <span>Dashboards</span>
            </a>
            <div class="collapse menu-dropdown" id="sidebarDashboards">
                <ul class="nav nav-sm flex-column">
                    @can('View flock')<li class="nav-item"><a href="{{ route('poultry.overview') }}" class="nav-link">Farm Overview</a></li>@endcan
                    @can('dashboard')<li class="nav-item"><a href="{{ route('dashboard') }}" class="nav-link">Analytics Dashboard</a></li>@endcan
                </ul>
            </div>
        </li>
    @endif

    {{-- Daily farm diary --}}
    @can('View diary')
        <li class="nav-item">
            <a class="nav-link menu-link" href="{{ route('diary.index') }}"><i class="ri-book-open-line"></i> <span>Daily Farm Diary</span></a>
        </li>
    @endcan

    @can('View produce')
        <li class="nav-item">
            <a class="nav-link menu-link" href="{{ route('produce.index') }}"><i class="ri-archive-line"></i> <span>Produce Register</span></a>
        </li>
    @endcan

    @can('View sprays')
        <li class="nav-item">
            <a class="nav-link menu-link" href="{{ route('sprays.index') }}"><i class="ri-drop-line"></i> <span>Spray Register</span></a>
        </li>
    @endcan

    {{-- POULTRY --}}
    @if ($u?->can('View flock') || $u?->can('Import records') || $u?->can('View health'))
        <li class="menu-title"><i class="ri-more-fill"></i> <span>POULTRY</span></li>
        @can('View flock')
            <li class="nav-item">
                <a class="nav-link menu-link collapsed" href="#sidebarFlocks" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarFlocks">
                    <i class="ri-home-4-line"></i> <span>Flock Management</span>
                </a>
                <div class="collapse menu-dropdown" id="sidebarFlocks">
                    <ul class="nav nav-sm flex-column">
                        <li class="nav-item"><a href="{{ route('flocks.index') }}" class="nav-link">Flocks & Daily Records</a></li>
                        @can('Merge flock')<li class="nav-item"><a href="{{ route('poultry.merge') }}" class="nav-link">Combine Flocks</a></li>@endcan
                    </ul>
                </div>
            </li>
        @endcan
        @can('View health')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('health.index') }}"><i class="ri-heart-pulse-line"></i> <span>Health & Vaccination</span></a>
            </li>
        @endcan
        @can('Import records')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('imports.index') }}"><i class="ri-file-excel-2-line"></i> <span>Import from Excel</span></a>
            </li>
        @endcan
    @endif

    {{-- CROPS & LAND --}}
    @canany(['View crops', 'Manage crop setup', 'View land'])
        <li class="menu-title"><i class="ri-more-fill"></i> <span>CROPS & LAND</span></li>
        @canany(['View crops', 'Manage crop setup'])
            <li class="nav-item">
                <a class="nav-link menu-link collapsed" href="#sidebarCrops" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarCrops">
                    <i class="ri-plant-line"></i> <span>Crops</span>
                </a>
                <div class="collapse menu-dropdown" id="sidebarCrops">
                    <ul class="nav nav-sm flex-column">
                        @can('View crops')<li class="nav-item"><a href="{{ route('crops.index') }}" class="nav-link">Crop Seasons</a></li>@endcan
                        @can('Manage crop seasons')<li class="nav-item"><a href="{{ route('crops.seasons.create') }}" class="nav-link">New Season</a></li>@endcan
                        @can('Manage crop setup')<li class="nav-item"><a href="{{ route('crops.setup.index') }}" class="nav-link">Crop Profiles &amp; Stages</a></li>@endcan
                    </ul>
                </div>
            </li>
        @endcanany
        @can('View land')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('land.index') }}"><i class="ri-map-2-line"></i> <span>Land Register</span></a>
            </li>
        @endcan
    @endcanany

    {{-- LIVESTOCK & MORE --}}
    @if (($livestockTypes->isNotEmpty() && $u?->can('View livestock')) || $u?->can('Manage livestock types'))
        <li class="menu-title"><i class="ri-more-fill"></i> <span>LIVESTOCK & MORE</span></li>
        <li class="nav-item">
            <a class="nav-link menu-link collapsed" href="#sidebarLivestock" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarLivestock">
                <i class="ri-leaf-line"></i> <span>Farm Units</span>
            </a>
            <div class="collapse menu-dropdown" id="sidebarLivestock">
                <ul class="nav nav-sm flex-column">
                    @can('View livestock')
                        @foreach ($livestockTypes as $t)
                            <li class="nav-item"><a href="{{ route('livestock.index', $t) }}" class="nav-link">{{ $t->name }}</a></li>
                        @endforeach
                    @endcan
                    @can('Manage livestock types')
                        <li class="nav-item"><a href="{{ route('livestock.types.index') }}" class="nav-link">{{ $livestockTypes->isEmpty() ? 'Add Cattle, Goats, Fish…' : 'Set Up Farm Units' }}</a></li>
                    @endcan
                </ul>
            </div>
        </li>
    @endif

    {{-- FARM OPERATIONS --}}
    <li class="nav-item">
        <a class="nav-link menu-link" href="{{ route('weather.index') }}"><i class="ri-sun-cloudy-line"></i> <span>Weather</span></a>
    </li>
    @canany(['View water', 'View biosecurity', 'View losses', 'View equipment', 'View lab tests', 'View SOPs', 'View labour', 'View market prices', 'View risk and insurance'])
        <li class="menu-title"><i class="ri-more-fill"></i> <span>FARM OPERATIONS</span></li>
        @can('View water')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('water.index') }}"><i class="ri-water-flash-line"></i> <span>Water Register</span></a>
            </li>
        @endcan
        @can('View biosecurity')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('biosecurity.index') }}"><i class="ri-shield-check-line"></i> <span>Biosecurity</span></a>
            </li>
        @endcan
        @can('View losses')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('losses.index') }}"><i class="ri-spy-line"></i> <span>Losses & Stock Counts</span></a>
            </li>
        @endcan
        @can('View equipment')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('equipment.index') }}"><i class="ri-tools-line"></i> <span>Equipment & Maintenance</span></a>
            </li>
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('energy.index') }}"><i class="ri-flashlight-line"></i> <span>Energy & Fuel</span></a>
            </li>
        @endcan
        @can('View lab tests')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('lab.index') }}"><i class="ri-test-tube-line"></i> <span>Soil, Water & Lab Tests</span></a>
            </li>
        @endcan
        @can('View SOPs')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('sops.index') }}"><i class="ri-book-open-line"></i> <span>Procedures & Training</span></a>
            </li>
        @endcan
        @can('View labour')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('labour.index') }}"><i class="ri-team-line"></i> <span>Labour & Payroll</span></a>
            </li>
        @endcan
        @can('View market prices')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('market.index') }}"><i class="ri-line-chart-line"></i> <span>Market Prices</span></a>
            </li>
        @endcan
        @can('View risk and insurance')
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('risk.index') }}"><i class="ri-umbrella-line"></i> <span>Risk & Insurance</span></a>
            </li>
            <li class="nav-item">
                <a class="nav-link menu-link" href="{{ route('risk.documents') }}"><i class="ri-folder-shield-2-line"></i> <span>Permits & Documents</span></a>
            </li>
        @endcan
    @endcanany

    {{-- REPORTS --}}
    @can('View reports')
        <li class="menu-title"><i class="ri-more-fill"></i> <span>REPORTS & ANALYTICS</span></li>
        <li class="nav-item">
            <a class="nav-link menu-link collapsed" href="#sidebarReports" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarReports">
                <i class="ri-file-chart-line"></i> <span>Reports</span>
            </a>
            <div class="collapse menu-dropdown" id="sidebarReports">
                <ul class="nav nav-sm flex-column">
                    <li class="nav-item"><a href="{{ route('reports.performance') }}" class="nav-link">Performance Report</a></li>
                    <li class="nav-item"><a href="{{ route('reports.index') }}" class="nav-link">Reports & Analytics</a></li>
                    @can('Manage reports')<li class="nav-item"><a href="{{ route('reports.create') }}" class="nav-link">New Report</a></li>@endcan
                </ul>
            </div>
        </li>
    @endcan

    {{-- SALES & FINANCE --}}
    @canany(['View sale', 'View orders', 'View customer', 'View expense', 'View feed', 'View settings', 'View purchases', 'View store', 'View accounts'])
        <li class="menu-title"><i class="ri-more-fill"></i> <span>SALES & FINANCE</span></li>
        @canany(['View sale', 'View orders', 'View customer'])
            <li class="nav-item">
                <a class="nav-link menu-link collapsed" href="#sidebarSales" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarSales">
                    <i class="ph-receipt"></i> <span>Sales</span>
                </a>
                <div class="collapse menu-dropdown" id="sidebarSales">
                    <ul class="nav nav-sm flex-column">
                        @can('View orders')<li class="nav-item"><a href="{{ route('orders.index') }}" class="nav-link">Order Book</a></li>@endcan
                        @can('Create orders')<li class="nav-item"><a href="{{ route('orders.create') }}" class="nav-link">New Order</a></li>@endcan
                        @can('View orders')<li class="nav-item"><a href="{{ route('orders.standing.index') }}" class="nav-link">Standing Orders</a></li>@endcan
                        @can('View orders')<li class="nav-item"><a href="{{ route('orders.prices.index') }}" class="nav-link">Price List</a></li>@endcan
                        @can('View sale')<li class="nav-item"><a href="{{ route('sales.index') }}" class="nav-link">Egg Invoices</a></li>@endcan
                        @can('View customer')<li class="nav-item"><a href="{{ route('customers.index') }}" class="nav-link">Customers</a></li>@endcan
                    </ul>
                </div>
            </li>
        @endcanany
        @canany(['View purchases', 'View store'])
            <li class="nav-item">
                <a class="nav-link menu-link collapsed" href="#sidebarPurchasing" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarPurchasing">
                    <i class="ph-shopping-cart"></i> <span>Purchasing & Store</span>
                </a>
                <div class="collapse menu-dropdown" id="sidebarPurchasing">
                    <ul class="nav nav-sm flex-column">
                        @can('View purchases')<li class="nav-item"><a href="{{ route('purchases.index') }}" class="nav-link">Purchase Orders</a></li>@endcan
                        @can('View purchases')<li class="nav-item"><a href="{{ route('purchases.receipts.index') }}" class="nav-link">Goods Received</a></li>@endcan
                        @can('View purchases')<li class="nav-item"><a href="{{ route('purchases.bills.index') }}" class="nav-link">Supplier Bills</a></li>@endcan
                        @can('View purchases')<li class="nav-item"><a href="{{ route('suppliers.index') }}" class="nav-link">Suppliers</a></li>@endcan
                        @can('View store')<li class="nav-item"><a href="{{ route('store.index') }}" class="nav-link">Input Store</a></li>@endcan
                    </ul>
                </div>
            </li>
        @endcanany
        @canany(['View expense', 'View feed', 'View settings', 'View accounts', 'View budgets'])
            <li class="nav-item">
                <a class="nav-link menu-link collapsed" href="#sidebarFinance" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarFinance">
                    <i class="ph-coins"></i> <span>Finance</span>
                </a>
                <div class="collapse menu-dropdown" id="sidebarFinance">
                    <ul class="nav nav-sm flex-column">
                        @can('View accounts')<li class="nav-item"><a href="{{ route('accounts.index') }}" class="nav-link">Accounts</a></li>@endcan
                        @can('View accounts')<li class="nav-item"><a href="{{ route('accounts.profit-loss') }}" class="nav-link">Profit &amp; Loss</a></li>@endcan
                        @can('View budgets')<li class="nav-item"><a href="{{ route('budgets.index') }}" class="nav-link">Budgets</a></li><li class="nav-item"><a href="{{ route('budgets.cash') }}" class="nav-link">Cash-flow forecast</a></li>@endcan
                        @can('View expense')<li class="nav-item"><a href="{{ route('expenses.index') }}" class="nav-link">Expenses</a></li>@endcan
                        @can('View feed')<li class="nav-item"><a href="{{ route('feed.index') }}" class="nav-link">Feed Stock</a></li><li class="nav-item"><a href="{{ route('feed.setup') }}" class="nav-link">Feed formulas & mixing</a></li>@endcan
                        @can('View settings')<li class="nav-item"><a href="{{ route('settings.index') }}" class="nav-link">Prices & Costs</a></li>@endcan
                        @can('Update settings')<li class="nav-item"><a href="{{ route('mobile.strings') }}" class="nav-link">App wording</a></li><li class="nav-item"><a href="{{ route('mobile.sms') }}" class="nav-link">SMS entry</a></li>@endcan
                    </ul>
                </div>
            </li>
        @endcanany
    @endcanany

    {{-- WEBSITE --}}
    @can('Manage website')
        @php $webUnread = \Illuminate\Support\Facades\Schema::hasTable('website_messages') ? \App\Models\Website\WebsiteMessage::whereNull('read_at')->where('type', '!=', 'newsletter')->count() : 0; @endphp
        <li class="menu-title"><i class="ri-more-fill"></i> <span>WEBSITE</span></li>
        <li class="nav-item">
            <a class="nav-link menu-link collapsed" href="#sidebarWebsite" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarWebsite">
                <i class="ri-global-line"></i> <span>Website</span>
                @if ($webUnread)<span class="badge bg-danger rounded-pill ms-auto">{{ $webUnread }}</span>@endif
            </a>
            <div class="collapse menu-dropdown" id="sidebarWebsite">
                <ul class="nav nav-sm flex-column">
                    <li class="nav-item"><a href="{{ route('website.admin.index') }}" class="nav-link">Overview</a></li>
                    <li class="nav-item"><a href="{{ route('website.admin.messages') }}" class="nav-link">Orders &amp; messages</a></li>
                    <li class="nav-item"><a href="{{ route('website.admin.list', 'products') }}" class="nav-link">Products</a></li>
                    <li class="nav-item"><a href="{{ route('website.admin.list', 'pages') }}" class="nav-link">Pages</a></li>
                    <li class="nav-item"><a href="{{ route('website.admin.list', 'posts') }}" class="nav-link">News &amp; events</a></li>
                    <li class="nav-item"><a href="{{ route('website.admin.albums') }}" class="nav-link">Gallery</a></li>
                    <li class="nav-item"><a href="{{ route('website.admin.settings') }}" class="nav-link">Settings</a></li>
                    <li class="nav-item"><a href="{{ route('site.home') }}" target="_blank" class="nav-link">View website <i class="ri-external-link-line ms-1"></i></a></li>
                </ul>
            </div>
        </li>
    @endcan

    {{-- USERS & PRIVILEGES --}}
    @if ($u?->can('View user') || $u?->can('View role') || $u?->can('View permission'))
        <li class="menu-title"><i class="ri-more-fill"></i> <span>USERS & PRIVILEGES</span></li>
    @endif
    @can('View user')
        <li class="nav-item">
            <a class="nav-link menu-link collapsed" href="#sidebarUsers" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarUsers">
                <i class="ph-user-circle"></i> <span>User Management</span>
            </a>
            <div class="collapse menu-dropdown" id="sidebarUsers">
                <ul class="nav nav-sm flex-column">
                    <li class="nav-item"><a href="{{ route('users.index') }}" class="nav-link">Users</a></li>
                </ul>
            </div>
        </li>
    @endcan
    @if ($u?->can('View role') || $u?->can('View permission'))
        <li class="nav-item">
            <a class="nav-link menu-link collapsed" href="#sidebarRoles" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarRoles">
                <i class="ri-shield-keyhole-line"></i> <span>Roles & Permissions</span>
            </a>
            <div class="collapse menu-dropdown" id="sidebarRoles">
                <ul class="nav nav-sm flex-column">
                    @can('View role')<li class="nav-item"><a href="{{ route('roles.index') }}" class="nav-link">Roles</a></li>@endcan
                    @can('View permission')<li class="nav-item"><a href="{{ route('permissions.index') }}" class="nav-link">Permissions</a></li>@endcan
                </ul>
            </div>
        </li>
    @endif

    {{-- My Account --}}
    @auth
        <li class="nav-item">
            <a class="nav-link menu-link collapsed" href="#sidebarAccount" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarAccount">
                <i class="ph-address-book"></i> <span>My Account</span>
            </a>
            <div class="collapse menu-dropdown" id="sidebarAccount">
                <ul class="nav nav-sm flex-column">
                    <li class="nav-item"><a href="{{ route('users.overview', auth()->id()) }}" class="nav-link"><i class="ri-profile-line me-2"></i> My Profile</a></li>
                    <li class="nav-item"><a href="{{ route('user.settings', auth()->id()) }}" class="nav-link"><i class="ri-settings-3-line me-2"></i> Account Settings</a></li>
                </ul>
            </div>
        </li>
    @endauth
</ul>
