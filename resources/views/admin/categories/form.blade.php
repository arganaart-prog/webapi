@extends('layouts.admin')

@section('title', $heading)

@section('content')
<div class="admin-page-header">
    <a class="text-decoration-none d-inline-flex align-items-center gap-1" href="{{ route('admin.categories.index') }}">&larr; Kembali ke kategori</a>
    <div class="d-flex align-items-center gap-2 mt-2">
        <h1 class="h3 mb-0">{{ $heading }}</h1>
    </div>
</div>
<form class="card border-0 shadow-sm" method="POST" action="{{ $action }}" enctype="multipart/form-data">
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
        <div class="mb-3">
            <label class="form-label" for="catalog_images">Gambar katalog kategori</label>
            @if ($category->exists)
                @php($catalogImages = $category->catalogImages)
                @if ($catalogImages->isNotEmpty())
                    <div class="d-flex flex-wrap gap-3 mb-3">
                        @foreach ($catalogImages as $image)
                            <label class="border rounded p-2" style="width: 200px">
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk($image->disk)->url($image->image_path) }}" alt="Katalog {{ $category->name }}" style="width:100%; height:150px; object-fit:contain;">
                                <span class="form-check mt-2">
                                    <input class="form-check-input" name="delete_catalog_images[]" type="checkbox" value="{{ $image->id }}">
                                    <span class="form-check-label">Hapus gambar ini</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif
            @endif
            <input class="form-control" id="catalog_images" name="catalog_images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
            <div class="form-text">Bisa unggah hingga 10 gambar sekaligus, maksimal 25 MB per gambar. Gambar baru ditambahkan tanpa mengganti yang lama.</div>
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
