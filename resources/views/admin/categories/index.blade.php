@extends('layouts.admin')

@section('title', 'Kategori')

@section('content')
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="h3 mb-1">Kategori</h1>
            @include('components.admin-info', ['text' => 'Kategori mengelompokkan produk agar pelanggan dapat menemukan katalog dengan lebih mudah.'])
        </div>
        <p class="text-secondary mb-0">Kategori nonaktif tidak dihapus; produk terkait tetap dipertahankan.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a class="btn btn-success" href="{{ route('admin.categories.create') }}">Tambah kategori</a>
        @include('components.admin-info', ['text' => 'Menambah kategori baru dengan nama, slug, urutan, dan status.'])
    </div>
</div>
<form class="card card-body border-0 shadow-sm mb-3" method="GET">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-8">
            <label class="form-label" for="search">Nama atau slug</label>
            <input class="form-control" id="search" name="search" value="{{ request('search') }}" placeholder="Cari kategori...">
        </div>
        <div class="col-7 col-md-2">
            <label class="form-label" for="status">Status</label>
            <select class="form-select" id="status" name="status">
                <option value="">Semua</option>
                <option value="active" @selected(request('status') === 'active')>Aktif</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
            </select>
        </div>
        <div class="col-5 col-md-2"><button class="btn btn-outline-success w-100" type="submit">Filter</button></div>
    </div>
</form>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Nama</th><th>Slug</th><th>Produk</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($categories as $category)
                <tr>
                    <td class="fw-semibold">{{ $category->name }}</td>
                    <td>{{ $category->slug }}</td>
                    <td>{{ $category->products_count }}</td>
                    <td><span class="badge text-bg-{{ $category->is_active ? 'success' : 'secondary' }}">{{ $category->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.categories.edit', $category) }}">Edit</a>
                        @include('components.admin-info', ['text' => 'Mengubah nama, slug, deskripsi, urutan, atau status kategori.'])
                        @if ($category->is_active)
                            <form class="d-inline" method="POST" action="{{ route('admin.categories.deactivate', $category) }}" onsubmit="return confirm('Nonaktifkan kategori ini? Produk terkait tetap tersimpan.')">
                                @csrf
                                <button class="btn btn-sm btn-outline-danger" type="submit">Nonaktifkan</button>
                            </form>
                            @include('components.admin-info', ['text' => 'Menutup kategori dari katalog tanpa menghapus produk yang menggunakannya.'])
                        @endif
                        <form class="d-inline" method="POST" action="{{ route('admin.categories.destroy', $category) }}" onsubmit="return confirm('Hapus kategori ini secara permanen? Tindakan ini tidak dapat dibatalkan.')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                        </form>
                        @include('components.admin-info', ['text' => 'Menghapus permanen kategori yang tidak lagi digunakan oleh produk.'])
                    </td>
                </tr>
            @empty
                <tr><td class="text-center text-secondary py-4" colspan="5">Belum ada kategori.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $categories->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
