<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\ProductSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicCatalogController extends Controller
{
    private ProductSearchService $productSearchService;

    public function __construct(ProductSearchService $productSearchService)
    {
        $this->productSearchService = $productSearchService;
    }

    /**
     * Get active categories for public display.
     */
    public function categories(): JsonResponse
    {
        $categories = Category::active()
            ->ordered()
            ->withCount(['products' => function ($query) {
                $query->active();
            }])
            ->get(['id', 'name', 'slug', 'description', 'sort_order']);

        return response()->json([
            'success' => true,
            'data' => $categories,
            'message' => 'Categories retrieved successfully',
        ]);
    }

    /**
     * Get active products for public display.
     */
    public function products(Request $request): JsonResponse
    {
        $perPage = $request->get('per_page', 20);
        
        // Only allow safe filters for public API
        $safeFilters = $request->only([
            'search', 'category_id', 'min_price', 'max_price', 'featured', 'sort'
        ]);

        $products = $this->productSearchService->search($safeFilters, $perPage);

        return response()->json([
            'success' => true,
            'data' => $products,
            'message' => 'Products retrieved successfully',
        ]);
    }

    /**
     * Get product details for public display.
     */
    public function showProduct($productIdentifier): JsonResponse
    {
        // Try to find by code first, then by ID
        $product = Product::where('code', strtoupper($productIdentifier))
            ->orWhere('id', $productIdentifier)
            ->active()
            ->with([
                'category' => function ($query) {
                    $query->select('id', 'name', 'slug');
                },
                'images' => function ($query) {
                    $query->orderBy('sort_order')
                          ->select('id', 'product_id', 'image_path', 'disk', 'alt_text', 'is_primary', 'sort_order');
                },
            ])
            ->first();

        if (!$product) {
            return response()->json([
                'success' => false,
                'error' => 'Product not found or not available',
            ], 404);
        }

        // Format response data (don't expose internal fields)
        $publicOffers = $this->productSearchService->publicOffers($product);
        $publicAreas = collect($publicOffers)
            ->flatMap(fn (array $offer) => $offer['service_areas'])
            ->unique()
            ->values();
        $partnerCount = $product->partnerProducts()
            ->published()
            ->distinct()
            ->count('partner_id');

        $productData = [
            'id' => $product->id,
            'code' => $product->code,
            'name' => $product->name,
            'description' => $product->description,
            'short_description' => $product->short_description,
            'catalog_price' => $product->catalog_price,
            'is_featured' => $product->is_featured,
            'category' => $product->category,
            'images' => $product->images->map(function ($image) {
                return [
                    'id' => $image->id,
                    'url' => \Illuminate\Support\Facades\Storage::disk($image->disk)->url($image->image_path),
                    'alt_text' => $image->alt_text,
                    'is_primary' => $image->is_primary,
                ];
            }),
            'specifications' => $product->specifications ? json_decode($product->specifications, true) : [],
            'partner_count' => $partnerCount,
            'available_in_areas' => $publicAreas,
            'offers' => $publicOffers,
        ];

        return response()->json([
            'success' => true,
            'data' => $productData,
            'message' => 'Product details retrieved successfully',
        ]);
    }

    /**
     * Get products by category for public display.
     */
    public function productsByCategory($categoryIdentifier, Request $request): JsonResponse
    {
        $perPage = $request->get('per_page', 20);
        
        // Only allow safe filters for public API
        $safeFilters = $request->only(['min_price', 'max_price', 'featured', 'sort']);

        $products = $this->productSearchService->getByCategory(
            $categoryIdentifier,
            $safeFilters,
            $perPage
        );

        if ($products->isEmpty() && $products->total() === 0) {
            // Check if category exists
            $category = Category::where('slug', $categoryIdentifier)
                ->orWhere('id', $categoryIdentifier)
                ->first();

            if (!$category) {
                return response()->json([
                    'success' => false,
                    'error' => 'Category not found',
                ], 404);
            }

            if (!$category->is_active) {
                return response()->json([
                    'success' => false,
                    'error' => 'Category is not available',
                ], 404);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $products,
            'message' => 'Category products retrieved successfully',
        ]);
    }

    /**
     * Search products for public display.
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['required', 'string', 'min:2'],
        ]);

        $perPage = $request->get('per_page', 20);
        
        $products = $this->productSearchService->search([
            'search' => $request->q,
            'sort' => $request->get('sort', 'default'),
        ], $perPage);

        return response()->json([
            'success' => true,
            'data' => [
                'query' => $request->q,
                'results' => $products,
                'total' => $products->total(),
            ],
            'message' => 'Search completed successfully',
        ]);
    }

    /**
     * Get featured products for public display.
     */
    public function featuredProducts(Request $request): JsonResponse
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
     * Get product recommendations for public display.
     */
    public function recommendations(Request $request): JsonResponse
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
     * Get catalog statistics for public display.
     */
    public function statistics(): JsonResponse
    {
        $statistics = [
            'total_products' => Product::active()->count(),
            'total_categories' => Category::active()->count(),
            'featured_products' => Product::where('is_featured', true)->active()->count(),
            'categories' => Category::active()
                ->withCount(['products' => function ($query) {
                    $query->active();
                }])
                ->orderBy('sort_order')
                ->get(['id', 'name', 'slug', 'products_count']),
        ];

        return response()->json([
            'success' => true,
            'data' => $statistics,
            'message' => 'Catalog statistics retrieved successfully',
        ]);
    }

    /**
     * Get products with partner availability for a specific area.
     */
    public function availabilityByArea(Request $request): JsonResponse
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
            'data' => [
                'area' => $request->area,
                'products' => $products,
                'count' => count($products),
            ],
            'message' => 'Products with availability in area retrieved successfully',
        ]);
    }

    /**
     * Get search suggestions for public display.
     */
    public function suggestions(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['required', 'string', 'min:2'],
        ]);

        $suggestions = $this->productSearchService->getSearchSuggestions(
            $request->q,
            $request->get('limit', 5)
        );

        return response()->json([
            'success' => true,
            'data' => $suggestions,
            'message' => 'Search suggestions retrieved successfully',
        ]);
    }

    /**
     * Validate product code for public display.
     */
    public function validateProductCode(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Z]{2}-\d{3}$/'],
        ]);

        $product = Product::where('code', strtoupper($request->code))
            ->active()
            ->first();

        if (!$product) {
            return response()->json([
                'success' => false,
                'error' => 'Product not found or not available',
            ], 404);
        }

        // Return limited product info
        $productData = [
            'id' => $product->id,
            'code' => $product->code,
            'name' => $product->name,
            'catalog_price' => $product->catalog_price,
            'category' => $product->category->name,
            'is_available' => true,
        ];

        return response()->json([
            'success' => true,
            'data' => $productData,
            'message' => 'Product code validated successfully',
        ]);
    }
}