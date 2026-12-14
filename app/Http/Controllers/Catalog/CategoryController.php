<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreCategoryRequest;
use App\Http\Requests\Catalog\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\Catalog\ProductSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
{
    private ProductSearchService $productSearchService;

    public function __construct(ProductSearchService $productSearchService)
    {
        $this->productSearchService = $productSearchService;
    }

    /**
     * Display a listing of categories.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Category::withCount('products');

        // Filter by active status
        if ($request->has('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        // Search by name
        if ($request->has('search')) {
            $search = $request->get('search');
            $query->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('slug', 'LIKE', "%{$search}%");
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'sort_order');
        $sortDirection = $request->get('sort_direction', 'asc');
        $query->orderBy($sortBy, $sortDirection);

        // Pagination
        $perPage = $request->get('per_page', 20);
        $categories = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $categories,
            'message' => 'Categories retrieved successfully',
        ]);
    }

    /**
     * Store a newly created category.
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();

            $category = Category::create($request->validatedData());

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $category->loadCount('products'),
                'message' => 'Category created successfully',
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to create category: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified category.
     */
    public function show(Category $category): JsonResponse
    {
        $category->loadCount('products');

        return response()->json([
            'success' => true,
            'data' => $category,
            'message' => 'Category retrieved successfully',
        ]);
    }

    /**
     * Update the specified category.
     */
    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        try {
            DB::beginTransaction();

            $category->update($request->validatedData());

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $category->fresh()->loadCount('products'),
                'message' => 'Category updated successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to update category: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified category.
     */
    public function destroy(Category $category): JsonResponse
    {
        // Check if category has products
        if ($category->products()->exists()) {
            return response()->json([
                'success' => false,
                'error' => 'Cannot delete category that has products. Please reassign or delete products first.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $category->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Category deleted successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to delete category: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get products for a specific category.
     */
    public function products(Request $request, $categoryIdentifier): JsonResponse
    {
        $perPage = $request->get('per_page', 20);
        
        $products = $this->productSearchService->getByCategory(
            $categoryIdentifier,
            $request->all(),
            $perPage
        );

        return response()->json([
            'success' => true,
            'data' => $products,
            'message' => 'Category products retrieved successfully',
        ]);
    }

    /**
     * Get active categories for public API.
     */
    public function publicIndex(Request $request): JsonResponse
    {
        $categories = Category::active()
            ->ordered()
            ->withCount(['products' => function ($query) {
                $query->active();
            }])
            ->get();

        return response()->json([
            'success' => true,
            'data' => $categories,
            'message' => 'Active categories retrieved successfully',
        ]);
    }

    /**
     * Bulk update category status.
     */
    public function bulkUpdateStatus(Request $request): JsonResponse
    {
        $request->validate([
            'category_ids' => ['required', 'array'],
            'category_ids.*' => ['exists:categories,id'],
            'is_active' => ['required', 'boolean'],
        ]);

        try {
            DB::beginTransaction();

            Category::whereIn('id', $request->category_ids)
                ->update(['is_active' => $request->is_active]);

            $updatedCount = Category::whereIn('id', $request->category_ids)->count();

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => [
                    'updated_count' => $updatedCount,
                ],
                'message' => "{$updatedCount} categories updated successfully",
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to update categories: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get category statistics.
     */
    public function statistics(): JsonResponse
    {
        $statistics = [
            'total_categories' => Category::count(),
            'active_categories' => Category::active()->count(),
            'categories_with_products' => Category::has('products')->count(),
            'categories_without_products' => Category::doesntHave('products')->count(),
            'top_categories' => Category::withCount(['products' => function ($query) {
                $query->active();
            }])
            ->orderByDesc('products_count')
            ->limit(5)
            ->get(['id', 'name', 'products_count']),
        ];

        return response()->json([
            'success' => true,
            'data' => $statistics,
            'message' => 'Category statistics retrieved successfully',
        ]);
    }

    /**
     * Reorder categories.
     */
    public function reorder(Request $request): JsonResponse
    {
        $request->validate([
            'order' => ['required', 'array'],
            'order.*.id' => ['required', 'exists:categories,id'],
            'order.*.sort_order' => ['required', 'integer', 'min:0'],
        ]);

        try {
            DB::beginTransaction();

            foreach ($request->order as $item) {
                Category::where('id', $item['id'])->update([
                    'sort_order' => $item['sort_order'],
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Categories reordered successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to reorder categories: ' . $e->getMessage(),
            ], 500);
        }
    }
}