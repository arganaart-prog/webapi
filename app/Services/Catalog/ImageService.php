<?php

namespace App\Services\Catalog;

use App\Models\PartnerProduct;
use App\Models\Category;
use App\Models\CategoryCatalogImage;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use RuntimeException;
use Throwable;

class ImageService
{
    public const MAX_OUTPUT_BYTES = 204800;

    private const MAX_UPLOAD_KILOBYTES = 10240;
    private const MAX_CATEGORY_CATALOG_UPLOAD_KILOBYTES = 25600;
    private const MAX_IMAGE_PIXELS = 40000000;
    private const ALLOWED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
    private const IMAGE_SIZES = [
        'thumbnail' => ['width' => 300, 'height' => 300],
        'medium' => ['width' => 800, 'height' => 800],
        'large' => ['width' => 1200, 'height' => 1200],
    ];

    public function uploadProductImage(Product $product, UploadedFile $file, array $data = []): ProductImage
    {
        $this->validateImage($file);

        return $this->storeImage(
            $product,
            null,
            $file,
            (string) ($data['image_type'] ?? 'catalog'),
            'public',
            $data
        );
    }

    public function uploadPartnerOfferImage(
        PartnerProduct $offer,
        UploadedFile $file,
        string $imageType
    ): ProductImage {
        if (!in_array($imageType, ['showcase', 'partner_reference'], true)) {
            throw new \InvalidArgumentException('Unsupported partner offer image type.');
        }

        $this->validateImage($file);

        return $this->storeImage(
            $offer->product,
            $offer,
            $file,
            $imageType,
            $imageType === 'showcase' ? 'public' : 'local',
            ['alt_text' => $imageType === 'showcase' ? $offer->design_name : 'Referensi internal mitra']
        );
    }

    public function uploadMultipleImages(Product $product, array $files, array $data = []): array
    {
        $uploadedImages = [];

        foreach ($files as $index => $file) {
            if (!$file instanceof UploadedFile) {
                throw new \InvalidArgumentException("File at index {$index} is not a valid upload.");
            }

            $imageData = $data[$index] ?? [];
            if ($index === 0 && !isset($imageData['is_primary'])) {
                $imageData['is_primary'] = true;
            }

            $uploadedImages[] = $this->uploadProductImage($product, $file, $imageData);
        }

        return $uploadedImages;
    }

    public function uploadCategoryCatalog(Category $category, array $files): array
    {
        $uploaded = [];
        $sortOrder = (int) $category->catalogImages()->max('sort_order') + 1;

        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) {
                throw new \InvalidArgumentException('Catalog uploads must be valid image files.');
            }

            $this->validateImage($file, self::MAX_CATEGORY_CATALOG_UPLOAD_KILOBYTES);
            $contents = $this->compressImage($file);
            $path = 'categories/'.$category->id.'/catalog/'.Str::uuid().'.jpg';

            if (!Storage::disk('public')->put($path, $contents)) {
                throw new RuntimeException('Unable to store the category catalog image.');
            }

            try {
                $uploaded[] = CategoryCatalogImage::create([
                    'category_id' => $category->id,
                    'image_path' => $path,
                    'disk' => 'public',
                    'sort_order' => $sortOrder++,
                ]);
            } catch (Throwable $exception) {
                $this->deleteStoredFile('public', $path);
                throw $exception;
            }
        }

        return $uploaded;
    }

    public function deleteCategoryCatalogImage(CategoryCatalogImage $image): void
    {
        $image->delete();
        $this->deleteStoredFile($image->disk, $image->image_path);
    }

    public function deleteProductImage(ProductImage $productImage): bool
    {
        DB::transaction(function () use ($productImage): void {
            if ($productImage->is_primary && $productImage->partner_product_id === null) {
                $replacement = ProductImage::query()
                    ->where('product_id', $productImage->product_id)
                    ->whereNull('partner_product_id')
                    ->where('id', '!=', $productImage->id)
                    ->where('is_current', true)
                    ->orderBy('sort_order')
                    ->first();

                if ($replacement) {
                    $replacement->update(['is_primary' => true]);
                }
            }

            $productImage->delete();
        });

        $this->deleteStoredFile($productImage->disk, $productImage->image_path);

        return true;
    }

    public function deleteStoredFileForAdmin(ProductImage $productImage): void
    {
        $this->deleteStoredFile($productImage->disk, $productImage->image_path);
    }

    public function setAsPrimary(ProductImage $productImage): bool
    {
        DB::transaction(function () use ($productImage): void {
            ProductImage::query()
                ->where('product_id', $productImage->product_id)
                ->whereNull('partner_product_id')
                ->where('is_current', true)
                ->update(['is_primary' => false]);

            $productImage->update(['is_primary' => true]);
        });

        return true;
    }

    public function updateSortOrder(array $imageOrder): bool
    {
        DB::transaction(function () use ($imageOrder): void {
            foreach ($imageOrder as $order => $imageId) {
                ProductImage::whereKey($imageId)->update(['sort_order' => $order]);
            }
        });

        return true;
    }

    public function getImageUrl(string $path, string $size = 'original', string $disk = 'public'): string
    {
        if ($size !== 'original' && isset(self::IMAGE_SIZES[$size])) {
            $resizedPath = $this->getResizedPath($path, $size);
            if (Storage::disk($disk)->exists($resizedPath)) {
                return Storage::disk($disk)->url($resizedPath);
            }
        }

        return Storage::disk($disk)->url($path);
    }

    public function getProductImageUrls(Product $product, bool $includeResized = true): array
    {
        return $product->images()
            ->whereNull('partner_product_id')
            ->where('image_type', '!=', 'partner_reference')
            ->where('is_current', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function (ProductImage $image) use ($includeResized): array {
                $imageData = [
                    'id' => $image->id,
                    'url' => $this->getImageUrl($image->image_path, 'original', $image->disk),
                    'alt_text' => $image->alt_text,
                    'is_primary' => $image->is_primary,
                    'image_type' => $image->image_type,
                    'sort_order' => $image->sort_order,
                ];

                if ($includeResized) {
                    foreach (array_keys(self::IMAGE_SIZES) as $size) {
                        $imageData["url_{$size}"] = $this->getImageUrl($image->image_path, $size, $image->disk);
                    }
                }

                return $imageData;
            })
            ->all();
    }

    public function productHasImages(int $productId): bool
    {
        return ProductImage::query()
            ->where('product_id', $productId)
            ->whereNull('partner_product_id')
            ->where('image_type', '!=', 'partner_reference')
            ->where('is_current', true)
            ->exists();
    }

    public function getPrimaryImage(Product $product): ?array
    {
        $image = $product->primaryImage;
        if (!$image) {
            return null;
        }

        return [
            'id' => $image->id,
            'url' => $this->getImageUrl($image->image_path, 'original', $image->disk),
            'url_thumbnail' => $this->getImageUrl($image->image_path, 'thumbnail', $image->disk),
            'url_medium' => $this->getImageUrl($image->image_path, 'medium', $image->disk),
            'alt_text' => $image->alt_text,
        ];
    }

    public function validateImageUploads(array $files): array
    {
        $errors = [];

        foreach ($files as $index => $file) {
            if (!$file instanceof UploadedFile) {
                $errors[] = "File at index {$index} is not a valid upload.";
                continue;
            }

            try {
                $this->validateImage($file);
            } catch (\InvalidArgumentException $exception) {
                $errors[] = "File '{$file->getClientOriginalName()}': {$exception->getMessage()}";
            }
        }

        return $errors;
    }

    public function getStorageStatistics(): array
    {
        $images = ProductImage::all();
        $totalSize = 0;

        foreach ($images as $image) {
            $disk = Storage::disk($image->disk);
            if ($disk->exists($image->image_path)) {
                $totalSize += $disk->size($image->image_path);
            }
        }

        $totalImages = $images->count();

        return [
            'total_images' => $totalImages,
            'total_size_bytes' => $totalSize,
            'total_size_mb' => round($totalSize / 1024 / 1024, 2),
            'average_size_kb' => $totalImages > 0 ? round($totalSize / $totalImages / 1024, 2) : 0,
        ];
    }

    private function storeImage(
        Product $product,
        ?PartnerProduct $offer,
        UploadedFile $file,
        string $imageType,
        string $disk,
        array $data
    ): ProductImage {
        $contents = $this->compressImage($file);
        $directory = $offer
            ? "offers/{$offer->id}/{$imageType}"
            : "products/{$product->id}";
        $path = $directory.'/'.Str::uuid().'.jpg';

        if (!Storage::disk($disk)->put($path, $contents)) {
            throw new RuntimeException('Unable to store the compressed image.');
        }

        $previous = collect();

        try {
            $image = DB::transaction(function () use ($product, $offer, $imageType, $disk, $path, $data, &$previous): ProductImage {
                if ($offer) {
                    $previous = ProductImage::query()
                        ->where('partner_product_id', $offer->id)
                        ->where('image_type', $imageType)
                        ->where('is_current', true)
                        ->lockForUpdate()
                        ->get();
                } elseif (!empty($data['is_primary'])) {
                    ProductImage::query()
                        ->where('product_id', $product->id)
                        ->whereNull('partner_product_id')
                        ->where('is_primary', true)
                        ->update(['is_primary' => false]);
                }

                $image = ProductImage::create([
                    'product_id' => $product->id,
                    'partner_product_id' => $offer?->id,
                    'image_path' => $path,
                    'disk' => $disk,
                    'image_type' => $imageType,
                    'alt_text' => $data['alt_text'] ?? $product->name,
                    'sort_order' => $data['sort_order'] ?? 0,
                    'is_primary' => $offer ? false : (bool) ($data['is_primary'] ?? false),
                    'is_current' => true,
                ]);

                if ($previous->isNotEmpty()) {
                    $previous->each->update(['is_current' => false]);
                }

                return $image;
            });
        } catch (Throwable $exception) {
            $this->deleteStoredFile($disk, $path);
            throw $exception;
        }

        foreach ($previous as $oldImage) {
            $this->deleteStoredFile($oldImage->disk, $oldImage->image_path);
        }

        return $image;
    }

    private function validateImage(
        UploadedFile $file,
        int $maxUploadKilobytes = self::MAX_UPLOAD_KILOBYTES
    ): void
    {
        $mime = strtolower((string) $file->getMimeType());
        $extension = strtolower($file->getClientOriginalExtension());
        $size = $file->getSize();
        $dimensions = @getimagesize($file->getPathname());

        if (!in_array($mime, self::ALLOWED_MIME_TYPES, true)
            || !in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new \InvalidArgumentException('Only JPEG, PNG, and WebP images are allowed.');
        }

        if ($size === false || $size > $maxUploadKilobytes * 1024) {
            $maxMegabytes = (int) ($maxUploadKilobytes / 1024);
            throw new \InvalidArgumentException("The source image must not exceed {$maxMegabytes} MB.");
        }

        if ($dimensions === false || ($dimensions[0] * $dimensions[1]) > self::MAX_IMAGE_PIXELS) {
            throw new \InvalidArgumentException('The image is invalid or its dimensions are too large.');
        }
    }

    private function compressImage(UploadedFile $file): string
    {
        $image = ImageManager::gd()->read($file->getPathname());
        $quality = 84;

        while (true) {
            $encoded = $image->toJpeg(quality: $quality, progressive: true, strip: true)->toString();
            if (strlen($encoded) <= self::MAX_OUTPUT_BYTES) {
                return $encoded;
            }

            if ($quality > 40) {
                $quality -= 10;
                continue;
            }

            $nextWidth = max(1, (int) floor($image->width() * 0.8));
            $nextHeight = max(1, (int) floor($image->height() * 0.8));
            if ($nextWidth === $image->width() && $nextHeight === $image->height()) {
                throw new RuntimeException('The image could not be compressed below 200 KB.');
            }

            $image = $image->scaleDown($nextWidth, $nextHeight);
            $quality = 80;
        }
    }

    private function getResizedPath(string $originalPath, string $size): string
    {
        $pathInfo = pathinfo($originalPath);

        return $pathInfo['dirname'].'/'.$size.'/'.$pathInfo['basename'];
    }

    private function deleteStoredFile(string $disk, string $path): void
    {
        if (Storage::disk($disk)->exists($path) && !Storage::disk($disk)->delete($path)) {
            Log::warning('Unable to remove an obsolete catalog image file.', [
                'disk' => $disk,
            ]);
        }
    }
}
