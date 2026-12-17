<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\Catalog\ImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Illuminate\View\View;

class CategoryManagementController extends Controller
{
    public function index(Request $request): View
    {
        $categories = Category::query()
            ->withCount('products')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim((string) $request->input('search'));
                $query->where(function ($searchQuery) use ($search) {
                    $searchQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.categories.index', compact('categories'));
    }

    public function create(): View
    {
        return view('admin.categories.form', [
            'category' => new Category(['is_active' => true]),
            'heading' => 'Tambah kategori',
            'action' => route('admin.categories.store'),
            'method' => 'POST',
        ]);
    }

    public function store(Request $request, ImageService $images): RedirectResponse
    {
        $data = $this->validatedData($request);
        $category = Category::create($this->attributes($data));
        $this->saveCatalogImages($category, $data, $images);

        return redirect()
            ->route('admin.categories.edit', $category)
            ->with('success', 'Kategori berhasil dibuat.');
    }

    public function edit(Category $category): View
    {
        return view('admin.categories.form', [
            'category' => $category,
            'heading' => 'Edit kategori',
            'action' => route('admin.categories.update', $category),
            'method' => 'PUT',
        ]);
    }

    public function update(Request $request, Category $category, ImageService $images): RedirectResponse
    {
        $data = $this->validatedData($request, $category);
        $category->update($this->attributes($data));
        foreach ($data['delete_catalog_images'] ?? [] as $imageId) {
            $image = $category->catalogImages()->whereKey($imageId)->firstOrFail();
            $images->deleteCategoryCatalogImage($image);
        }
        $this->saveCatalogImages($category, $data, $images);

        return redirect()
            ->route('admin.categories.edit', $category)
            ->with('success', 'Kategori berhasil diperbarui.');
    }

    public function deactivate(Category $category): RedirectResponse
    {
        $category->update(['is_active' => false]);

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Kategori dinonaktifkan. Produk dan histori tetap tersimpan.');
    }

    public function destroy(Category $category, ImageService $images): RedirectResponse
    {
        if ($category->products()->exists()) {
            return redirect()
                ->route('admin.categories.index')
                ->with('error', 'Kategori tidak dapat dihapus permanen karena masih digunakan oleh produk.');
        }

        foreach ($category->catalogImages as $image) {
            $images->deleteCategoryCatalogImage($image);
        }
        $category->forceDelete();

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Kategori berhasil dihapus permanen.');
    }

    /**
     * @return array{name: string, slug?: string, description?: ?string, sort_order?: int, is_active?: bool}
     */
    private function validatedData(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('categories', 'slug')->ignore($category?->id)],
            'description' => ['nullable', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
            'catalog_images' => ['nullable', 'array', 'max:10'],
            'catalog_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:25600'],
            'delete_catalog_images' => ['nullable', 'array'],
            'delete_catalog_images.*' => ['required', 'integer'],
        ]);
        $catalogFiles = array_filter($request->file('catalog_images', []));
        $totalCatalogBytes = array_sum(array_map(
            static fn ($file): int => (int) $file->getSize(),
            $catalogFiles
        ));
        if ($totalCatalogBytes > 35 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'catalog_images' => 'Total ukuran gambar dalam satu unggahan tidak boleh lebih dari 35 MB. Unggah sebagian gambar terlebih dahulu.',
            ]);
        }

        $data['slug'] = Str::slug(($data['slug'] ?? '') ?: $data['name']);
        validator($data, [
            'slug' => ['required', 'string', 'max:255', Rule::unique('categories', 'slug')->ignore($category?->id)],
        ])->validate();

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function saveCatalogImages(Category $category, array $data, ImageService $images): void
    {
        $files = array_values(array_filter($data['catalog_images'] ?? []));
        if ($files === []) {
            return;
        }

        try {
            $images->uploadCategoryCatalog($category, $files);
        } catch (\InvalidArgumentException|RuntimeException $exception) {
            throw ValidationException::withMessages([
                'catalog_images' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
