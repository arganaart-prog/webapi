@extends('layouts.admin')

@section('title', $heading)

@section('content')
<div class="admin-page-header">
    <a class="text-decoration-none d-inline-flex align-items-center gap-1" href="{{ route('admin.categories.index') }}">&larr; Kembali ke kategori</a>
    <div class="d-flex align-items-center gap-2 mt-2">
        <h1 class="h3 mb-0">{{ $heading }}</h1>
        @include('components.admin-info', ['text' => 'Gunakan formulir ini untuk mengatur nama, slug, deskripsi, urutan, dan status kategori.'])
    </div>
</div>
<form class="card border-0 shadow-sm" method="POST" action="{{ $action }}">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif
    <div class="card-body p-4">
        <div class="mb-3">
            <label class="form-label" for="name">Nama kategori <span class="text-danger">*</span></label>
            <input class="form-control" id="name" name="name" value="{{ old('name', $category->name) }}" maxlength="255" required>
        </div>
        <div class="mb-3">
            <label class="form-label" for="slug">Slug</label>
            <input class="form-control" id="slug" name="slug" value="{{ old('slug', $category->slug) }}" maxlength="255">
            <div class="form-text">Jika kosong, slug dibuat dari nama kategori.</div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="description">Deskripsi</label>
            <textarea class="form-control" id="description" name="description" rows="3" maxlength="5000">{{ old('description', $category->description) }}</textarea>
        </div>
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label class="form-label" for="sort_order">Urutan tampil</label>
                <input class="form-control" id="sort_order" name="sort_order" type="number" min="0" value="{{ old('sort_order', $category->sort_order ?? 0) }}">
            </div>
            <div class="col-12 col-md-6 d-flex align-items-end">
                <div class="form-check mb-2">
                    <input class="form-check-input" id="is_active" name="is_active" type="checkbox" value="1" @checked(old('is_active', $category->is_active ?? true))>
                    <label class="form-check-label" for="is_active">Kategori aktif</label>
                </div>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-end gap-2 p-3">
        <a class="btn btn-outline-secondary" href="{{ route('admin.categories.index') }}">Batal</a>
        <button class="btn btn-success" type="submit">Simpan kategori</button>
    </div>
</form>
@endsection
