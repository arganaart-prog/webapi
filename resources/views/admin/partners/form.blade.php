@extends('layouts.admin')

@section('title', $heading)

@section('content')
<div class="admin-page-header">
    <a class="text-decoration-none d-inline-flex align-items-center gap-1" href="{{ route('admin.partners.index') }}">&larr; Kembali ke mitra</a>
    <div class="d-flex align-items-center gap-2 mt-2">
        <h1 class="h3 mb-0">{{ $heading }}</h1>
    </div>
</div>
<form class="card border-0 shadow-sm" method="POST" action="{{ $action }}">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif
    <div class="card-body p-4">
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label class="form-label" for="business_name">Nama mitra <span class="text-danger">*</span></label>
                <input class="form-control" id="business_name" name="business_name" value="{{ old('business_name', $partner->business_name) }}" required>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="contact_person">Nama kontak <span class="text-danger">*</span></label>
                <input class="form-control" id="contact_person" name="contact_person" value="{{ old('contact_person', $partner->contact_person) }}" required>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="whatsapp_number">Nomor WhatsApp <span class="text-danger">*</span></label>
                <input class="form-control" id="whatsapp_number" name="whatsapp_number" type="tel" value="{{ old('whatsapp_number', $partner->whatsapp_number) }}" placeholder="081234567890" required>
                <div class="form-text">Nomor lokal Indonesia disimpan dalam format +62.</div>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" id="email" name="email" type="email" value="{{ old('email', $partner->email) }}">
            </div>
            <div class="col-12">
                <label class="form-label" for="address">Alamat atau lokasi operasional</label>
                <textarea class="form-control" id="address" name="address" rows="2">{{ old('address', $partner->address) }}</textarea>
            </div>
            <div class="col-12">
                <label class="form-label" for="service_areas">Area layanan <span class="text-danger">*</span></label>
                <textarea class="form-control" id="service_areas" name="service_areas" rows="2" placeholder="Jakarta Selatan, Depok" required>{{ old('service_areas', implode(', ', $partner->service_areas ?? [])) }}</textarea>
                <div class="form-text">Pisahkan beberapa area dengan koma atau baris baru. Area untuk permintaan ongkir juga wajib dicantumkan pada setiap penawaran produk.</div>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="city">Kota</label>
                <input class="form-control" id="city" name="city" value="{{ old('city', $partner->city) }}">
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="province">Provinsi</label>
                <input class="form-control" id="province" name="province" value="{{ old('province', $partner->province) }}">
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status" required>
                    @foreach (['active' => 'Aktif', 'inactive' => 'Nonaktif'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $partner->status?->value ?? 'active') === $value)>{{ $label }}</option>
                    @endforeach
                    @if ($partner->exists && in_array($partner->status?->value, ['pending', 'suspended'], true))
                        <option value="{{ $partner->status->value }}" @selected(old('status', $partner->status->value) === $partner->status->value)>{{ $partner->status->value === 'pending' ? 'Pending (legacy)' : 'Suspended (legacy)' }}</option>
                    @endif
                </select>
            </div>
            <div class="col-12 col-md-6 d-flex align-items-end">
                <div class="form-check mb-2">
                    <input class="form-check-input" id="communication_consent" name="communication_consent" type="checkbox" value="1" @checked(old('communication_consent', $partner->communication_consent))>
                    <label class="form-check-label" for="communication_consent">Mitra menyetujui komunikasi operasional</label>
                    <div class="form-text">Wajib aktif agar permintaan ongkir dapat dikirim ke WhatsApp mitra.</div>
                </div>
            </div>
            <div class="col-12">
                <label class="form-label" for="notes">Catatan internal</label>
                <textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes', $partner->notes) }}</textarea>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-end gap-2 p-3">
        <a class="btn btn-outline-secondary" href="{{ route('admin.partners.index') }}">Batal</a>
        <button class="btn btn-success" type="submit">Simpan mitra</button>
    </div>
</form>
@endsection
