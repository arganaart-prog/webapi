<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\Catalog\ImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
        if ($request->hasFile('catalog_image')) {
            $images->uploadCategoryCatalog($category, $request->file('catalog_image'));
        }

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
        $category->update($this->attributes($this->validatedData($request, $category)));
        if ($request->boolean('delete_catalog_image') && !$request->hasFile('catalog_image')) {
            $images->deleteCategoryCatalog($category);
        } elseif ($request->hasFile('catalog_image')) {
            $images->uploadCategoryCatalog($category, $request->file('catalog_image'));
        }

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

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->products()->exists()) {
            return redirect()
                ->route('admin.categories.index')
                ->with('error', 'Kategori tidak dapat dihapus permanen karena masih digunakan oleh produk.');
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
            'catalog_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'delete_catalog_image' => ['sometimes', 'boolean'],
        ]);

        $data['slug'] = Str::slug(($data['slug'] ?? '') ?: $data['name']);
        validator($data, [
            'slug' => ['required', 'string', 'max:255', Rule::unique('categories', 'slug')->ignore($category?->id)],
        ])->validate();

        return $data;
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
