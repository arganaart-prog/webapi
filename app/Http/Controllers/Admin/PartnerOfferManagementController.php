<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PartnerStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Partner;
use App\Models\PartnerProduct;
use App\Models\Product;
use App\Services\Catalog\CatalogCodeGenerator;
use App\Services\Catalog\ImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Illuminate\View\View;

class PartnerOfferManagementController extends Controller
{
    public function index(Request $request): View
    {
        $offers = PartnerProduct::query()
            ->with(['product.category', 'partner'])
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->integer('product_id')))
            ->when($request->filled('partner_id'), fn ($query) => $query->where('partner_id', $request->integer('partner_id')))
            ->when($request->filled('category_id'), fn ($query) => $query->whereHas('product', fn ($product) => $product->where('category_id', $request->integer('category_id'))))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('area'), fn ($query) => $query->whereJsonContains('service_areas', trim((string) $request->input('area'))))
            ->when($request->filled('min_price'), fn ($query) => $query->where('floragate_price', '>=', $request->input('min_price')))
            ->when($request->filled('max_price'), fn ($query) => $query->where('floragate_price', '<=', $request->input('max_price')))
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.offers.index', [
            'offers' => $offers,
            'products' => Product::orderBy('name')->get(),
            'partners' => Partner::orderBy('business_name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'statuses' => ['draft', 'active', 'inactive'],
        ]);
    }

    public function create(): View
    {
        return view('admin.offers.form', $this->formData(new PartnerProduct(), 'Tambah penawaran mitra'));
    }

    public function store(
        Request $request,
        CatalogCodeGenerator $codes,
        ImageService $images
    ): RedirectResponse
    {
        $data = $this->validatedData($request);
        $this->assertValidAssociations($data);
        $requestedStatus = $data['status'];

        $offer = DB::transaction(function () use ($data, $codes): PartnerProduct {
            $attributes = $this->attributes($data);
            $attributes['status'] = 'draft';
            $offer = PartnerProduct::create($attributes);
            $offer->code = $codes->offerCode($offer);
            $offer->save();

            return $offer;
        });

        $this->saveUploadedImages($offer, $data, $images);
        if ($requestedStatus === 'active') {
            $this->assertPublicationReady($offer->fresh(), $data);
        }
        $offer->update(['status' => $requestedStatus]);

        return redirect()
            ->route('admin.offers.edit', $offer)
            ->with('success', 'Penawaran mitra berhasil dibuat.');
    }

    public function edit(PartnerProduct $offer): View
    {
        return view('admin.offers.form', $this->formData($offer, 'Edit penawaran mitra'));
    }

    public function update(
        Request $request,
        PartnerProduct $offer,
        ImageService $images
    ): RedirectResponse
    {
        $data = $this->validatedData($request, $offer);
        $this->assertValidAssociations($data, $offer);
        $requestedStatus = $data['status'];
        $attributes = $this->attributes($data);
        $attributes['status'] = $offer->status;
        $offer->update($attributes);

        $this->saveUploadedImages($offer->fresh(), $data, $images);
        if ($requestedStatus === 'active') {
            $this->assertPublicationReady($offer->fresh(), $data);
        }
        $offer->update(['status' => $requestedStatus]);

        return redirect()
            ->route('admin.offers.edit', $offer)
            ->with('success', 'Penawaran mitra berhasil diperbarui.');
    }

    public function destroy(PartnerProduct $offer, ImageService $images): RedirectResponse
    {
        if ($offer->deliveryQuotes()->exists()) {
            return redirect()
                ->route('admin.offers.index')
                ->with('error', 'Penawaran tidak dapat dihapus permanen karena masih memiliki riwayat kutipan pengiriman.');
        }

        $offerImages = $offer->images()->get();
        DB::transaction(function () use ($offer, $offerImages): void {
            foreach ($offerImages as $image) {
                $image->delete();
            }
            $offer->delete();
        });

        foreach ($offerImages as $image) {
            $images->deleteStoredFileForAdmin($image);
        }

        return redirect()
            ->route('admin.offers.index')
            ->with('success', 'Penawaran mitra berhasil dihapus permanen.');
    }

    public function deleteImage(
        PartnerProduct $offer,
        int $imageId,
        ImageService $images
    ): RedirectResponse {
        $image = $offer->images()->whereKey($imageId)->firstOrFail();
        if ($offer->status === 'active') {
            $offer->update(['status' => 'draft']);
        }

        $images->deleteProductImage($image);

        return redirect()
            ->route('admin.offers.edit', $offer)
            ->with('success', 'Gambar dihapus. Penawaran aktif dikembalikan menjadi draft.');
    }

    public function referenceImage(PartnerProduct $offer)
    {
        $image = $offer->partnerReferenceImage()->firstOrFail();
        abort_unless($image->disk === 'local', 404);

        return Storage::disk('local')->response($image->image_path, null, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(PartnerProduct $offer, string $heading): array
    {
        return [
            'offer' => $offer,
            'heading' => $heading,
            'products' => Product::whereIn('status', ['draft', 'active', 'inactive'])->orderBy('name')->get(),
            'partners' => Partner::orderBy('business_name')->get(),
            'action' => $offer->exists
                ? route('admin.offers.update', $offer)
                : route('admin.offers.store'),
            'method' => $offer->exists ? 'PUT' : 'POST',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?PartnerProduct $offer = null): array
    {
        $request->merge([
            'service_areas' => $this->splitList((string) $request->input('service_areas')),
            'partner_price' => $this->normalizeRupiahInput($request->input('partner_price')),
            'floragate_price' => $this->normalizeRupiahInput($request->input('floragate_price')),
        ]);

        $allowedStatuses = ['draft', 'active', 'inactive'];

        return $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'partner_id' => ['required', 'integer', 'exists:partners,id'],
            'partner_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'floragate_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'service_areas' => ['nullable', 'array'],
            'service_areas.*' => ['required', 'string', 'max:100'],
            'service_area_unavailable' => ['sometimes', 'boolean'],
            'showcase_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'partner_reference_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'production_estimate_hours' => ['nullable', 'integer', 'min:0', 'max:8760'],
            'production_notes' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in($allowedStatuses)],
        ]);
    }

    private function normalizeRupiahInput(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $value = preg_replace('/[^0-9.,]/', '', $value) ?? '';
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function assertValidAssociations(array $data, ?PartnerProduct $offer = null): void
    {
        $product = Product::findOrFail($data['product_id']);
        if (in_array($product->status, ['archived', 'discontinued', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'product_id' => 'Produk utama yang nonaktif atau dihapus tidak dapat menerima penawaran baru.',
            ]);
        }

        $partner = Partner::findOrFail($data['partner_id']);
        $sameExistingPartner = $offer && (int) $offer->partner_id === (int) $partner->id;
        $sameExistingProduct = $offer && (int) $offer->product_id === (int) $product->id;
        if ($offer && (!$sameExistingPartner || !$sameExistingProduct)) {
            throw ValidationException::withMessages([
                'partner_id' => 'Produk utama dan mitra tidak dapat diganti pada penawaran yang sudah dibuat.',
            ]);
        }

        if ($partner->status !== PartnerStatus::Active
            && (!$sameExistingPartner || $data['status'] === 'active')) {
            throw ValidationException::withMessages([
                'partner_id' => 'Mitra nonaktif tidak dapat menerima penawaran baru.',
            ]);
        }

        if ($data['status'] === 'active') {
            if ($product->status !== 'active') {
                throw ValidationException::withMessages(['status' => 'Produk utama harus aktif sebelum penawaran diterbitkan.']);
            }

            foreach (['partner_price', 'floragate_price'] as $field) {
                if (!isset($data[$field]) || $data[$field] === '') {
                    throw ValidationException::withMessages([$field => 'Harga wajib diisi untuk penawaran aktif.']);
                }
            }

            if (!$offer?->showcaseImage()->exists() && empty($data['showcase_image'])) {
                throw ValidationException::withMessages(['showcase_image' => 'Gambar showcase wajib tersedia sebelum penawaran diterbitkan.']);
            }

            if (!$offer?->partnerReferenceImage()->exists() && empty($data['partner_reference_image'])) {
                throw ValidationException::withMessages(['partner_reference_image' => 'Gambar referensi mitra wajib tersedia sebelum penawaran diterbitkan.']);
            }

            if (empty($data['service_areas']) && empty($data['service_area_unavailable'])) {
                throw ValidationException::withMessages([
                    'service_areas' => 'Tentukan area layanan atau tandai area belum tersedia untuk publikasi.',
                ]);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function saveUploadedImages(PartnerProduct $offer, array $data, ImageService $images): void
    {
        foreach ([
            'showcase_image' => 'showcase',
            'partner_reference_image' => 'partner_reference',
        ] as $field => $imageType) {
            $file = $data[$field] ?? null;
            if (!$file) {
                continue;
            }

            try {
                $images->uploadPartnerOfferImage($offer, $file, $imageType);
            } catch (\InvalidArgumentException|RuntimeException $exception) {
                throw ValidationException::withMessages([$field => $exception->getMessage()]);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function assertPublicationReady(PartnerProduct $offer, array $data): void
    {
        $offer->loadMissing(['product', 'partner', 'showcaseImage', 'partnerReferenceImage']);

        if ($offer->product?->status !== 'active') {
            throw ValidationException::withMessages(['status' => 'Produk utama harus aktif sebelum penawaran diterbitkan.']);
        }

        if ($offer->partner?->status !== PartnerStatus::Active) {
            throw ValidationException::withMessages(['status' => 'Mitra harus aktif sebelum penawaran diterbitkan.']);
        }

        foreach (['partner_price', 'floragate_price'] as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
                throw ValidationException::withMessages([$field => 'Harga wajib diisi untuk penawaran aktif.']);
            }
        }

        if (!$offer->showcaseImage) {
            throw ValidationException::withMessages(['showcase_image' => 'Gambar showcase wajib tersedia sebelum penawaran diterbitkan.']);
        }

        if (!$offer->partnerReferenceImage) {
            throw ValidationException::withMessages(['partner_reference_image' => 'Gambar referensi mitra wajib tersedia sebelum penawaran diterbitkan.']);
        }

        if (empty($data['service_areas']) && empty($data['service_area_unavailable'])) {
            throw ValidationException::withMessages([
                'service_areas' => 'Tentukan area layanan atau tandai area belum tersedia untuk publikasi.',
            ]);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        unset($data['showcase_image'], $data['partner_reference_image']);
        $data['service_areas'] = array_values($data['service_areas'] ?? []);
        $data['service_area_unavailable'] = (bool) ($data['service_area_unavailable'] ?? false);
        $data['design_name'] = 'Varian ukuran standar';

        return $data;
    }

    /**
     * @return array<int, string>
     */
    private function splitList(string $values): array
    {
        $items = preg_split('/[,;\r\n]+/', $values, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $items))));
    }
}
