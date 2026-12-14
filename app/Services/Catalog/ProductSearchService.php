<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\PartnerProduct;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class ProductSearchService
{
    /**
     * Search products with advanced filtering
     */
    public function search(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = Product::with([
            'category',
            'primaryImage',
            'images',
            'partnerProducts' => fn ($offers) => $offers->published()->with('showcaseImage'),
        ])
            ->withCount(['partnerProducts as active_offers_count' => fn ($offers) => $offers->published()])
            ->active();

        // Apply filters
        $this->applyFilters($query, $filters);

        // Apply sorting
        $this->applySorting($query, $filters['sort'] ?? 'default');

        $products = $query->paginate($perPage);
        $products->getCollection()->transform(fn (Product $product) => $this->attachPublicOffers($product));

        return $products;
    }

    /**
     * Search products for AI integration
     */
    public function searchForAI(array $criteria): array
    {
        $query = Product::with([
            'category',
            'partnerProducts' => fn ($offers) => $offers->published()->with('showcaseImage'),
        ])
            ->active();

        // Apply AI-specific filters
        if (!empty($criteria['category'])) {
            $category = $this->resolveCategory($criteria['category']);

            if (!$category) {
                return [];
            }

            $query->where('category_id', $category->id);
        }

        if (!empty($criteria['product_code'])) {
            $code = trim((string) $criteria['product_code']);
            $query->where(function ($codeQuery) use ($code) {
                $codeQuery->where('code', 'LIKE', "%{$code}%")
                    ->orWhereHas('partnerProducts', fn ($offers) => $offers->published()->where('code', 'LIKE', "%{$code}%"));
            });
        }

        if (!empty($criteria['product_name'])) {
            $name = trim((string) $criteria['product_name']);
            $query->where(function ($nameQuery) use ($name) {
                $nameQuery->where('name', 'LIKE', "%{$name}%")
                    ->orWhereHas('partnerProducts', fn ($offers) => $offers->published()->where('design_name', 'LIKE', "%{$name}%"));
            });
        }

        if (!empty($criteria['min_price']) || !empty($criteria['max_price'])) {
            $minimum = $criteria['min_price'] ?? null;
            $maximum = $criteria['max_price'] ?? null;
            $query->where(function ($priceQuery) use ($minimum, $maximum) {
                $priceQuery->where(function ($productPrice) use ($minimum, $maximum) {
                    if ($minimum !== null && $minimum !== '') {
                        $productPrice->where('catalog_price', '>=', (float) $minimum);
                    }
                    if ($maximum !== null && $maximum !== '') {
                        $productPrice->where('catalog_price', '<=', (float) $maximum);
                    }
                })->orWhereHas('partnerProducts', function ($offers) use ($minimum, $maximum) {
                    $offers->published();
                    if ($minimum !== null && $minimum !== '') {
                        $offers->where('floragate_price', '>=', (float) $minimum);
                    }
                    if ($maximum !== null && $maximum !== '') {
                        $offers->where('floragate_price', '<=', (float) $maximum);
                    }
                });
            });
        }

        if (!empty($criteria['search_text'])) {
            $searchText = trim((string) $criteria['search_text']);
            $terms = array_filter(preg_split('/\s+/u', $searchText) ?: [], static fn (string $term): bool => mb_strlen($term) >= 3);
            $query->where(function ($q) use ($searchText, $terms) {
                $q->where('code', 'LIKE', "%{$searchText}%")
                  ->orWhere('name', 'LIKE', "%{$searchText}%")
                  ->orWhere('description', 'LIKE', "%{$searchText}%")
                  ->orWhere('short_description', 'LIKE', "%{$searchText}%")
                  ->orWhereHas('category', function ($categoryQuery) use ($searchText) {
                      $categoryQuery->where('name', 'LIKE', "%{$searchText}%")
                          ->orWhere('slug', 'LIKE', "%{$searchText}%");
                  })
                  ->orWhereHas('partnerProducts', function ($offers) use ($searchText) {
                      $offers->published()->where(function ($offerQuery) use ($searchText) {
                          $offerQuery->where('design_name', 'LIKE', "%{$searchText}%")
                              ->orWhere('code', 'LIKE', "%{$searchText}%");
                      });
                  })
                  ->orWhereJsonContains('keywords', $searchText);

                foreach ($terms as $term) {
                    $q->orWhereJsonContains('keywords', $term);
                }
            });
        }

        // Apply featured filter if specified
        if (isset($criteria['featured'])) {
            $query->where('is_featured', (bool) $criteria['featured']);
        }

        // Limit results for AI responses
        $limit = max(1, min(20, (int) ($criteria['limit'] ?? 10)));
        $query->limit($limit);

        return $query->get()->map(function (Product $product): array {
            return [
                'id' => $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'category' => $product->category ? [
                    'id' => $product->category->id,
                    'name' => $product->category->name,
                    'slug' => $product->category->slug,
                ] : null,
                'description' => $product->description,
                'short_description' => $product->short_description,
                'catalog_price' => $product->catalog_price,
                'keywords' => $product->keywords ?? [],
                'active_offers' => $this->formatPublicOffers($product->partnerProducts),
            ];
        })->all();
    }

    /**
     * Return published offer details that are safe for customer-facing responses.
     */
    public function publicOffers(Product $product): array
    {
        return $this->formatPublicOffers(
            $product->partnerProducts()
                ->published()
                ->with('showcaseImage')
                ->orderBy('id')
                ->get()
        );
    }

    /**
     * @param iterable<PartnerProduct> $offers
     * @return array<int, array<string, mixed>>
     */
    private function formatPublicOffers(iterable $offers): array
    {
        $result = [];
        foreach ($offers as $offer) {
            $image = $offer->showcaseImage;
            if (!$image || $image->disk !== 'public') {
                continue;
            }

            $result[] = [
                'code' => $offer->code,
                'design_name' => $offer->design_name,
                'catalog_price' => $offer->floragate_price,
                'price_status' => 'not_confirmed_by_partner',
                'service_areas' => $offer->service_areas ?? [],
                'service_area_unavailable' => $offer->service_area_unavailable,
                'production_estimate_hours' => $offer->production_estimate_hours,
                'showcase_image_url' => Storage::disk('public')->url($image->image_path),
            ];
        }

        return $result;
    }

    private function attachPublicOffers(Product $product): Product
    {
        $product->setAttribute('public_offers', $this->formatPublicOffers($product->partnerProducts));
        $product->unsetRelation('partnerProducts');

        return $product;
    }

    /**
     * Get product recommendations based on criteria
     */
    public function getRecommendations(array $criteria, int $limit = 6): array
    {
        $query = Product::with([
            'category',
            'primaryImage',
            'partnerProducts' => fn ($offers) => $offers->published()->with('showcaseImage'),
        ])
            ->active();

        // Priority 1: Same category
        if (!empty($criteria['category_id'])) {
            $query->where('category_id', $criteria['category_id']);
        } elseif (!empty($criteria['category_name'])) {
            $category = Category::where('name', 'LIKE', "%{$criteria['category_name']}%")
                ->orWhere('slug', 'LIKE', "%{$criteria['category_name']}%")
                ->first();
            
            if ($category) {
                $query->where('category_id', $category->id);
            }
        }

        // Priority 2: Price range
        if (!empty($criteria['budget_max'])) {
            $maxBudget = (float) $criteria['budget_max'];
            $query->where('catalog_price', '<=', $maxBudget);
        }

        if (!empty($criteria['budget_min'])) {
            $minBudget = (float) $criteria['budget_min'];
            $query->where('catalog_price', '>=', $minBudget);
        }

        // Priority 3: Featured products
        $query->orderBy('is_featured', 'desc');

        // Priority 4: Sort order
        $query->orderBy('sort_order')
              ->orderBy('name');

        // Priority 5: Partner availability in specific area
        if (!empty($criteria['delivery_area'])) {
            $area = (string) $criteria['delivery_area'];
            $query->with([
                'partnerProducts' => fn ($offers) => $offers->published()
                    ->whereJsonContains('service_areas', $area)
                    ->with('showcaseImage'),
            ])->whereHas('partnerProducts', function ($offers) use ($area) {
                $offers->published()->whereJsonContains('service_areas', $area);
            });
        }

        return $query->limit($limit)->get()
            ->map(fn (Product $product) => $this->attachPublicOffers($product))
            ->toArray();
    }

    /**
     * Get products by category
     */
    public function getByCategory($categoryIdentifier, array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $category = $this->resolveCategory($categoryIdentifier);
        
        if (!$category) {
            return Product::whereNull('id')->paginate($perPage); // Empty result
        }

        $query = Product::with([
            'category',
            'primaryImage',
            'images',
            'partnerProducts' => fn ($offers) => $offers->published()->with('showcaseImage'),
        ])
            ->where('category_id', $category->id)
            ->active();

        $this->applyFilters($query, $filters);

        // Apply sorting
        $this->applySorting($query, $filters['sort'] ?? 'category_default');

        $products = $query->paginate($perPage);
        $products->getCollection()->transform(fn (Product $product) => $this->attachPublicOffers($product));

        return $products;
    }

    /**
     * Get featured products
     */
    public function getFeaturedProducts(int $limit = 8): array
    {
        return Product::with([
                'category',
                'primaryImage',
                'partnerProducts' => fn ($offers) => $offers->published()->with('showcaseImage'),
            ])
            ->where('is_featured', true)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (Product $product) => $this->attachPublicOffers($product))
            ->toArray();
    }

    /**
     * Get product statistics for dashboard
     */
    public function getStatistics(): array
    {
        return [
            'total_products' => Product::count(),
            'active_products' => Product::active()->count(),
            'featured_products' => Product::where('is_featured', true)->active()->count(),
            'products_by_category' => Category::withCount(['products' => function ($query) {
                $query->active();
            }])->get()->pluck('products_count', 'name'),
            'average_price' => Product::active()->avg('catalog_price') ?? 0,
            'min_price' => Product::active()->min('catalog_price') ?? 0,
            'max_price' => Product::active()->max('catalog_price') ?? 0,
        ];
    }

    /**
     * Apply filters to the query
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        // Search text
        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $terms = array_filter(preg_split('/\s+/u', $search) ?: [], static fn (string $term): bool => mb_strlen($term) >= 3);
            $query->where(function ($q) use ($search, $terms) {
                $q->where('code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%")
                  ->orWhere('description', 'LIKE', "%{$search}%")
                  ->orWhere('short_description', 'LIKE', "%{$search}%")
                  ->orWhereHas('category', function ($categoryQuery) use ($search) {
                      $categoryQuery->where('name', 'LIKE', "%{$search}%")
                          ->orWhere('slug', 'LIKE', "%{$search}%");
                  })
                  ->orWhereJsonContains('keywords', $search);

                foreach ($terms as $term) {
                    $q->orWhereJsonContains('keywords', $term);
                }
            });
        }

        // Category filter
        if (!empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        // Match a single catalog price source (main product or published offer).
        if (!empty($filters['min_price']) || !empty($filters['max_price'])) {
            $minimum = $filters['min_price'] ?? null;
            $maximum = $filters['max_price'] ?? null;
            $query->where(function ($priceQuery) use ($minimum, $maximum) {
                $priceQuery->where(function ($productPrice) use ($minimum, $maximum) {
                    if ($minimum !== null && $minimum !== '') {
                        $productPrice->where('catalog_price', '>=', (float) $minimum);
                    }
                    if ($maximum !== null && $maximum !== '') {
                        $productPrice->where('catalog_price', '<=', (float) $maximum);
                    }
                })->orWhereHas('partnerProducts', function ($offers) use ($minimum, $maximum) {
                    $offers->published();
                    if ($minimum !== null && $minimum !== '') {
                        $offers->where('floragate_price', '>=', (float) $minimum);
                    }
                    if ($maximum !== null && $maximum !== '') {
                        $offers->where('floragate_price', '<=', (float) $maximum);
                    }
                });
            });
        }

        // Featured filter
        if (isset($filters['featured'])) {
            $query->where('is_featured', (bool) $filters['featured']);
        }

        // Status filter (admin only)
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        // Partner availability filter
        if (!empty($filters['has_partners'])) {
            $query->whereHas('partnerProducts', fn ($offers) => $offers->published());
        }

        if (!empty($filters['partner_id'])) {
            $query->whereHas('partnerProducts', function ($offers) use ($filters) {
                $offers->published()->where('partner_id', $filters['partner_id']);
            });
        }
    }

    /**
     * Apply sorting to the query
     */
    private function applySorting(Builder $query, string $sortOption): void
    {
        switch ($sortOption) {
            case 'price_asc':
                $query->orderBy('catalog_price')->orderBy('name');
                break;
            case 'price_desc':
                $query->orderByDesc('catalog_price')->orderBy('name');
                break;
            case 'name_asc':
                $query->orderBy('name');
                break;
            case 'name_desc':
                $query->orderByDesc('name');
                break;
            case 'featured':
                $query->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('name');
                break;
            case 'newest':
                $query->orderByDesc('created_at')->orderBy('name');
                break;
            case 'category_default':
                $query->orderBy('sort_order')->orderBy('name');
                break;
            default: // 'default' or any other
                $query->orderBy('sort_order')->orderBy('name');
                break;
        }
    }

    /**
     * Resolve category from identifier (ID, name, or slug)
     */
    private function resolveCategory($identifier): ?Category
    {
        if (is_numeric($identifier)) {
            return Category::find($identifier);
        }

        return Category::where('slug', $identifier)
            ->orWhere('name', 'LIKE', "%{$identifier}%")
            ->first();
    }

    /**
     * Generate search suggestions based on search term
     */
    public function getSearchSuggestions(string $searchTerm, int $limit = 5): array
    {
        $suggestions = [];

        // Product code suggestions
        $productCodes = Product::where('code', 'LIKE', "%{$searchTerm}%")
            ->active()
            ->limit($limit)
            ->pluck('code')
            ->toArray();

        // Product name suggestions
        $productNames = Product::where('name', 'LIKE', "%{$searchTerm}%")
            ->active()
            ->limit($limit)
            ->pluck('name')
            ->toArray();

        // Category suggestions
        $categories = Category::where('name', 'LIKE', "%{$searchTerm}%")
            ->active()
            ->limit($limit)
            ->pluck('name')
            ->toArray();
        return [
            'product_codes' => $productCodes,
            'product_names' => $productNames,
            'categories' => $categories,
        ];
    }

    /**
     * Get products with partner information for a specific area
     */
    public function getProductsWithPartnerAvailability(string $area, array $filters = []): array
    {
        $query = Product::with([
            'category',
            'primaryImage',
            'partnerProducts' => fn ($offers) => $offers->published()
                ->whereJsonContains('service_areas', $area)
                ->with('showcaseImage'),
        ])
            ->active();

        // Apply filters
        $this->applyFilters($query, $filters);

        // Only include products with available partners in the area
        $query->whereHas('partnerProducts', function ($offers) use ($area) {
            $offers->published()->whereJsonContains('service_areas', $area);
        });

        return $query->orderBy('sort_order')
                     ->orderBy('name')
                     ->get()
                     ->map(fn (Product $product) => $this->attachPublicOffers($product))
                     ->toArray();
    }
}