@extends('layouts.admin')

@section('title', $heading)

@section('content')
@php($serviceAreas = old('service_areas', $offer->service_areas ?? []))
@php($partnerPriceValue = old('partner_price', $offer->partner_price))
@php($floragatePriceValue = old('floragate_price', $offer->floragate_price))
@php($partnerPriceDisplay = $partnerPriceValue === null || $partnerPriceValue === '' ? '' : number_format((float) $partnerPriceValue, 0, ',', '.'))
@php($floragatePriceDisplay = $floragatePriceValue === null || $floragatePriceValue === '' ? '' : number_format((float) $floragatePriceValue, 0, ',', '.'))
<div class="admin-page-header">
    <a class="text-decoration-none d-inline-flex align-items-center gap-1" href="{{ route('admin.offers.index') }}">&larr; Kembali ke penawaran</a>
    <div class="d-flex align-items-center gap-2 mt-2">
        <h1 class="h3 mb-0">{{ $heading }}</h1>
    </div>
</div>
<div class="alert alert-light border mb-3">
    <strong>Penawaran adalah pilihan ukuran atau jumlah bunga dari satu mitra untuk satu produk utama.</strong>
    Contoh: produk utama “Bunga Papan Wedding” dapat memiliki beberapa penawaran dengan ukuran dan harga berbeda, tanpa nama desain.
</div>
<form class="card border-0 shadow-sm" method="POST" action="{{ $action }}" enctype="multipart/form-data">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif
    <div class="card-body p-4">
        @if ($offer->exists)
            <div class="mb-3">
                <label class="form-label" for="code">Kode penawaran</label>
                <input class="form-control" id="code" value="{{ $offer->code }}" readonly>
                <div class="form-text">Kode unik dan stabil; tidak bergantung pada nama produk atau mitra.</div>
            </div>
        @endif
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label class="form-label" for="product_id">Produk utama <span class="text-danger">*</span></label>
                <select class="form-select" id="product_id" name="{{ $offer->exists ? '' : 'product_id' }}" @disabled($offer->exists) required>
                    <option value="">Pilih produk</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected((string) old('product_id', $offer->product_id) === (string) $product->id)>{{ $product->name }} ({{ $product->code }})</option>
                    @endforeach
                </select>
                @if ($offer->exists)
                    <input type="hidden" name="product_id" value="{{ $offer->product_id }}">
                @endif
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="partner_id">Mitra aktif <span class="text-danger">*</span></label>
                <select class="form-select" id="partner_id" name="{{ $offer->exists ? '' : 'partner_id' }}" @disabled($offer->exists) required>
                    <option value="">Pilih mitra</option>
                    @foreach ($partners as $partner)
                        @if ($partner->status->value === 'active' || $partner->id === $offer->partner_id)
                            <option value="{{ $partner->id }}" @selected((string) old('partner_id', $offer->partner_id) === (string) $partner->id)>{{ $partner->business_name }}{{ $partner->status->value !== 'active' ? ' (nonaktif - riwayat)' : '' }}</option>
                        @endif
                    @endforeach
                </select>
                @if ($offer->exists)
                    <input type="hidden" name="partner_id" value="{{ $offer->partner_id }}">
                @endif
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="partner_price">Harga mitra (Rp)</label>
                <input class="form-control rupiah-input" id="partner_price" name="partner_price" inputmode="numeric" autocomplete="off" value="{{ $partnerPriceDisplay }}" placeholder="450.000">
                <div class="form-text">Masukkan Rp 450.000 sebagai <strong>450.000</strong>.</div>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="floragate_price">Harga jual Floragate (Rp)</label>
                <input class="form-control rupiah-input" id="floragate_price" name="floragate_price" inputmode="numeric" autocomplete="off" value="{{ $floragatePriceDisplay }}" placeholder="500.000">
                <div class="form-text">Masukkan manual; sistem tidak menghitung margin otomatis.</div>
            </div>
            <div class="col-12">
                <label class="form-label" for="service_areas">Area layanan penawaran</label>
                <textarea class="form-control" id="service_areas" name="service_areas" rows="2" placeholder="Jakarta Selatan, Depok">{{ is_array($serviceAreas) ? implode(', ', $serviceAreas) : $serviceAreas }}</textarea>
                <div class="form-text">Pisahkan dengan koma. Area pada penawaran inilah yang dipakai untuk mencocokkan permintaan ongkir; area profil mitra saja tidak cukup.</div>
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" id="service_area_unavailable" name="service_area_unavailable" type="checkbox" value="1" @checked(old('service_area_unavailable', $offer->service_area_unavailable))>
                    <label class="form-check-label" for="service_area_unavailable">Area layanan belum tersedia untuk publikasi</label>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="production_estimate_hours">Estimasi produksi (jam)</label>
                <input class="form-control" id="production_estimate_hours" name="production_estimate_hours" type="number" min="0" max="8760" value="{{ old('production_estimate_hours', $offer->production_estimate_hours) }}">
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status" required>
                    @foreach (['draft' => 'Draft', 'active' => 'Aktif', 'inactive' => 'Nonaktif'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $offer->status ?? 'draft') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="form-text">Agar bisa menerima permintaan ongkir, penawaran harus aktif, memiliki kedua harga, area layanan, serta gambar showcase dan referensi yang valid.</div>
            </div>
            <div class="col-12">
                <label class="form-label" for="production_notes">Keterangan produksi / konfirmasi</label>
                <textarea class="form-control" id="production_notes" name="production_notes" rows="2">{{ old('production_notes', $offer->production_notes) }}</textarea>
            </div>
            <div class="col-12">
                <label class="form-label" for="notes">Catatan internal</label>
                <textarea class="form-control" id="notes" name="notes" rows="2">{{ old('notes', $offer->notes) }}</textarea>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="showcase_image">Gambar showcase pelanggan</label>
                @if ($offer->showcaseImage)
                    <div class="mb-2"><img class="img-thumbnail" style="max-height: 180px" src="{{ $offer->showcaseImage->url }}" alt="Showcase {{ $offer->design_name }}"></div>
                @endif
                <input class="form-control" id="showcase_image" name="showcase_image" type="file" accept="image/jpeg,image/png,image/webp" onchange="previewImage(this, 'showcase-preview')">
                <div class="form-text">JPEG, PNG, atau WebP. Otomatis dikompres hingga maksimal 200 KB.</div>
                <img id="showcase-preview" class="img-thumbnail mt-2 d-none" style="max-height: 180px" alt="Preview showcase">
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="partner_reference_image">Referensi privat untuk mitra</label>
                @if ($offer->partnerReferenceImage)
                    <div class="mb-2"><img class="img-thumbnail" style="max-height: 180px" src="{{ route('admin.offers.reference-image', $offer) }}" alt="Referensi privat"></div>
                @endif
                <input class="form-control" id="partner_reference_image" name="partner_reference_image" type="file" accept="image/jpeg,image/png,image/webp" onchange="previewImage(this, 'reference-preview')">
                <div class="form-text">Disimpan privat dan hanya bisa dilihat oleh admin. Otomatis dikompres hingga maksimal 200 KB.</div>
                <img id="reference-preview" class="img-thumbnail mt-2 d-none" style="max-height: 180px" alt="Preview referensi mitra">
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-end gap-2 p-3">
        <a class="btn btn-outline-secondary" href="{{ route('admin.offers.index') }}">Batal</a>
        <button class="btn btn-success" type="submit">Simpan penawaran</button>
    </div>
</form>
@if ($offer->exists)
    @php($currentImages = $offer->images()->where('is_current', true)->get())
    @if ($currentImages->isNotEmpty())
        <div class="card border-0 shadow-sm mt-3">
            <div class="card-body d-flex flex-wrap gap-2">
                @foreach ($currentImages as $image)
                    <form method="POST" action="{{ route('admin.offers.images.destroy', [$offer, $image->id]) }}" onsubmit="return confirm('Hapus gambar ini? Penawaran aktif akan kembali menjadi draft.')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-outline-danger" type="submit">
                            Hapus {{ $image->image_type === 'showcase' ? 'showcase' : 'referensi mitra' }}
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
    @endif
@endif
<script>
    document.querySelectorAll('.rupiah-input').forEach(function (input) {
        input.addEventListener('input', function () {
            const digits = input.value.replace(/\D/g, '');
            input.value = digits
                ? new Intl.NumberFormat('id-ID').format(Number(digits))
                : '';
        });
    });

    function previewImage(input, targetId) {
        const preview = document.getElementById(targetId);
        const file = input.files && input.files[0];
        if (!file) {
            preview.classList.add('d-none');
            preview.removeAttribute('src');
            return;
        }
        preview.src = URL.createObjectURL(file);
        preview.classList.remove('d-none');
    }
</script>
@endsection
