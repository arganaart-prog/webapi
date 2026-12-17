<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerProduct;
use App\Models\Product;
use App\Services\Catalog\CatalogCodeGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PartnerProductController extends Controller
{
    /**
     * Display partner products for a specific product.
     */
    public function index(Request $request, Product $product): JsonResponse
    {
        $query = $product->partnerProducts()
            ->with(['partner' => function ($query) {
                $query->select('id', 'business_name', 'contact_person', 'city', 'status');
            }]);

        // Filter by partner status
        if ($request->has('partner_status')) {
            $query->whereHas('partner', function ($q) use ($request) {
                $q->where('status', $request->partner_status);
            });
        }

        // Filter by availability
        if ($request->has('availability')) {
            $query->where('availability', $request->availability);
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortDirection = $request->get('sort_direction', 'desc');
        $query->orderBy($sortBy, $sortDirection);

        $perPage = $request->get('per_page', 20);
        $partnerProducts = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => [
                'product' => $product->only(['id', 'code', 'name', 'category_id']),
                'partner_products' => $partnerProducts,
            ],
            'message' => 'Partner products retrieved successfully',
        ]);
    }

    /**
     * Display partner products for a specific partner.
     */
    public function forPartner(Request $request, Partner $partner): JsonResponse
    {
        $query = $partner->partnerProducts()
            ->with(['product' => function ($query) {
                $query->select('id', 'code', 'name', 'category_id', 'catalog_price', 'status');
            }]);

        // Filter by product status
        if ($request->has('product_status')) {
            $query->whereHas('product', function ($q) use ($request) {
                $q->where('status', $request->product_status);
            });
        }

        // Filter by availability
        if ($request->has('availability')) {
            $query->where('availability', $request->availability);
        }

        // Filter by category
        if ($request->has('category_id')) {
            $query->whereHas('product', function ($q) use ($request) {
                $q->where('category_id', $request->category_id);
            });
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortDirection = $request->get('sort_direction', 'desc');
        $query->orderBy($sortBy, $sortDirection);

        $perPage = $request->get('per_page', 20);
        $partnerProducts = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => [
                'partner' => $partner->only(['id', 'business_name', 'contact_person', 'city']),
                'partner_products' => $partnerProducts,
            ],
            'message' => 'Partner products retrieved successfully',
        ]);
    }

    /**
     * Associate a product with a partner.
     */
    public function store(Request $request, CatalogCodeGenerator $codes): JsonResponse
    {
        $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'partner_id' => ['required', Rule::exists('partners', 'id')->where('status', 'active')],
            'design_name' => ['required', 'string', 'max:255'],
            'partner_price' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'floragate_price' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'availability' => ['required', 'in:in_stock,out_of_stock,pre_order,custom_order'],
            'production_estimate_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'service_areas' => ['nullable', 'array'],
            'service_areas.*' => ['string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $partnerProduct = DB::transaction(function () use ($request, $codes): PartnerProduct {
            $partnerProduct = PartnerProduct::create([
                'product_id' => $request->product_id,
                'partner_id' => $request->partner_id,
                'design_name' => $request->design_name,
                'partner_price' => $request->partner_price,
                'floragate_price' => $request->floragate_price,
                'availability' => $request->availability,
                'production_estimate_hours' => $request->production_estimate_hours,
                'service_areas' => $request->input('service_areas', []),
                'status' => 'draft',
                'notes' => $request->notes,
            ]);
            $partnerProduct->code = $codes->offerCode($partnerProduct);
            $partnerProduct->save();

            return $partnerProduct;
        });

        return response()->json([
            'success' => true,
            'data' => $partnerProduct->load(['product', 'partner']),
            'message' => 'Partner offer created as draft.',
        ], 201);
    }

    /**
     * Update partner product details.
     */
    public function update(Request $request, PartnerProduct $partnerProduct): JsonResponse
    {
        $request->validate([
            'partner_price' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'availability' => ['sometimes', 'in:in_stock,out_of_stock,pre_order,custom_order'],
            'production_estimate_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'last_confirmation_at' => ['nullable', 'date'],
        ]);

        try {
            DB::beginTransaction();

            $partnerProduct->update($request->only([
                'partner_price', 'availability', 'production_estimate_hours', 'notes', 'last_confirmation_at'
            ]));

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $partnerProduct->fresh()->load(['product', 'partner']),
                'message' => 'Partner product updated successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to update partner product: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove product association from partner.
     */
    public function destroy(PartnerProduct $partnerProduct): JsonResponse
    {
        $partnerProduct->update(['status' => 'inactive']);

        return response()->json([
            'success' => true,
            'message' => 'Partner offer deactivated; its order history was retained.',
        ]);
    }

    /**
     * Bulk associate products with partners.
     */
    public function bulkAssociate(Request $request, CatalogCodeGenerator $codes): JsonResponse
    {
        $request->validate([
            'associations' => ['required', 'array', 'min:1'],
            'associations.*.product_id' => ['required', 'exists:products,id'],
            'associations.*.partner_id' => ['required', Rule::exists('partners', 'id')->where('status', 'active')],
            'associations.*.design_name' => ['required', 'string', 'max:255'],
            'associations.*.partner_price' => ['nullable', 'numeric', 'min:0'],
            'associations.*.floragate_price' => ['nullable', 'numeric', 'min:0'],
            'associations.*.availability' => ['required', 'in:in_stock,out_of_stock,pre_order,custom_order'],
            'associations.*.service_areas' => ['nullable', 'array'],
        ]);

        try {
            DB::beginTransaction();

            $successful = [];
            $failed = [];

            foreach ($request->associations as $index => $association) {
                try {
                    $partnerProduct = PartnerProduct::create([
                        'product_id' => $association['product_id'],
                        'partner_id' => $association['partner_id'],
                        'design_name' => $association['design_name'],
                        'partner_price' => $association['partner_price'] ?? null,
                        'floragate_price' => $association['floragate_price'] ?? null,
                        'availability' => $association['availability'],
                        'service_areas' => $association['service_areas'] ?? [],
                        'status' => 'draft',
                        'production_estimate_hours' => $association['production_estimate_hours'] ?? null,
                        'notes' => $association['notes'] ?? null,
                    ]);
                    $partnerProduct->code = $codes->offerCode($partnerProduct);
                    $partnerProduct->save();

                    $successful[] = $partnerProduct;

                } catch (\Exception $e) {
                    $failed[] = [
                        'index' => $index,
                        'product_id' => $association['product_id'] ?? 'unknown',
                        'partner_id' => $association['partner_id'] ?? 'unknown',
                        'error' => $e->getMessage(),
                    ];
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => [
                    'successful_count' => count($successful),
                    'failed_count' => count($failed),
                    'successful' => $successful,
                    'failed' => $failed,
                ],
                'message' => sprintf(
                    'Bulk association completed: %d successful, %d failed',
                    count($successful),
                    count($failed)
                ),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'error' => 'Failed to bulk associate products: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update last confirmation timestamp.
     */
    public function updateConfirmation(PartnerProduct $partnerProduct): JsonResponse
    {
        try {
            $partnerProduct->update([
                'last_confirmation_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'data' => $partnerProduct->fresh(),
                'message' => 'Confirmation timestamp updated successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to update confirmation timestamp: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get partner product statistics.
     */
    public function statistics(Request $request): JsonResponse
    {
        $partnerId = $request->get('partner_id');
        $productId = $request->get('product_id');

        $query = PartnerProduct::query();

        if ($partnerId) {
            $query->where('partner_id', $partnerId);
        }

        if ($productId) {
            $query->where('product_id', $productId);
        }

        $statistics = [
            'total_associations' => $query->count(),
            'by_availability' => $query->groupBy('availability')
                ->selectRaw('availability, COUNT(*) as count')
                ->get()
                ->pluck('count', 'availability'),
            'partners_with_products' => Partner::has('partnerProducts')->count(),
            'products_with_partners' => Product::has('partnerProducts')->count(),
            'average_partner_price' => $query->avg('partner_price'),
            'recently_confirmed' => $query->where('last_confirmation_at', '>=', now()->subDays(30))->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => $statistics,
            'message' => 'Partner product statistics retrieved successfully',
        ]);
    }

    /**
     * Get available partners for a product.
     */
    public function availablePartners(Product $product): JsonResponse
    {
        $associatedPartnerIds = $product->partnerProducts()->pluck('partner_id')->unique();
        $availablePartners = Partner::where('status', 'active')
            ->where('communication_consent', true)
            ->select('id', 'business_name', 'contact_person', 'city', 'service_areas')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'product' => $product->only(['id', 'code', 'name']),
                'available_partners' => $availablePartners,
                'associated_count' => $associatedPartnerIds->count(),
            ],
            'message' => 'Available partners retrieved successfully',
        ]);
    }

    /**
     * Get available products for a partner.
     */
    public function availableProducts(Partner $partner): JsonResponse
    {
        $associatedProductIds = $partner->partnerProducts()->pluck('product_id')->unique();
        $availableProducts = Product::active()
            ->with(['category' => function ($query) {
                $query->select('id', 'name');
            }])
            ->select('id', 'code', 'name', 'category_id', 'catalog_price')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'partner' => $partner->only(['id', 'business_name', 'contact_person']),
                'available_products' => $availableProducts,
                'associated_count' => $associatedProductIds->count(),
            ],
            'message' => 'Available products retrieved successfully',
        ]);
    }
}