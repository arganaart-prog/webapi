@extends('layouts.admin')

@section('title', 'Penawaran Mitra')

@section('content')
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="h3 mb-1">Penawaran mitra</h1>
            @include('components.admin-info', ['text' => 'Penawaran adalah desain spesifik milik mitra untuk satu produk utama.'])
        </div>
        <p class="text-secondary mb-0">Setiap desain merupakan penawaran terpisah, termasuk untuk mitra dan produk yang sama.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a class="btn btn-success" href="{{ route('admin.offers.create') }}">Tambah penawaran</a>
        @include('components.admin-info', ['text' => 'Menambah desain penawaran beserta harga, area layanan, dan gambar.'])
    </div>
</div>
<form class="card card-body border-0 shadow-sm mb-3" method="GET">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-3">
            <label class="form-label" for="product_id">Produk utama</label>
            <select class="form-select" id="product_id" name="product_id">
                <option value="">Semua produk</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected((string) request('product_id') === (string) $product->id)>{{ $product->name }} ({{ $product->code }})</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-2">
            <label class="form-label" for="partner_id">Mitra</label>
            <select class="form-select" id="partner_id" name="partner_id">
                <option value="">Semua mitra</option>
                @foreach ($partners as $partner)
                    <option value="{{ $partner->id }}" @selected((string) request('partner_id') === (string) $partner->id)>{{ $partner->business_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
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
        <div class="col-6 col-md-3">
            <label class="form-label" for="area">Area layanan</label>
            <input class="form-control" id="area" name="area" value="{{ request('area') }}" placeholder="Contoh: Depok">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="min_price">Harga jual minimal</label>
            <input class="form-control" id="min_price" name="min_price" type="number" min="0" value="{{ request('min_price') }}">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label" for="max_price">Harga jual maksimal</label>
            <input class="form-control" id="max_price" name="max_price" type="number" min="0" value="{{ request('max_price') }}">
        </div>
        <div class="col-6 col-md-3 d-flex gap-2">
            <button class="btn btn-outline-success flex-grow-1" type="submit">Filter</button>
            <a class="btn btn-outline-secondary" href="{{ route('admin.offers.index') }}">Reset</a>
        </div>
    </div>
</form>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Penawaran</th><th>Produk / kategori</th><th>Mitra</th><th>Harga mitra</th><th>Harga jual</th><th>Area</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($offers as $offer)
                <tr>
                    <td><div class="fw-semibold">{{ $offer->design_name }}</div><small class="text-secondary">{{ $offer->code }}</small></td>
                    <td>{{ $offer->product?->name }}<br><small class="text-secondary">{{ $offer->product?->category?->name }}</small></td>
                    <td>{{ $offer->partner?->business_name }}</td>
                    <td>{{ $offer->partner_price !== null ? 'Rp '.number_format((float) $offer->partner_price, 0, ',', '.') : '—' }}</td>
                    <td>{{ $offer->floragate_price !== null ? 'Rp '.number_format((float) $offer->floragate_price, 0, ',', '.') : '—' }}</td>
                    <td>{{ implode(', ', $offer->service_areas ?? []) ?: ($offer->service_area_unavailable ? 'Belum tersedia' : '—') }}</td>
                    <td><span class="badge text-bg-{{ $offer->status === 'active' ? 'success' : ($offer->status === 'archived' ? 'secondary' : 'warning') }}">{{ ucfirst($offer->status) }}</span></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.offers.edit', $offer) }}">Edit</a>
                        @include('components.admin-info', ['text' => 'Mengubah desain, harga, area layanan, status, catatan, dan gambar penawaran.'])
                        @if ($offer->status !== 'archived')
                            <form class="d-inline" method="POST" action="{{ route('admin.offers.archive', $offer) }}" onsubmit="return confirm('Arsipkan penawaran ini? Riwayat pesanan tetap disimpan.')">
                                @csrf
                                <button class="btn btn-sm btn-outline-danger" type="submit">Arsipkan</button>
                            </form>
                            @include('components.admin-info', ['text' => 'Mengubah penawaran menjadi arsip tanpa menghapus riwayatnya.'])
                        @endif
                        <form class="d-inline" method="POST" action="{{ route('admin.offers.destroy', $offer) }}" onsubmit="return confirm('Hapus penawaran ini secara permanen? Tindakan ini tidak dapat dibatalkan.')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                        </form>
                        @include('components.admin-info', ['text' => 'Menghapus permanen penawaran yang tidak memiliki riwayat kutipan pengiriman.'])
                    </td>
                </tr>
            @empty
                <tr><td class="text-center text-secondary py-4" colspan="8">Belum ada penawaran yang cocok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $offers->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
