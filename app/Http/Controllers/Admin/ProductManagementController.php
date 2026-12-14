<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Catalog\CatalogCodeGenerator;
use App\Services\Catalog\ImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductManagementController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->with('category')
            ->withCount('partnerProducts')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim((string) $request->input('search'));
                $query->where(function ($searchQuery) use ($search) {
                    $searchQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('category_id'), fn ($query) => $query->where('category_id', $request->integer('category_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.products.index', [
            'products' => $products,
            'categories' => Category::orderBy('name')->get(),
            'statuses' => ['draft', 'active', 'archived', 'inactive', 'discontinued'],
        ]);
    }

    public function create(): View
    {
        return view('admin.products.form', [
            'product' => new Product(['status' => 'draft']),
            'categories' => Category::active()->orderBy('name')->get(),
            'heading' => 'Tambah produk utama',
            'action' => route('admin.products.store'),
            'method' => 'POST',
        ]);
    }

    public function store(Request $request, CatalogCodeGenerator $codes): RedirectResponse
    {
        $data = $this->validatedData($request);

        $product = DB::transaction(function () use ($data, $codes): Product {
            $product = Product::create([
                'code' => $data['code'] ?: $codes->temporaryProductCode(),
                'name' => $data['name'],
                'category_id' => $data['category_id'],
                'description' => $data['description'] ?? null,
                'keywords' => $this->parseKeywords($data['keywords'] ?? null),
                'status' => $data['status'],
            ]);

            if (!$data['code']) {
                $product->code = $codes->productCode($product);
                $product->save();
            }

            return $product;
        });

        return redirect()
            ->route('admin.products.show', $product)
            ->with('success', 'Produk utama berhasil dibuat.');
    }

    public function show(Product $product): View
    {
        $product->load([
            'category',
            'partnerProducts.partner',
            'partnerProducts.showcaseImage',
        ]);

        return view('admin.products.show', compact('product'));
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', [
            'product' => $product,
            'categories' => Category::query()
                ->where(function ($query) use ($product) {
                    $query->where('is_active', true)
                        ->orWhere('id', $product->category_id);
                })
                ->orderBy('name')
                ->get(),
            'heading' => 'Edit produk utama',
            'action' => route('admin.products.update', $product),
            'method' => 'PUT',
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validatedData($request, $product);

        $product->update([
            'code' => $data['code'],
            'name' => $data['name'],
            'category_id' => $data['category_id'],
            'description' => $data['description'] ?? null,
            'keywords' => $this->parseKeywords($data['keywords'] ?? null),
            'status' => $data['status'],
        ]);

        return redirect()
            ->route('admin.products.show', $product)
            ->with('success', 'Produk utama berhasil diperbarui.');
    }

    public function archive(Product $product): RedirectResponse
    {
        $product->update(['status' => 'archived']);

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Produk diarsipkan. Riwayat dan relasi tetap dipertahankan.');
    }

    public function destroy(Product $product, ImageService $images): RedirectResponse
    {
        if ($product->partnerProducts()->exists()
            || $product->stockRequests()->exists()
            || $product->orderItems()->exists()) {
            return redirect()
                ->route('admin.products.index')
                ->with('error', 'Produk tidak dapat dihapus permanen karena masih memiliki penawaran, stok, atau riwayat pesanan.');
        }

        $productImages = ProductImage::query()->where('product_id', $product->id)->get();
        DB::transaction(function () use ($product, $productImages): void {
            foreach ($productImages as $image) {
                $image->delete();
            }
            $product->forceDelete();
        });

        foreach ($productImages as $image) {
            $images->deleteStoredFileForAdmin($image);
        }

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Produk berhasil dihapus permanen.');
    }

    /**
     * @return array{code?: ?string, name: string, category_id: int, description?: ?string, keywords?: ?string, status: string}
     */
    private function validatedData(Request $request, ?Product $product = null): array
    {
        $request->merge([
            'code' => $request->filled('code')
                ? Str::upper(trim((string) $request->input('code')))
                : null,
        ]);

        $statuses = ['draft', 'active', 'archived'];
        if ($product && in_array($product->status, ['inactive', 'discontinued'], true)) {
            $statuses[] = $product->status;
        }

        return $request->validate([
            'code' => [
                $product ? 'required' : 'nullable',
                'string',
                'max:50',
                'regex:/^[A-Z0-9]+(?:-[A-Z0-9]+)+$/',
                function (string $attribute, mixed $value, \Closure $fail) use ($product): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $exists = Product::withTrashed()
                        ->where('code', $value)
                        ->when($product, fn ($query) => $query->where('id', '!=', $product->id))
                        ->exists();

                    if ($exists) {
                        $fail('Kode produk sudah digunakan oleh produk lain atau riwayat produk. Gunakan kode yang berbeda.');
                    }
                },
            ],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:10000'],
            'keywords' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in($statuses)],
        ]);
    }

    /**
     * @return array<int, string>|null
     */
    private function parseKeywords(?string $keywords): ?array
    {
        if ($keywords === null || trim($keywords) === '') {
            return null;
        }

        $values = preg_split('/[,;\r\n]+/', $keywords, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $values = array_values(array_unique(array_filter(array_map(
            static fn (string $value): string => trim(Str::lower($value)),
            $values
        ))));

        return $values ?: null;
    }
}
