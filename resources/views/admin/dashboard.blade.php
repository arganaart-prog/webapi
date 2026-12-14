@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="h3 mb-1">Dashboard katalog</h1>
            @include('components.admin-info', ['text' => 'Ringkasan jumlah produk, kategori, mitra, dan penawaran yang dapat dikelola dari panel admin.'])
        </div>
        <p class="text-secondary mb-0">Kelola produk utama Floragate.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a class="btn btn-success" href="{{ route('admin.products.create') }}">Tambah produk</a>
        @include('components.admin-info', ['text' => 'Membuka formulir untuk menambahkan produk baru beserta kategorinya.'])
    </div>
</div>
<div class="row g-3">
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="d-flex align-items-center gap-2 text-secondary">Semua produk @include('components.admin-info', ['text' => 'Total seluruh produk utama, termasuk draft dan yang diarsipkan.'])</div>
            <div class="display-6 fw-semibold">{{ $productCount }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="d-flex align-items-center gap-2 text-secondary">Produk aktif @include('components.admin-info', ['text' => 'Produk yang saat ini berstatus aktif dan dapat ditampilkan pada katalog.'])</div>
            <div class="display-6 fw-semibold">{{ $activeProductCount }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="d-flex align-items-center gap-2 text-secondary">Kategori @include('components.admin-info', ['text' => 'Jumlah kategori yang digunakan untuk mengelompokkan produk.'])</div>
            <div class="display-6 fw-semibold">{{ $categoryCount }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="d-flex align-items-center gap-2 text-secondary">Mitra @include('components.admin-info', ['text' => 'Total florist mitra beserta mitra yang masih aktif.'])</div>
            <div class="display-6 fw-semibold">{{ $partnerCount }}</div>
            <small class="text-secondary">{{ $activePartnerCount }} aktif</small>
        </div></div>
    </div>
</div>
<div class="mt-4 row g-2">
    <div class="col-6 col-lg-3"><div class="d-flex gap-2"><a class="btn btn-outline-success flex-grow-1" href="{{ route('admin.products.index') }}">Lihat produk</a>@include('components.admin-info', ['text' => 'Menampilkan daftar dan pencarian produk utama.'])</div></div>
    <div class="col-6 col-lg-3"><div class="d-flex gap-2"><a class="btn btn-outline-success flex-grow-1" href="{{ route('admin.categories.index') }}">Kelola kategori</a>@include('components.admin-info', ['text' => 'Menambah, mengubah, menonaktifkan, atau menghapus kategori.'])</div></div>
    <div class="col-6 col-lg-3"><div class="d-flex gap-2"><a class="btn btn-outline-success flex-grow-1" href="{{ route('admin.partners.index') }}">Kelola mitra</a>@include('components.admin-info', ['text' => 'Mengelola data kontak, wilayah layanan, dan status mitra.'])</div></div>
    <div class="col-6 col-lg-3"><div class="d-flex gap-2"><a class="btn btn-outline-success flex-grow-1" href="{{ route('admin.offers.index') }}">Kelola penawaran</a>@include('components.admin-info', ['text' => 'Mengelola desain dan harga penawaran setiap mitra.'])</div></div>
</div>
@endsection
