@extends('layouts.admin')

@section('title', 'Mitra Florist')

@section('content')
<div class="admin-page-header d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="h3 mb-1">Mitra florist</h1>
            @include('components.admin-info', ['text' => 'Mitra adalah florist yang menyediakan penawaran, stok, dan area layanan.'])
        </div>
        <p class="text-secondary mb-0">Mitra nonaktif tetap tersimpan beserta riwayat penawarannya.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a class="btn btn-success" href="{{ route('admin.partners.create') }}">Tambah mitra</a>
        @include('components.admin-info', ['text' => 'Menambah florist mitra beserta kontak dan area layanan.'])
    </div>
</div>
<form class="card card-body border-0 shadow-sm mb-3" method="GET">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-8">
            <label class="form-label" for="search">Nama, kontak, atau WhatsApp</label>
            <input class="form-control" id="search" name="search" value="{{ request('search') }}" placeholder="Cari mitra...">
        </div>
        <div class="col-8 col-md-2">
            <label class="form-label" for="status">Status</label>
            <select class="form-select" id="status" name="status">
                <option value="">Semua</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-4 col-md-2"><button class="btn btn-outline-success w-100" type="submit">Filter</button></div>
    </div>
</form>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Mitra</th><th>Kontak</th><th>Area layanan</th><th>Penawaran</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($partners as $partner)
                @php($status = $partner->status->value)
                <tr>
                    <td class="fw-semibold">{{ $partner->business_name }}</td>
                    <td>{{ $partner->contact_person }}<br><small class="text-secondary">{{ $partner->whatsapp_number }}</small></td>
                    <td>{{ implode(', ', $partner->service_areas ?? []) }}</td>
                    <td>{{ $partner->partner_products_count }}</td>
                    <td><span class="badge text-bg-{{ $status === 'active' ? 'success' : 'secondary' }}">{{ ucfirst($status) }}</span></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.partners.edit', $partner) }}">Edit</a>
                        @include('components.admin-info', ['text' => 'Mengubah data mitra, nomor WhatsApp, area layanan, status, dan persetujuan komunikasi.'])
                        <form class="d-inline" method="POST" action="{{ route('admin.partners.destroy', $partner) }}" onsubmit="return confirm('Hapus mitra ini secara permanen? Tindakan ini tidak dapat dibatalkan.')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
                        </form>
                        @include('components.admin-info', ['text' => 'Menghapus permanen mitra yang tidak memiliki penawaran atau riwayat transaksi.'])
                    </td>
                </tr>
            @empty
                <tr><td class="text-center text-secondary py-4" colspan="6">Belum ada mitra.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $partners->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
