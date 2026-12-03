<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>@yield('title','Dashboard') - DenFin ERP</title>
    <!-- Prevent FOUC: synchronize sidebar pinned state before first render -->
    <script>
        (function() {
            try {
                if (localStorage.getItem('denfin_sidebar_pinned') === 'true') {
                    document.documentElement.classList.add('sidebar-pinned');
                }
            } catch(e) {}
        })();
    </script>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.4.3/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <link href="{{ asset('css/app-theme.css') }}" rel="stylesheet">
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar d-print-none">
            <x-sidebar-nav prefix="d" />
        </aside>

        <div class="offcanvas offcanvas-start sidebar-mobile d-print-none" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel">
            <div class="offcanvas-header">
                <span id="mobileSidebarLabel" class="visually-hidden">Main navigation</span>
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="offcanvas" aria-label="Close"></button>
            </div>
            <div class="offcanvas-body pt-0">
                <x-sidebar-nav prefix="m" />
            </div>
        </div>

        <div class="app-main">
            <header class="topbar d-print-none">
                <div class="d-flex align-items-center gap-3">
                    <button class="btn btn-light d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-controls="mobileSidebar" aria-label="Open navigation">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                    <div class="topbar-context">
                        <small>DenFin ERP</small>
                        <strong>@yield('title','Dashboard')</strong>
                    </div>
                </div>
                <div class="dropdown">
                    <button class="user-menu" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar">{{ str(auth()->user()->name)->explode(' ')->map(fn($part)=>str($part)->substr(0,1))->take(2)->join('') }}</span>
                        <span class="user-copy">
                            <strong>{{ auth()->user()->name }}</strong>
                            <small>{{ auth()->user()->isSuperAdmin() ? 'Super Admin' : (auth()->user()->isShopAdmin() ? 'Shop Admin' : 'Staff') . (auth()->user()->shop ? ' • ' . auth()->user()->shop->name : '') }}</small>
                        </span>
                        <i class="bi bi-chevron-down text-secondary small"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <form method="post" action="{{ route('logout') }}">
                                @csrf
                                <button class="dropdown-item text-danger">
                                    <i class="bi bi-box-arrow-right me-2"></i>Logout
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </header>

            <main class="page-wrap">
                @if(session('success'))
                    <div class="alert alert-success d-print-none d-flex align-items-center gap-2" role="status">
                        <i class="bi bi-check-circle-fill"></i>
                        <span>{{ session('success') }}</span>
                    </div>
                @endif
                @if(session('warning'))
                    <div class="alert alert-warning d-print-none d-flex align-items-center gap-2" role="alert">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span>{{ session('warning') }}</span>
                    </div>
                @endif
                @if(session('error'))
                    <div class="alert alert-danger d-print-none d-flex align-items-center gap-2" role="alert">
                        <i class="bi bi-exclamation-circle-fill"></i>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show d-print-none" role="alert">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                            <strong>Please check the following form errors:</strong>
                        </div>
                        <ul class="mb-0 ps-3">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif
                @yield('content')
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.4.3/dist/js/tom-select.complete.min.js"></script>
    <script>
        document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => {
            if (!confirm(f.dataset.confirm)) e.preventDefault();
        }));
        document.querySelectorAll('.searchable-select').forEach(el => new TomSelect(el, { create: false, allowEmptyOption: true }));
        document.querySelectorAll('form').forEach(f => f.addEventListener('submit', () => {
            const b = f.querySelector('button[type="submit"],button:not([type])');
            if (b && !b.disabled) {
                b.disabled = true;
                b.dataset.originalText = b.innerHTML;
                b.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Working...';
            }
        }));

        // Desktop Sidebar Pin / Unpin Toggle
        (function() {
            const pinBtn = document.getElementById('sidebarPinToggle');
            if (pinBtn) {
                pinBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const isPinned = document.documentElement.classList.toggle('sidebar-pinned');
                    try {
                        localStorage.setItem('denfin_sidebar_pinned', isPinned ? 'true' : 'false');
                    } catch(err) {}
                });
            }
        })();
    </script>
    @stack('scripts')
</body>
</html>
