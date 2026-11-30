@props(['prefix' => 'sb'])

<div class="brand-wrap">
    <a class="brand" href="{{ route('dashboard') }}" title="DenFin ERP">
        <span class="brand-mark p-0 overflow-hidden flex-shrink-0" style="background: transparent;">
            <img src="{{ asset('images/branding/denfin-icon.png') }}" alt="DenFin ERP" width="38" height="38" style="object-fit: cover; border-radius: 10px;">
        </span>
        <span class="brand-copy">
            <strong>DenFin ERP</strong>
            <small>{{ auth()->user()->shop ? auth()->user()->shop->name : 'Everything Your Business Needs' }}</small>
        </span>
    </a>
    @if($prefix === 'd')
        <button type="button" class="sidebar-pin-btn" id="sidebarPinToggle" title="Pin / Lock Sidebar" aria-label="Pin Sidebar">
            <i class="bi bi-pin-angle sidebar-pin-icon fs-5"></i>
        </button>
    @endif
</div>

<nav class="app-nav">
    {{-- Direct Link: Dashboard --}}
    <a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}" title="Dashboard">
        <i class="bi bi-grid-1x2"></i><span class="nav-text">Dashboard</span>
    </a>

    @php
        $user = auth()->user();
        $shop = $user->shop;

        // 1. Sales & POS
        $canPos = $user->hasPermission('pos.access');
        $canInvoices = $user->hasPermission('sales.view_invoices');
        $canProducts = $user->hasPermission('products.view');
        $hasSalesGroup = ($shop ? $shop->isModuleAvailable('pos') : true) && ($canPos || $canInvoices);
        $isSalesActive = request()->routeIs('pos') || request()->routeIs('sales.*');

        // 2. Inventory & Stock
        $canStock = $user->hasPermission('stock.view');
        $canCatalog = $user->hasPermission('catalog.manage');
        $hasInventoryGroup = ($shop ? $shop->isModuleAvailable('stock') : true) && ($canStock || $canProducts || $canCatalog);
        $isInventoryActive = request()->routeIs('stock.*') || request()->routeIs('inventory.*') || request()->routeIs('products.*') || request()->routeIs('brands.*') || request()->routeIs('categories.*') || request()->routeIs('units.*') || request()->routeIs('warehouses.*') || request()->routeIs('transfers.*') || request()->routeIs('adjustments.*');

        // 3. Purchases & Procurement
        $canPurchases = $user->hasPermission('purchases.view');
        $canCreatePurchases = $user->hasPermission('purchases.create');
        $canGrn = $user->hasPermission('purchases.grn');
        $canPr = $user->hasPermission('purchases.requisitions');
        $canIgp = $user->hasPermission('purchases.igp');
        $canPi = $user->hasPermission('purchases.invoices');
        $canReturn = $user->hasPermission('purchases.return');
        $hasPurchaseGroup = ($shop ? $shop->isModuleAvailable('purchases') : true) && ($canPurchases || $canCreatePurchases || $canGrn || $canPr || $canIgp || $canPi || $canReturn);
        $isPurchaseActive = request()->routeIs('purchases.*');

        // 4. Finance & Accounts
        $canAccounts = $user->hasPermission('accounts.view');
        $canManageAccounts = $user->hasPermission('accounts.manage');
        $canVouchers = $user->hasPermission('accounts.vouchers');
        $canFinReports = $user->hasPermission('accounts.reports');
        $hasFinanceGroup = ($shop ? $shop->isModuleAvailable('accounts') : true) && ($canAccounts || $canManageAccounts || $canVouchers || $canFinReports);
        $isFinanceActive = request()->routeIs('finance.*');

        // 5. HR & Payroll
        $canEmployees = $user->hasPermission('hr.employees');
        $canAttendance = $user->hasPermission('hr.attendance');
        $canPayroll = $user->hasPermission('hr.payroll');
        $hasHrGroup = ($shop ? $shop->isModuleAvailable('hr') : true) && ($canEmployees || $canAttendance || $canPayroll);
        $isHrActive = request()->routeIs('hr.*');

        // 6. Management
        $canUsers = $user->hasAnyPermission('users.view', 'users.manage');
        $canRoles = $user->hasPermission('roles.manage');
        $hasManagementGroup = $user->isSuperAdmin() || $user->isBusinessOwner() || $canUsers || $canRoles;
        $isManagementActive = request()->routeIs('shops.*') || request()->routeIs('branches.*') || request()->routeIs('users.*') || request()->routeIs('roles.*');

        // 7. Reports
        $canSalesReport = $user->hasPermission('reports.sales');
        $canStockReport = $user->hasPermission('reports.stock_movement');
        $canExpiryReport = $user->hasPermission('reports.expiry');
        $hasReportsGroup = ($shop ? $shop->isModuleAvailable('reports') : true) && ($canSalesReport || $canStockReport || $canExpiryReport);
        $isReportsActive = request()->routeIs('reports.*');

        // Platform Super Admin (DenFin Owner): Platform Management Only
        if ($user->isSuperAdmin()) {
            $hasSalesGroup = false;
            $hasInventoryGroup = false;
            $hasPurchaseGroup = false;
            $hasFinanceGroup = false;
            $hasHrGroup = false;
            $hasReportsGroup = false;
            $hasManagementGroup = true;
        }
    @endphp

    {{-- GROUP 1: SALES & POS --}}
    @if($hasSalesGroup)
        <div class="nav-group-item">
            <button class="nav-group-btn {{ $isSalesActive ? 'has-active' : '' }}" 
                    type="button" 
                    data-bs-toggle="collapse" 
                    data-bs-target="#{{ $prefix }}_sales" 
                    aria-expanded="{{ $isSalesActive ? 'true' : 'false' }}"
                    title="Sales & POS">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-cart3 nav-icon"></i>
                    <span class="nav-text">Sales &amp; POS</span>
                </span>
                <i class="bi bi-chevron-right nav-group-chevron"></i>
            </button>
            <div class="collapse {{ $isSalesActive ? 'show' : '' }}" id="{{ $prefix }}_sales">
                <div class="nav-submenu">
                    @if($canPos)
                        <a class="{{ request()->routeIs('pos') || request()->routeIs('sales.create') ? 'active' : '' }}" href="{{ route('pos') }}">
                            <i class="bi bi-upc-scan"></i><span>POS Billing</span>
                        </a>
                    @endif
                    @if($canInvoices)
                        <a class="{{ request()->routeIs('sales.index') || request()->routeIs('sales.show') ? 'active' : '' }}" href="{{ route('sales.index') }}">
                            <i class="bi bi-receipt"></i><span>Sales Invoices</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- GROUP 2: INVENTORY & WAREHOUSES --}}
    @if($hasInventoryGroup)
        <div class="nav-group-item">
            <button class="nav-group-btn {{ $isInventoryActive ? 'has-active' : '' }}" 
                    type="button" 
                    data-bs-toggle="collapse" 
                    data-bs-target="#{{ $prefix }}_inventory" 
                    aria-expanded="{{ $isInventoryActive ? 'true' : 'false' }}"
                    title="Inventory & Stock">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-layers nav-icon"></i>
                    <span class="nav-text">Inventory</span>
                </span>
                <i class="bi bi-chevron-right nav-group-chevron"></i>
            </button>
            <div class="collapse {{ $isInventoryActive ? 'show' : '' }}" id="{{ $prefix }}_inventory">
                <div class="nav-submenu">
                    @if($canProducts)
                        <a class="{{ request()->routeIs('products.*') ? 'active' : '' }}" href="{{ route('products.index') }}">
                            <i class="bi bi-box-seam"></i><span>Products</span>
                        </a>
                    @endif
                    @if($canStock)
                        <a class="{{ request()->routeIs('stock.*') || request()->routeIs('inventory.*') ? 'active' : '' }}" href="{{ route('stock.index') }}">
                            <i class="bi bi-stack"></i><span>Stock Overview</span>
                        </a>
                    @endif
                    @if($canCatalog)
                        <a class="{{ request()->routeIs('brands.*') ? 'active' : '' }}" href="{{ route('brands.index') }}">
                            <i class="bi bi-tags"></i><span>Brands</span>
                        </a>
                        <a class="{{ request()->routeIs('categories.*') ? 'active' : '' }}" href="{{ route('categories.index') }}">
                            <i class="bi bi-collection"></i><span>Categories</span>
                        </a>
                        <a class="{{ request()->routeIs('units.*') ? 'active' : '' }}" href="{{ route('units.index') }}">
                            <i class="bi bi-rulers"></i><span>Units of Measure</span>
                        </a>
                    @endif
                    @if($canStock)
                        <a class="{{ request()->routeIs('warehouses.*') ? 'active' : '' }}" href="{{ route('warehouses.index') }}">
                            <i class="bi bi-buildings"></i><span>Godowns / Stores</span>
                        </a>
                        <a class="{{ request()->routeIs('transfers.*') ? 'active' : '' }}" href="{{ route('transfers.index') }}">
                            <i class="bi bi-arrow-left-right"></i><span>Stock Transfers</span>
                        </a>
                        <a class="{{ request()->routeIs('adjustments.*') ? 'active' : '' }}" href="{{ route('adjustments.index') }}">
                            <i class="bi bi-clipboard2-check"></i><span>Stock Adjustments</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- GROUP: AUTO LUBE STATION (Visible when active shop supports Lube) --}}
    @php
        $hasLubeModule = ! $user->isSuperAdmin() && ($shop ? $shop->isModuleAvailable('lube') : false);
        $isLubeActive = request()->routeIs('lube.*');
        $canLubePos = $user->hasPermission('lube.pos');
        $canLubeAnalytics = $user->hasPermission('lube.analytics');
        $canLubeServices = $user->hasPermission('lube.packages');
        $canLubePackages = $user->hasPermission('lube.packages');
        $canLubeVehicles = $user->hasPermission('lube.vehicles');
        $canLubeReminders = $user->hasPermission('lube.reminders');
        $canLubeTechnicians = $user->hasPermission('lube.technicians');
        $canLubeCommissions = $user->hasPermission('lube.commissions');
        $canLubeDecanting = $user->hasPermission('lube.decanting');
        $hasLubeGroup = $hasLubeModule && ($canLubePos || $canLubeAnalytics || $canLubeServices || $canLubePackages || $canLubeVehicles || $canLubeReminders || $canLubeTechnicians || $canLubeCommissions || $canLubeDecanting);
    @endphp
    @if($hasLubeGroup)
        <div class="nav-group-item">
            <button class="nav-group-btn {{ $isLubeActive ? 'has-active' : '' }}" 
                    type="button" 
                    data-bs-toggle="collapse" 
                    data-bs-target="#{{ $prefix }}_lube" 
                    aria-expanded="{{ $isLubeActive ? 'true' : 'false' }}"
                    title="Auto Lube Station">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-speedometer2 nav-icon text-warning"></i>
                    <span class="nav-text">Auto Lube Station</span>
                </span>
                <i class="bi bi-chevron-right nav-group-chevron"></i>
            </button>
            <div class="collapse {{ $isLubeActive ? 'show' : '' }}" id="{{ $prefix }}_lube">
                <div class="nav-submenu">
                    @if($canLubePos)
                        <a class="{{ request()->routeIs('lube.pos') ? 'active' : '' }}" href="{{ route('lube.pos') }}">
                            <i class="bi bi-cart3"></i><span>Lube Counter POS</span>
                        </a>
                    @endif
                    @if($canLubeAnalytics)
                        <a class="{{ request()->routeIs('lube.analytics') ? 'active' : '' }}" href="{{ route('lube.analytics') }}">
                            <i class="bi bi-bar-chart-line"></i><span>Station Analytics</span>
                        </a>
                    @endif
                    @if($canLubeServices)
                        <a class="{{ request()->routeIs('lube.services.*') ? 'active' : '' }}" href="{{ route('lube.services.index') }}">
                            <i class="bi bi-wrench-adjustable"></i><span>Labor &amp; Services</span>
                        </a>
                    @endif
                    @if($canLubePackages)
                        <a class="{{ request()->routeIs('lube.packages.*') ? 'active' : '' }}" href="{{ route('lube.packages.index') }}">
                            <i class="bi bi-boxes"></i><span>Service Packages</span>
                        </a>
                    @endif
                    @if($canLubeVehicles)
                        <a class="{{ request()->routeIs('lube.vehicles.*') ? 'active' : '' }}" href="{{ route('lube.vehicles.index') }}">
                            <i class="bi bi-car-front"></i><span>Vehicle History</span>
                        </a>
                    @endif
                    @if($canLubeReminders)
                        <a class="{{ request()->routeIs('lube.reminders.*') ? 'active' : '' }}" href="{{ route('lube.reminders.index') }}">
                            <i class="bi bi-bell"></i><span>Oil Due Reminders</span>
                        </a>
                    @endif
                    @if($canLubeTechnicians)
                        <a class="{{ request()->routeIs('lube.technicians.*') ? 'active' : '' }}" href="{{ route('lube.technicians.index') }}">
                            <i class="bi bi-people"></i><span>Pit Technicians</span>
                        </a>
                    @endif
                    @if($canLubeCommissions)
                        <a class="{{ request()->routeIs('lube.commissions.*') ? 'active' : '' }}" href="{{ route('lube.commissions.index') }}">
                            <i class="bi bi-wallet2"></i><span>Mechanic Commissions</span>
                        </a>
                    @endif
                    @if($canLubeDecanting)
                        <a class="{{ request()->routeIs('lube.decanting.*') ? 'active' : '' }}" href="{{ route('lube.decanting.index') }}">
                            <i class="bi bi-fuel-pump"></i><span>Drum Decanting</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- GROUP: PETS & FEEDS (Visible when active shop supports Feed) --}}
    @php
        $hasFeedModule = ! $user->isSuperAdmin() && ($shop ? $shop->isModuleAvailable('feed') : false);
        $isFeedActive = request()->routeIs('feed.*');
        $canFeedPos = $user->hasPermission('feed.pos');
        $canFeedDecanting = $user->hasPermission('feed.decanting');
        $canFeedHub = $user->hasPermission('feed.hub');
        $hasFeedGroup = $hasFeedModule && ($canFeedPos || $canFeedDecanting || $canFeedHub || $user->isBusinessOwner() || $user->isShopAdmin());
    @endphp
    @if($hasFeedGroup)
        <div class="nav-group-item">
            <button class="nav-group-btn {{ $isFeedActive ? 'has-active' : '' }}" 
                    type="button" 
                    data-bs-toggle="collapse" 
                    data-bs-target="#{{ $prefix }}_feed" 
                    aria-expanded="{{ $isFeedActive ? 'true' : 'false' }}"
                    title="Pets & Feed">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-basket2 nav-icon text-success"></i>
                    <span class="nav-text">Pets &amp; Feed</span>
                </span>
                <i class="bi bi-chevron-right nav-group-chevron"></i>
            </button>
            <div class="collapse {{ $isFeedActive ? 'show' : '' }}" id="{{ $prefix }}_feed">
                <div class="nav-submenu">
                    @if($canFeedPos || $user->isBusinessOwner() || $user->isShopAdmin())
                        <a class="{{ request()->routeIs('feed.pos') ? 'active' : '' }}" href="{{ route('feed.pos') }}">
                            <i class="bi bi-cart-check"></i><span>Feeds POS Counter</span>
                        </a>
                    @endif
                    @if($canFeedDecanting || $user->isBusinessOwner() || $user->isShopAdmin())
                        <a class="{{ request()->routeIs('feed.decanting.*') ? 'active' : '' }}" href="{{ route('feed.decanting.index') }}">
                            <i class="bi bi-box-arrow-down"></i><span>Bag Decanting (Open Bag)</span>
                        </a>
                    @endif
                    @if($canFeedHub || $user->isBusinessOwner() || $user->isShopAdmin())
                        <a class="{{ request()->routeIs('feed.hub') ? 'active' : '' }}" href="{{ route('feed.hub') }}">
                            <i class="bi bi-grid"></i><span>Feeds Desk Hub</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- GROUP 3: PURCHASE & PROCUREMENT --}}
    @if($hasPurchaseGroup)
        <div class="nav-group-item">
            <button class="nav-group-btn {{ $isPurchaseActive ? 'has-active' : '' }}" 
                    type="button" 
                    data-bs-toggle="collapse" 
                    data-bs-target="#{{ $prefix }}_purchases" 
                    aria-expanded="{{ $isPurchaseActive ? 'true' : 'false' }}"
                    title="Purchases & Procurement">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-truck nav-icon"></i>
                    <span class="nav-text">Purchases</span>
                </span>
                <i class="bi bi-chevron-right nav-group-chevron"></i>
            </button>
            <div class="collapse {{ $isPurchaseActive ? 'show' : '' }}" id="{{ $prefix }}_purchases">
                <div class="nav-submenu">
                    @if($canPurchases || $canCreatePurchases)
                        <a class="{{ request()->routeIs('purchases.suppliers.*') ? 'active' : '' }}" href="{{ route('purchases.suppliers.index') }}">
                            <i class="bi bi-person-lines-fill"></i><span>Suppliers</span>
                        </a>
                    @endif
                    @if($canPr || $canPurchases)
                        <a class="{{ request()->routeIs('purchases.requisitions.*') ? 'active' : '' }}" href="{{ route('purchases.requisitions.index') }}">
                            <i class="bi bi-file-earmark-text"></i><span>Requisitions (PR)</span>
                        </a>
                    @endif
                    @if($canCreatePurchases || $canPurchases)
                        <a class="{{ request()->routeIs('purchases.orders.*') ? 'active' : '' }}" href="{{ route('purchases.orders.index') }}">
                            <i class="bi bi-cart-check"></i><span>Purchase Orders (PO)</span>
                        </a>
                    @endif
                    @if($canIgp || $canPurchases)
                        <a class="{{ request()->routeIs('purchases.igp.*') ? 'active' : '' }}" href="{{ route('purchases.igp.index') }}">
                            <i class="bi bi-door-open"></i><span>Gate Pass (IGP)</span>
                        </a>
                    @endif
                    @if($canGrn || $canPurchases)
                        <a class="{{ request()->routeIs('purchases.grn.*') ? 'active' : '' }}" href="{{ route('purchases.grn.index') }}">
                            <i class="bi bi-box-arrow-in-down"></i><span>Stock Inward (GRN)</span>
                        </a>
                    @endif
                    @if($canPi || $canPurchases)
                        <a class="{{ request()->routeIs('purchases.invoices.*') ? 'active' : '' }}" href="{{ route('purchases.invoices.index') }}">
                            <i class="bi bi-receipt"></i><span>Purchase Invoices (PI)</span>
                        </a>
                    @endif
                    @if($canReturn || $canPurchases)
                        <a class="{{ request()->routeIs('purchases.returns.*') ? 'active' : '' }}" href="{{ route('purchases.returns.index') }}">
                            <i class="bi bi-arrow-return-left"></i><span>Purchase Returns</span>
                        </a>
                    @endif
                    @if($canPurchases)
                        <a class="{{ request()->routeIs('purchases.transport_modes.*') ? 'active' : '' }}" href="{{ route('purchases.transport_modes.index') }}">
                            <i class="bi bi-signpost-split"></i><span>Receive Via Modes</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- GROUP 4: FINANCE & ACCOUNTS --}}
    @if($hasFinanceGroup)
        <div class="nav-group-item">
            <button class="nav-group-btn {{ $isFinanceActive ? 'has-active' : '' }}" 
                    type="button" 
                    data-bs-toggle="collapse" 
                    data-bs-target="#{{ $prefix }}_finance" 
                    aria-expanded="{{ $isFinanceActive ? 'true' : 'false' }}"
                    title="Finance & Accounts">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-diagram-3 nav-icon"></i>
                    <span class="nav-text">Finance &amp; Accounts</span>
                </span>
                <i class="bi bi-chevron-right nav-group-chevron"></i>
            </button>
            <div class="collapse {{ $isFinanceActive ? 'show' : '' }}" id="{{ $prefix }}_finance">
                <div class="nav-submenu">
                    @if($canAccounts || $canManageAccounts)
                        <a class="{{ request()->routeIs('finance.accounts.*') ? 'active' : '' }}" href="{{ route('finance.accounts.index') }}">
                            <i class="bi bi-list-check"></i><span>Chart of Accounts</span>
                        </a>
                    @endif
                    @if($canAccounts || $canVouchers)
                        <a class="{{ request()->routeIs('finance.expenses.*') ? 'active' : '' }}" href="{{ route('finance.expenses.index') }}">
                            <i class="bi bi-cash-coin"></i><span>Daily Expenses</span>
                        </a>
                        <a class="{{ request()->routeIs('finance.payments.*') ? 'active' : '' }}" href="{{ route('finance.payments.index') }}">
                            <i class="bi bi-credit-card"></i><span>Payments &amp; Receipts</span>
                        </a>
                    @endif
                    @if($canVouchers)
                        <a class="{{ request()->routeIs('finance.journal.*') ? 'active' : '' }}" href="{{ route('finance.journal.index') }}">
                            <i class="bi bi-journal-bookmark"></i><span>Journal Vouchers</span>
                        </a>
                    @endif
                    @if($canFinReports)
                        <a class="{{ request()->routeIs('finance.reports.profit-loss') ? 'active' : '' }}" href="{{ route('finance.reports.profit-loss') }}">
                            <i class="bi bi-file-earmark-bar-graph"></i><span>Profit &amp; Loss</span>
                        </a>
                        <a class="{{ request()->routeIs('finance.reports.balance-sheet') ? 'active' : '' }}" href="{{ route('finance.reports.balance-sheet') }}">
                            <i class="bi bi-bank"></i><span>Balance Sheet</span>
                        </a>
                        <a class="{{ request()->routeIs('finance.reports.trial-balance') ? 'active' : '' }}" href="{{ route('finance.reports.trial-balance') }}">
                            <i class="bi bi-card-checklist"></i><span>Trial Balance</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- GROUP 5: HR & PAYROLL --}}
    @if($hasHrGroup)
        <div class="nav-group-item">
            <button class="nav-group-btn {{ $isHrActive ? 'has-active' : '' }}" 
                    type="button" 
                    data-bs-toggle="collapse" 
                    data-bs-target="#{{ $prefix }}_hr" 
                    aria-expanded="{{ $isHrActive ? 'true' : 'false' }}"
                    title="HR & Payroll">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-people nav-icon"></i>
                    <span class="nav-text">HR &amp; Payroll</span>
                </span>
                <i class="bi bi-chevron-right nav-group-chevron"></i>
            </button>
            <div class="collapse {{ $isHrActive ? 'show' : '' }}" id="{{ $prefix }}_hr">
                <div class="nav-submenu">
                    @if($canEmployees)
                        <a class="{{ request()->routeIs('hr.departments.*') ? 'active' : '' }}" href="{{ route('hr.departments.index') }}">
                            <i class="bi bi-diagram-2"></i><span>Departments</span>
                        </a>
                        <a class="{{ request()->routeIs('hr.employees.*') ? 'active' : '' }}" href="{{ route('hr.employees.index') }}">
                            <i class="bi bi-person-badge"></i><span>Employees</span>
                        </a>
                    @endif
                    @if($canAttendance)
                        <a class="{{ request()->routeIs('hr.attendance.*') ? 'active' : '' }}" href="{{ route('hr.attendance.index') }}">
                            <i class="bi bi-calendar-check"></i><span>Daily Attendance</span>
                        </a>
                    @endif
                    @if($canPayroll)
                        <a class="{{ request()->routeIs('hr.payroll.*') ? 'active' : '' }}" href="{{ route('hr.payroll.index') }}">
                            <i class="bi bi-wallet2"></i><span>Payroll &amp; Salaries</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- GROUP 6: MANAGEMENT --}}
    @if($hasManagementGroup)
        <div class="nav-group-item">
            <button class="nav-group-btn {{ $isManagementActive ? 'has-active' : '' }}" 
                    type="button" 
                    data-bs-toggle="collapse" 
                    data-bs-target="#{{ $prefix }}_mgmt" 
                    aria-expanded="{{ $isManagementActive ? 'true' : 'false' }}"
                    title="Management & Settings">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-gear nav-icon"></i>
                    <span class="nav-text">Management</span>
                </span>
                <i class="bi bi-chevron-right nav-group-chevron"></i>
            </button>
            <div class="collapse {{ $isManagementActive ? 'show' : '' }}" id="{{ $prefix }}_mgmt">
                <div class="nav-submenu">
                    @if($user->isSuperAdmin())
                        <a class="{{ request()->routeIs('shops.*') ? 'active' : '' }}" href="{{ route('shops.index') }}">
                            <i class="bi bi-shop"></i><span>Client Businesses</span>
                        </a>
                        <a class="{{ request()->routeIs('branches.*') ? 'active' : '' }}" href="{{ route('branches.index') }}">
                            <i class="bi bi-diagram-3"></i><span>All Branches</span>
                        </a>
                        <a class="{{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}">
                            <i class="bi bi-person-badge"></i><span>Owners &amp; Shop Admins</span>
                        </a>
                    @else
                        @if($user->isBusinessOwner())
                            <a class="{{ request()->routeIs('branches.*') ? 'active' : '' }}" href="{{ route('branches.index') }}">
                                <i class="bi bi-diagram-3"></i><span>My Branches</span>
                            </a>
                        @endif
                        @if($canUsers)
                            <a class="{{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}">
                                <i class="bi bi-person-gear"></i><span>Staff Directory</span>
                            </a>
                        @endif
                        @if($canRoles)
                            <a class="{{ request()->routeIs('roles.*') ? 'active' : '' }}" href="{{ route('roles.index') }}">
                                <i class="bi bi-shield-lock"></i><span>Roles &amp; Rights</span>
                            </a>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- GROUP 7: REPORTS --}}
    @if($hasReportsGroup)
        <div class="nav-group-item">
            <button class="nav-group-btn {{ $isReportsActive ? 'has-active' : '' }}" 
                    type="button" 
                    data-bs-toggle="collapse" 
                    data-bs-target="#{{ $prefix }}_reports" 
                    aria-expanded="{{ $isReportsActive ? 'true' : 'false' }}"
                    title="Reports & Analytics">
                <span class="d-flex align-items-center gap-2">
                    <i class="bi bi-bar-chart nav-icon"></i>
                    <span class="nav-text">Reports</span>
                </span>
                <i class="bi bi-chevron-right nav-group-chevron"></i>
            </button>
            <div class="collapse {{ $isReportsActive ? 'show' : '' }}" id="{{ $prefix }}_reports">
                <div class="nav-submenu">
                    @if($canSalesReport)
                        <a class="{{ request()->routeIs('reports.sales') ? 'active' : '' }}" href="{{ route('reports.sales') }}">
                            <i class="bi bi-receipt"></i><span>Sales Invoices</span>
                        </a>
                        <a class="{{ request()->routeIs('reports.product-sales') ? 'active' : '' }}" href="{{ route('reports.product-sales') }}">
                            <i class="bi bi-boxes"></i><span>Product Sales &amp; Margin</span>
                        </a>
                        <a class="{{ request()->routeIs('reports.cash-register') ? 'active' : '' }}" href="{{ route('reports.cash-register') }}">
                            <i class="bi bi-wallet2"></i><span>Cash Register &amp; Payments</span>
                        </a>
                    @endif
                    @if($canStockReport)
                        <a class="{{ request()->routeIs('reports.stock') ? 'active' : '' }}" href="{{ route('reports.stock') }}">
                            <i class="bi bi-arrow-left-right"></i><span>Stock Movement</span>
                        </a>
                    @endif
                    @if($canExpiryReport)
                        <a class="{{ request()->routeIs('reports.expiry') ? 'active' : '' }}" href="{{ route('reports.expiry') }}">
                            <i class="bi bi-clock-history"></i><span>Expiry Alerts</span>
                        </a>
                    @endif
                    @if($canSalesReport && ($shop ? $shop->isModuleAvailable('lube') : true))
                        <a class="{{ request()->routeIs('reports.lube-services') ? 'active' : '' }}" href="{{ route('reports.lube-services') }}">
                            <i class="bi bi-droplet-half"></i><span>Auto Lube Services</span>
                        </a>
                    @endif
                    @if($canSalesReport || $canAccounts)
                        <a class="{{ request()->routeIs('reports.expenses') ? 'active' : '' }}" href="{{ route('reports.expenses') }}">
                            <i class="bi bi-cash-stack"></i><span>Expense Sheet</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Direct Link: Logout --}}
    <div class="nav-label mt-2">ACCOUNT</div>
    <form method="post" action="{{ route('logout') }}">
        @csrf
        <button class="logout-btn" type="submit" title="Logout">
            <i class="bi bi-box-arrow-right"></i><span class="nav-text">Logout</span>
        </button>
    </form>
</nav>

<style>
.nav-group-item {
    margin-bottom: 2px;
}
.nav-group-btn {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    padding: 9px 12px;
    border: 0;
    border-radius: 8px;
    color: #b8c5d9;
    background: transparent;
    text-decoration: none;
    font-weight: 500;
    font-size: 13.5px;
    text-align: left;
    cursor: pointer;
    transition: all .16s ease;
}
.nav-group-btn:hover {
    color: #ffffff;
    background: rgba(255, 255, 255, 0.08);
}
.nav-group-btn.has-active {
    color: #ffffff;
    font-weight: 600;
    background: rgba(255, 255, 255, 0.06);
}
.nav-group-chevron {
    font-size: 11px;
    transition: transform 0.2s ease;
    margin-left: auto;
    color: #6f84a7;
}
.nav-group-btn[aria-expanded="true"] .nav-group-chevron {
    transform: rotate(90deg);
    color: #ffffff;
}
.nav-submenu {
    padding-left: 6px;
    margin: 3px 0 6px 14px;
    border-left: 2px solid rgba(255, 255, 255, 0.12);
    display: grid;
    gap: 2px;
}
.nav-submenu a {
    padding: 7px 10px 7px 10px;
    font-size: 12.5px;
    color: #9bb0cc;
    border-radius: 6px;
    display: flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    transition: all .15s ease;
}
.nav-submenu a i {
    font-size: 13px;
    width: 16px;
    text-align: center;
    opacity: 0.85;
}
.nav-submenu a:hover {
    color: #ffffff;
    background: rgba(255, 255, 255, 0.08);
}
.nav-submenu a.active {
    color: #ffffff;
    background: var(--primary);
    font-weight: 600;
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.28);
}
.nav-submenu a.active i {
    opacity: 1;
}
</style>
