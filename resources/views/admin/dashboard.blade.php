@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="h3 mb-1">Dashboard katalog</h1>
        </div>
        <p class="text-secondary mb-0">Kelola produk utama Floragate.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a class="btn btn-success" href="{{ route('admin.products.create') }}">Tambah produk</a>
    </div>
</div>
<div class="row g-3">
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="d-flex align-items-center gap-2 text-secondary">Semua produk</div>
            <div class="display-6 fw-semibold">{{ $productCount }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="d-flex align-items-center gap-2 text-secondary">Produk aktif</div>
            <div class="display-6 fw-semibold">{{ $activeProductCount }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="d-flex align-items-center gap-2 text-secondary">Kategori</div>
            <div class="display-6 fw-semibold">{{ $categoryCount }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="d-flex align-items-center gap-2 text-secondary">Mitra</div>
            <div class="display-6 fw-semibold">{{ $partnerCount }}</div>
            <small class="text-secondary">{{ $activePartnerCount }} aktif</small>
        </div></div>
    </div>
</div>
<div class="mt-4 row g-2">
    <div class="col-6 col-lg-3"><a class="btn btn-outline-success w-100" href="{{ route('admin.products.index') }}">Lihat produk</a></div>
    <div class="col-6 col-lg-3"><a class="btn btn-outline-success w-100" href="{{ route('admin.categories.index') }}">Kelola kategori</a></div>
    <div class="col-6 col-lg-3"><a class="btn btn-outline-success w-100" href="{{ route('admin.partners.index') }}">Kelola mitra</a></div>
    <div class="col-6 col-lg-3"><a class="btn btn-outline-success w-100" href="{{ route('admin.offers.index') }}">Kelola penawaran</a></div>
</div>
@endsection
