@extends('layouts.admin')

@section('title', 'Produk Utama')

@section('content')
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="h3 mb-1">Produk utama</h1>
            @include('components.admin-info', ['text' => 'Produk utama adalah induk katalog. Produk dapat memiliki banyak penawaran desain dari mitra.'])
        </div>
        <p class="text-secondary mb-0">Produk utama dapat memiliki beberapa penawaran mitra.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a class="btn btn-success" href="{{ route('admin.products.create') }}">Tambah produk</a>
        @include('components.admin-info', ['text' => 'Menambah produk utama baru beserta kategori dan kata kuncinya.'])
    </div>
</div>
<form class="card card-body border-0 shadow-sm mb-3" method="GET">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <label class="form-label" for="search">Nama atau kode</label>
            <input class="form-control" id="search" name="search" value="{{ request('search') }}" placeholder="Cari produk...">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="category_id">Kategori</label>
            <select class="form-select" id="category_id" name="category_id">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) request('category_id') === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="status">Status</label>
            <select class="form-select" id="status" name="status">
                <option value="">Semua status</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button class="btn btn-outline-success flex-grow-1" type="submit">Filter</button>
            <a class="btn btn-outline-secondary" href="{{ route('admin.products.index') }}">Reset</a>
        </div>
    </div>
</form>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Produk</th><th>Kategori</th><th>Penawaran</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
            @forelse ($products as $product)
                <tr>
                    <td><div class="fw-semibold">{{ $product->name }}</div><small class="text-secondary">{{ $product->code }}</small></td>
                    <td>{{ $product->category?->name ?? '—' }}</td>
                    <td>{{ $product->partner_products_count }}</td>
                    <td><span class="badge text-bg-{{ $product->status === 'active' ? 'success' : ($product->status === 'archived' ? 'secondary' : 'warning') }}">{{ ucfirst($product->status) }}</span></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.products.show', $product) }}">Detail</a>
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.products.edit', $product) }}">Edit</a>
                        @include('components.admin-info', ['text' => 'Mengubah nama, kategori, deskripsi, kata kunci, atau status produk.'])
                        @if ($product->status !== 'archived')
                            <form class="d-inline" method="POST" action="{{ route('admin.products.archive', $product) }}" onsubmit="return confirm('Arsipkan produk ini? Riwayatnya tetap disimpan.')">
                                @csrf
                                <button class="btn btn-sm btn-outline-danger" type="submit">Arsipkan</button>
                            </form>
                            @include('components.admin-info', ['text' => 'Mengubah status menjadi arsip tanpa menghapus riwayat atau relasi produk.'])
                        @endif
                        <form class="d-inline" method="POST" action="{{ route('admin.products.destroy', $product) }}" onsubmit="return confirm('Hapus produk ini secara permanen? Tindakan ini tidak dapat dibatalkan.')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                        </form>
                        @include('components.admin-info', ['text' => 'Menghapus permanen hanya jika produk tidak memiliki penawaran, stok, atau riwayat pesanan.'])
                    </td>
                </tr>
            @empty
                <tr><td class="text-center text-secondary py-4" colspan="5">Belum ada produk yang cocok dengan filter.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $products->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
