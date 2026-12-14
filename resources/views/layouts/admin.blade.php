<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin Katalog') - Floragate</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-success">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="{{ route('admin.dashboard') }}">Floragate Admin</a>
        @auth
            <div class="d-flex align-items-center gap-3">
                <a class="text-white text-decoration-none" href="{{ route('admin.products.index') }}">Produk</a>
                <a class="text-white text-decoration-none" href="{{ route('admin.categories.index') }}">Kategori</a>
                <a class="text-white text-decoration-none" href="{{ route('admin.partners.index') }}">Mitra</a>
                <a class="text-white text-decoration-none" href="{{ route('admin.offers.index') }}">Penawaran</a>
                <span class="text-white-50 small d-none d-md-inline">{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-light" type="submit">Keluar</button>
                </form>
            </div>
        @endauth
    </div>
</nav>
<main class="container py-4">
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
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
</body>
</html>
