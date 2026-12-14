<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin Katalog') - Floragate</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --floragate-green: #198754;
            --floragate-green-dark: #146c43;
            --floragate-mint: #edf7f1;
            --admin-ink: #1f2937;
        }
        body {
            min-height: 100vh;
            color: var(--admin-ink);
            background: #f3f5f3;
        }
        .admin-navbar {
            min-height: 64px;
            border: 0;
            background: rgba(255,255,255,.96) !important;
            box-shadow: 0 1px 0 rgba(31,41,55,.08);
            backdrop-filter: blur(14px);
        }
        .admin-navbar .navbar-brand { color: #1f2937 !important; }
        .admin-brand-mark {
            width: 38px;
            height: 38px;
            display: inline-grid;
            place-items: center;
            border-radius: 12px;
            background: #e9f5ef;
            color: #16794c;
            border: 0;
        }
        .admin-nav-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 42px;
            padding: 8px 10px;
            border-radius: 12px;
            color: #69756f !important;
            font-weight: 600;
            text-decoration: none;
            transition: .2s ease;
        }
        .admin-nav-link:hover,
        .admin-nav-link.active {
            color: #16794c !important;
            background: #edf6f1;
        }
        .admin-main {
            max-width: 1320px;
            padding-top: 28px !important;
            padding-bottom: 48px !important;
        }
        .admin-page-header {
            padding: 6px 2px 18px;
        }
        .admin-page-header h1 {
            letter-spacing: -.02em;
        }
        .card {
            border-radius: 16px;
        }
        .card.border-0.shadow-sm,
        .card.card-body {
            box-shadow: 0 12px 32px rgba(31,41,55,.07) !important;
        }
        .card-body.p-4 {
            padding: 1.5rem !important;
        }
        .form-control,
        .form-select,
        .btn {
            border-radius: 10px;
        }
        .form-control,
        .form-select {
            min-height: 44px;
        }
        .form-control:focus,
        .form-select:focus {
            border-color: #74b994;
            box-shadow: 0 0 0 .25rem rgba(25,135,84,.12);
        }
        .btn {
            min-height: 40px;
            font-weight: 600;
            box-shadow: none;
        }
        .btn-success {
            border: 0;
            background: linear-gradient(135deg, #198754, #22a36a);
        }
        .admin-info-button {
            width: 22px;
            height: 22px;
            flex: 0 0 22px;
            display: inline-grid;
            place-items: center;
            padding: 0;
            border: 0;
            border-radius: 50%;
            background: #e8f4ed;
            color: #16794c;
            font-size: 12px;
            font-weight: 800;
            line-height: 1;
            vertical-align: middle;
            cursor: pointer;
            transition: .18s ease;
        }
        .admin-info-button:hover,
        .admin-info-button:focus-visible,
        .admin-info-button.is-open {
            color: #fff;
            background: #198754;
            transform: scale(1.08);
            outline: none;
        }
        .admin-info-popover {
            position: fixed;
            z-index: 1080;
            width: min(300px, calc(100vw - 32px));
            padding: 12px 14px;
            border: 1px solid #dfe8e2;
            border-radius: 12px;
            background: #fff;
            color: #374151;
            box-shadow: 0 16px 42px rgba(31,41,55,.18);
            font-size: 13px;
            line-height: 1.5;
        }
        .admin-info-popover::before {
            content: "";
            position: absolute;
            width: 10px;
            height: 10px;
            left: 18px;
            top: -6px;
            transform: rotate(45deg);
            background: #fff;
            border-left: 1px solid #dfe8e2;
            border-top: 1px solid #dfe8e2;
        }
        .table-responsive {
            border-radius: 18px;
        }
        .table > :not(caption) > * > * {
            padding: 14px 14px;
        }
        .admin-mobile-menu {
            display: none;
        }
        .admin-bottom-nav {
            display: none;
        }
        @media (max-width: 991.98px) {
            .admin-navbar {
                min-height: 64px;
            }
            .admin-navbar .container {
                padding-inline: 14px;
            }
            .admin-desktop-nav {
                display: none !important;
            }
            .admin-main {
                padding: 18px 12px 92px !important;
            }
            .admin-page-header {
                padding: 2px 0 14px;
            }
            .admin-page-header .btn {
                width: 100%;
            }
            .card-body.p-4 {
                padding: 1rem !important;
            }
            .card-footer {
                flex-direction: column-reverse;
            }
            .card-footer .btn {
                width: 100%;
            }
            .table-responsive {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            .table-responsive table {
                min-width: 760px;
            }
            .table-responsive table th:last-child,
            .table-responsive table td:last-child {
                min-width: 190px;
                position: sticky;
                right: 0;
                background: #fff;
            }
            .table-responsive table {
                min-width: 0 !important;
            }
            .table-responsive thead {
                display: none;
            }
            .table-responsive tbody {
                display: grid;
                gap: 10px;
                padding: 10px;
            }
            .table-responsive tbody tr {
                display: block;
                border: 1px solid rgba(31,41,55,.07);
                border-radius: 14px;
                background: #fff;
                box-shadow: 0 6px 18px rgba(31,41,55,.05);
            }
            .table-responsive tbody td,
            .table-responsive tbody td:last-child {
                position: static;
                min-width: 0;
                display: flex;
                justify-content: space-between;
                gap: 12px;
                align-items: center;
                border: 0;
                padding: 9px 12px !important;
                background: transparent;
            }
            .table-responsive tbody td:first-child {
                padding-top: 14px !important;
                border-radius: 14px 14px 0 0;
            }
            .table-responsive tbody td:last-child {
                justify-content: flex-end;
                padding-bottom: 14px !important;
                border-radius: 0 0 14px 14px;
            }
            .admin-bottom-nav {
                position: fixed;
                z-index: 1050;
                left: 10px;
                right: 10px;
                bottom: 10px;
                display: grid;
                grid-template-columns: repeat(5, minmax(0, 1fr));
                gap: 2px;
                padding: 7px 5px calc(7px + env(safe-area-inset-bottom));
                border: 1px solid rgba(31,41,55,.08);
                border-radius: 18px;
                background: rgba(255,255,255,.96);
                box-shadow: 0 12px 34px rgba(31,41,55,.16);
                backdrop-filter: blur(14px);
            }
            .admin-bottom-nav a {
                min-width: 0;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 2px;
                min-height: 48px;
                border-radius: 12px;
                color: #7a8580;
                font-size: 10px;
                font-weight: 700;
                text-decoration: none;
            }
            .admin-bottom-nav a.active {
                color: #16794c;
                background: #edf6f1;
            }
            .admin-bottom-nav .nav-icon {
                width: 18px;
                height: 18px;
                display: grid;
                place-items: center;
                font-size: 14px;
            }
        }
    </style>
</head>
<body class="bg-light">
<nav class="navbar admin-navbar navbar-dark">
    <div class="container-fluid px-lg-4">
        <a class="navbar-brand fw-semibold d-flex align-items-center gap-2" href="{{ route('admin.dashboard') }}">
            <span class="admin-brand-mark">F</span>
            <span>Floragate <span class="d-none d-sm-inline">Admin</span></span>
        </a>
        @auth
            <div class="admin-desktop-nav d-flex align-items-center gap-1">
                <a class="admin-nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">Beranda</a>
                <a class="admin-nav-link {{ request()->routeIs('admin.products.*') ? 'active' : '' }}" href="{{ route('admin.products.index') }}">Produk</a>
                <a class="admin-nav-link {{ request()->routeIs('admin.categories.*') ? 'active' : '' }}" href="{{ route('admin.categories.index') }}">Kategori</a>
                <a class="admin-nav-link {{ request()->routeIs('admin.partners.*') ? 'active' : '' }}" href="{{ route('admin.partners.index') }}">Mitra</a>
                <a class="admin-nav-link {{ request()->routeIs('admin.offers.*') ? 'active' : '' }}" href="{{ route('admin.offers.index') }}">Penawaran</a>
                <span class="text-secondary small d-none d-md-inline ms-2">{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-secondary" type="submit">Keluar</button>
                </form>
            </div>
            <div class="admin-mobile-actions d-lg-none">
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-secondary" type="submit" aria-label="Keluar">Keluar</button>
                </form>
            </div>
        @endauth
    </div>
</nav>
<main class="container admin-main">
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            <div class="fw-semibold">Periksa kembali data berikut:</div>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @yield('content')
</main>
@auth
<nav class="admin-bottom-nav" aria-label="Navigasi admin">
    <a class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><span class="nav-icon">⌂</span><span>Beranda</span></a>
    <a class="{{ request()->routeIs('admin.products.*') ? 'active' : '' }}" href="{{ route('admin.products.index') }}"><span class="nav-icon">▦</span><span>Produk</span></a>
    <a class="{{ request()->routeIs('admin.categories.*') ? 'active' : '' }}" href="{{ route('admin.categories.index') }}"><span class="nav-icon">≡</span><span>Kategori</span></a>
    <a class="{{ request()->routeIs('admin.partners.*') ? 'active' : '' }}" href="{{ route('admin.partners.index') }}"><span class="nav-icon">♙</span><span>Mitra</span></a>
    <a class="{{ request()->routeIs('admin.offers.*') ? 'active' : '' }}" href="{{ route('admin.offers.index') }}"><span class="nav-icon">◆</span><span>Penawaran</span></a>
</nav>
@endauth
<div class="admin-info-popover" id="admin-info-popover" hidden></div>
<script>
    (() => {
        const popover = document.getElementById('admin-info-popover');
        let activeButton = null;

        const closePopover = () => {
            if (popover) popover.hidden = true;
            if (activeButton) activeButton.classList.remove('is-open');
            activeButton = null;
        };

        document.querySelectorAll('[data-admin-info]').forEach((button) => {
            button.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();
                if (activeButton === button) {
                    closePopover();
                    return;
                }
                closePopover();
                activeButton = button;
                button.classList.add('is-open');
                popover.textContent = button.dataset.adminInfo;
                popover.hidden = false;

                const rect = button.getBoundingClientRect();
                const width = popover.offsetWidth;
                const left = Math.max(16, Math.min(rect.left - 18, window.innerWidth - width - 16));
                let top = rect.bottom + 10;
                if (top + popover.offsetHeight > window.innerHeight - 16) {
                    top = Math.max(16, rect.top - popover.offsetHeight - 10);
                }
                popover.style.left = `${left}px`;
                popover.style.top = `${top}px`;
            });
        });

        document.addEventListener('click', (event) => {
            if (!event.target.closest('[data-admin-info]') && !event.target.closest('#admin-info-popover')) {
                closePopover();
            }
        });
        window.addEventListener('resize', closePopover);
        window.addEventListener('scroll', closePopover, true);
    })();
</script>
</body>
</html>
