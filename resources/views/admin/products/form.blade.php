@extends('layouts.admin')

@section('title', $heading)

@section('content')
<div class="admin-page-header">
    <a class="text-decoration-none d-inline-flex align-items-center gap-1" href="{{ route('admin.products.index') }}">&larr; Kembali ke produk</a>
    <div class="d-flex align-items-center gap-2 mt-2">
        <h1 class="h3 mb-0">{{ $heading }}</h1>
        @include('components.admin-info', ['text' => 'Gunakan formulir ini untuk membuat atau memperbarui produk utama dan kata kunci pencariannya.'])
    </div>
</div>
<form class="card border-0 shadow-sm" method="POST" action="{{ $action }}">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif
    <div class="card-body p-4">
        @if ($product->exists)
            <div class="mb-3">
                <label class="form-label" for="code">Kode produk</label>
                <input class="form-control" id="code" value="{{ $product->code }}" readonly>
                <div class="form-text">Kode dibuat otomatis dan tidak berubah saat nama produk diedit.</div>
            </div>
        @endif
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label class="form-label" for="name">Nama produk <span class="text-danger">*</span></label>
                <input class="form-control" id="name" name="name" value="{{ old('name', $product->name) }}" maxlength="255" required>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="category_id">Kategori <span class="text-danger">*</span></label>
                <select class="form-select" id="category_id" name="category_id" required>
                    <option value="">Pilih kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id', $product->category_id) === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12">
                <label class="form-label" for="description">Deskripsi</label>
                <textarea class="form-control" id="description" name="description" rows="4" maxlength="10000">{{ old('description', $product->description) }}</textarea>
            </div>
            <div class="col-12 col-md-8">
                <label class="form-label" for="keywords">Kata kunci / sinonim</label>
                <textarea class="form-control" id="keywords" name="keywords" rows="2" maxlength="2000" placeholder="Pisahkan dengan koma atau baris baru">{{ old('keywords', implode(', ', $product->keywords ?? [])) }}</textarea>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status" required>
                    @foreach (['draft' => 'Draft', 'active' => 'Aktif', 'archived' => 'Arsip'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $product->status) === $value)>{{ $label }}</option>
                    @endforeach
                    @if ($product->exists && in_array($product->status, ['inactive', 'discontinued'], true))
                        <option value="{{ $product->status }}" @selected(old('status', $product->status) === $product->status)>{{ $product->status === 'inactive' ? 'Nonaktif (legacy)' : 'Dihentikan (legacy)' }}</option>
                    @endif
                </select>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-end gap-2 p-3">
        <a class="btn btn-outline-secondary" href="{{ route('admin.products.index') }}">Batal</a>
        <button class="btn btn-success" type="submit">Simpan produk</button>
    </div>
</form>
@endsection
