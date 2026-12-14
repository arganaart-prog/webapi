@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Dashboard katalog</h1>
        <p class="text-secondary mb-0">Kelola produk utama Floragate.</p>
    </div>
    <a class="btn btn-success" href="{{ route('admin.products.create') }}">Tambah produk</a>
</div>
<div class="row g-3">
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-secondary">Semua produk</div><div class="display-6">{{ $productCount }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-secondary">Produk aktif</div><div class="display-6">{{ $activeProductCount }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-secondary">Kategori</div><div class="display-6">{{ $categoryCount }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-secondary">Mitra</div><div class="display-6">{{ $partnerCount }}</div>
            <small class="text-secondary">{{ $activePartnerCount }} aktif</small>
        </div></div>
    </div>
</div>
<div class="mt-4 d-flex gap-2">
    <a class="btn btn-outline-success" href="{{ route('admin.products.index') }}">Lihat produk</a>
    <a class="btn btn-outline-success" href="{{ route('admin.categories.index') }}">Kelola kategori</a>
    <a class="btn btn-outline-success" href="{{ route('admin.partners.index') }}">Kelola mitra</a>
    <a class="btn btn-outline-success" href="{{ route('admin.offers.index') }}">Kelola penawaran</a>
</div>
@endsection
