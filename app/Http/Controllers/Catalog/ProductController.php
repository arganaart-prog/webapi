<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductRequest;
use App\Http\Requests\Catalog\UpdateProductRequest;
use App\Http\Requests\Catalog\UploadImageRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\ImageService;
use App\Services\Catalog\ProductSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    private ProductSearchService $productSearchService;
    private ImageService $imageService;

    public function __construct(
        ProductSearchService $productSearchService,
        ImageService $imageService
    ) {
        $this->productSearchService = $productSearchService;
        $this->imageService = $imageService;
    }

    /**
     * Display a listing of products.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = $request->get('per_page', 20);
        
        $products = $this->productSearchService->search(
            $request->all(),
            $perPage
        );

        return response()->json([
            'success' => true,
            'data' => $products,
            'message' => 'Products retrieved successfully',
        ]);
    }

    /**
     * Store a newly created product.
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $product = Product::create($request->validatedData());

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $product->load(['category', 'primaryImage']),
                'message' => 'Product created successfully',
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to create product: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified product.
     */
    public function show(Product $product): JsonResponse
    {
        $product->load([
            'category',
            'images' => function ($query) {
                $query->orderBy('sort_order');
            },
            'partners' => function ($query) {
                $query->where('status', 'active')
                      ->select('partners.id', 'business_name', 'city', 'service_areas');
            },
        ]);

        // Get image URLs
        $product->image_urls = $this->imageService->getProductImageUrls($product);

        return response()->json([
            'success' => true,
            'data' => $product,
            'message' => 'Product retrieved successfully',
        ]);
    }

    /**
     * Update the specified product.
     */
    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        try {
            DB::beginTransaction();

            $product->update($request->validatedData());

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $product->fresh()->load(['category', 'primaryImage']),
                'message' => 'Product updated successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to update product: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified product.
     */
    public function destroy(Product $product): JsonResponse
    {
        // Check if product has related records
        $hasRelations = $product->orderItems()->exists() || 
                       $product->stockRequests()->exists() || 
                       $product->partnerProducts()->exists();

        if ($hasRelations) {
            return response()->json([
                'success' => false,
                'error' => 'Cannot delete product that has related records (orders, stock requests, or partner associations). Please deactivate instead.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Delete associated images
            foreach ($product->images as $image) {
                $this->imageService->deleteProductImage($image);
            }

            // Soft delete product
            $product->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Product deleted successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to delete product: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Upload images for a product.
     */
    public function uploadImages(UploadImageRequest $request, Product $product): JsonResponse
    {
        try {
            DB::beginTransaction();

            $uploadedImages = $this->imageService->uploadMultipleImages(
                $product,
                $request->validatedData()['images'],
                [
                    'image_type' => $request->image_type,
                    'alt_text' => $request->alt_text,
                    'is_primary' => $request->is_primary,
                    'sort_order' => $request->sort_order,
                ]
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => [
                    'product_id' => $product->id,
                    'uploaded_count' => count($uploadedImages),
                    'images' => $uploadedImages,
                ],
                'message' => 'Images uploaded successfully',
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to upload images: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get product images.
     */
    public function getImages(Product $product): JsonResponse
    {
        $images = $this->imageService->getProductImageUrls($product);

        return response()->json([
            'success' => true,
            'data' => $images,
            'message' => 'Product images retrieved successfully',
        ]);
    }

    /**
     * Delete a product image.
     */
    public function deleteImage(Product $product, $imageId): JsonResponse
    {
        $image = $product->images()->find($imageId);

        if (!$image) {
            return response()->json([
                'success' => false,
                'error' => 'Image not found or does not belong to this product',
            ], 404);
        }

        try {
            $success = $this->imageService->deleteProductImage($image);

            if ($success) {
                return response()->json([
                    'success' => true,
                    'message' => 'Image deleted successfully',
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Failed to delete image',
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to delete image: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Set image as primary.
     */
    public function setPrimaryImage(Product $product, $imageId): JsonResponse
    {
        $image = $product->images()->find($imageId);

        if (!$image) {
            return response()->json([
                'success' => false,
                'error' => 'Image not found or does not belong to this product',
            ], 404);
        }

        try {
            $success = $this->imageService->setAsPrimary($image);

            if ($success) {
                return response()->json([
                    'success' => true,
                    'message' => 'Image set as primary successfully',
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Failed to set image as primary',
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to set image as primary: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update image sort order.
     */
    public function updateImageOrder(Request $request, Product $product): JsonResponse
    {
        $request->validate([
            'image_order' => ['required', 'array'],
            'image_order.*' => ['exists:product_images,id'],
        ]);

        try {
            $success = $this->imageService->updateSortOrder($request->image_order);

            if ($success) {
                return response()->json([
                    'success' => true,
                    'message' => 'Image order updated successfully',
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => 'Failed to update image order',
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to update image order: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get product recommendations.
     */
    public function getRecommendations(Request $request): JsonResponse
    {
        $recommendations = $this->productSearchService->getRecommendations(
            $request->all(),
            $request->get('limit', 6)
        );

        return response()->json([
            'success' => true,
            'data' => $recommendations,
            'message' => 'Product recommendations retrieved successfully',
        ]);
    }

    /**
     * Get featured products.
     */
    public function getFeaturedProducts(Request $request): JsonResponse
    {
        $limit = $request->get('limit', 8);
        $featuredProducts = $this->productSearchService->getFeaturedProducts($limit);

        return response()->json([
            'success' => true,
            'data' => $featuredProducts,
            'message' => 'Featured products retrieved successfully',
        ]);
    }

    /**
     * Bulk update product status.
     */
    public function bulkUpdateStatus(Request $request): JsonResponse
    {
        $request->validate([
            'product_ids' => ['required', 'array'],
            'product_ids.*' => ['exists:products,id'],
            'status' => ['required', 'in:active,inactive,discontinued'],
        ]);

        try {
            DB::beginTransaction();

            Product::whereIn('id', $request->product_ids)
                ->update(['status' => $request->status]);

            $updatedCount = Product::whereIn('id', $request->product_ids)->count();

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => [
                    'updated_count' => $updatedCount,
                ],
                'message' => "{$updatedCount} products updated successfully",
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to update products: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Bulk update featured status.
     */
    public function bulkUpdateFeatured(Request $request): JsonResponse
    {
        $request->validate([
            'product_ids' => ['required', 'array'],
            'product_ids.*' => ['exists:products,id'],
            'is_featured' => ['required', 'boolean'],
        ]);

        try {
            DB::beginTransaction();

            Product::whereIn('id', $request->product_ids)
                ->update(['is_featured' => $request->is_featured]);

            $updatedCount = Product::whereIn('id', $request->product_ids)->count();

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => [
                    'updated_count' => $updatedCount,
                ],
                'message' => "{$updatedCount} products updated successfully",
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to update products: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get product statistics.
     */
    public function statistics(): JsonResponse
    {
        $statistics = $this->productSearchService->getStatistics();

        return response()->json([
            'success' => true,
            'data' => $statistics,
            'message' => 'Product statistics retrieved successfully',
        ]);
    }

    /**
     * Get search suggestions.
     */
    public function searchSuggestions(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['required', 'string', 'min:2'],
        ]);

        $suggestions = $this->productSearchService->getSearchSuggestions(
            $request->search,
            $request->get('limit', 5)
        );

        return response()->json([
            'success' => true,
            'data' => $suggestions,
            'message' => 'Search suggestions retrieved successfully',
        ]);
    }

    /**
     * Get products with partner availability for a specific area.
     */
    public function productsWithAvailability(Request $request): JsonResponse
    {
        $request->validate([
            'area' => ['required', 'string'],
        ]);

        $products = $this->productSearchService->getProductsWithPartnerAvailability(
            $request->area,
            $request->except('area')
        );

        return response()->json([
            'success' => true,
            'data' => $products,
            'message' => 'Products with partner availability retrieved successfully',
        ]);
    }

    /**
     * Validate product code.
     */
    public function validateCode(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Z]{2}-\d{3}$/'],
        ]);

        $exists = Product::where('code', strtoupper($request->code))->exists();

        return response()->json([
            'success' => true,
            'data' => [
                'code' => strtoupper($request->code),
                'available' => !$exists,
                'message' => $exists ? 'Product code already exists' : 'Product code is available',
            ],
            'message' => 'Product code validation completed',
        ]);
    }

    /**
     * Generate next available product code.
     */
    public function generateNextCode(Request $request): JsonResponse
    {
        $request->validate([
            'prefix' => ['required', 'string', 'regex:/^[A-Z]{2}$/'],
        ]);

        $prefix = strtoupper($request->prefix);
        
        // Find the highest number for this prefix
        $latestProduct = Product::where('code', 'LIKE', "{$prefix}-%")
            ->orderByRaw('CAST(SUBSTRING(code, 4) AS UNSIGNED) DESC')
            ->first();

        if ($latestProduct) {
            // Extract number from code like "BP-001"
            $latestNumber = (int) substr($latestProduct->code, 3);
            $nextNumber = str_pad($latestNumber + 1, 3, '0', STR_PAD_LEFT);
        } else {
            $nextNumber = '001';
        }

        $nextCode = "{$prefix}-{$nextNumber}";

        return response()->json([
            'success' => true,
            'data' => [
                'prefix' => $prefix,
                'next_code' => $nextCode,
                'next_number' => $nextNumber,
            ],
            'message' => 'Next product code generated successfully',
        ]);
    }
}