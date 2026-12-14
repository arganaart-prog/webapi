@extends('layouts.admin')

@section('title', $product->name)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <a class="text-decoration-none" href="{{ route('admin.products.index') }}">&larr; Daftar produk</a>
        <h1 class="h3 mt-2 mb-1">{{ $product->name }}</h1>
        <div class="text-secondary">{{ $product->code }} · {{ $product->category?->name }}</div>
    </div>
    <a class="btn btn-outline-primary" href="{{ route('admin.products.edit', $product) }}">Edit produk</a>
</div>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-6 col-md-3"><div class="text-secondary small">Status</div><span class="badge text-bg-success">{{ ucfirst($product->status) }}</span></div>
            <div class="col-6 col-md-3"><div class="text-secondary small">Penawaran mitra</div><strong>{{ $product->partnerProducts->count() }}</strong></div>
            <div class="col-12"><div class="text-secondary small">Deskripsi</div><p class="mb-0">{{ $product->description ?: 'Belum ada deskripsi.' }}</p></div>
            <div class="col-12"><div class="text-secondary small">Kata kunci</div><p class="mb-0">{{ implode(', ', $product->keywords ?? []) ?: '—' }}</p></div>
        </div>
    </div>
</div>
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white"><h2 class="h5 mb-0">Penawaran mitra</h2></div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th>Mitra</th><th>Desain</th><th>Kode</th><th>Harga mitra</th><th>Harga jual</th><th>Area</th><th>Showcase</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse ($product->partnerProducts as $offer)
                <tr>
                    <td>{{ $offer->partner?->business_name ?? '—' }}</td>
                    <td>{{ $offer->design_name ?? '—' }}</td>
                    <td>{{ $offer->code ?? '—' }}</td>
                    <td>{{ $offer->partner_price !== null ? 'Rp '.number_format((float) $offer->partner_price, 0, ',', '.') : '—' }}</td>
                    <td>{{ $offer->floragate_price !== null ? 'Rp '.number_format((float) $offer->floragate_price, 0, ',', '.') : '—' }}</td>
                    <td>{{ implode(', ', $offer->service_areas ?? []) ?: ($offer->service_area_unavailable ? 'Belum tersedia' : '—') }}</td>
                    <td>
                        @if ($offer->showcaseImage)
                            <img src="{{ $offer->showcaseImage->url }}" alt="Showcase {{ $offer->design_name }}" style="width: 64px; height: 64px; object-fit: cover" class="rounded">
                        @else
                            <span class="text-secondary">Belum ada</span>
                        @endif
                    </td>
                    <td><span class="badge text-bg-{{ $offer->status === 'active' ? 'success' : ($offer->status === 'archived' ? 'secondary' : 'warning') }}">{{ ucfirst($offer->status ?? 'draft') }}</span></td>
                    <td class="text-nowrap">
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.offers.edit', $offer) }}">Edit</a>
                        @if ($offer->status !== 'archived')
                            <form class="d-inline" method="POST" action="{{ route('admin.offers.archive', $offer) }}" onsubmit="return confirm('Arsipkan penawaran ini? Riwayat pesanan tetap disimpan.')">
                                @csrf
                                <button class="btn btn-sm btn-outline-danger" type="submit">Arsip</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td class="text-center text-secondary py-4" colspan="9">Belum ada penawaran mitra.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
