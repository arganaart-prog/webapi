<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_edit_categories_with_generated_slugs(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name' => 'Bunga Papan Premium',
            'description' => 'Rangkaian untuk berbagai acara.',
            'sort_order' => 2,
            'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $category = Category::firstOrFail();
        $this->assertSame('bunga-papan-premium', $category->slug);

        $this->put(route('admin.categories.update', $category), [
            'name' => 'Bunga Papan Acara',
            'description' => 'Rangkaian bunga papan.',
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Bunga Papan Acara',
            'slug' => 'bunga-papan-acara',
        ]);
    }

    public function test_admin_can_upload_multiple_category_catalog_images_and_delete_selected_image(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin();

        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'name' => 'Bunga Papan Wedding',
            'description' => 'Pilihan katalog wedding.',
            'sort_order' => 1,
            'is_active' => 1,
            'catalog_images' => [
                UploadedFile::fake()->image('wedding-catalog-1.jpg', 800, 800)->size(11000),
                UploadedFile::fake()->image('wedding-catalog-2.jpg', 800, 800),
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $category = Category::firstOrFail();
        $catalogImages = $category->catalogImages;
        $this->assertCount(2, $catalogImages);
        $this->assertSame('public', $catalogImages[0]->disk);
        Storage::disk('public')->assertExists($catalogImages[0]->image_path);

        $this->actingAs($admin)->put(route('admin.categories.update', $category), [
            'name' => 'Bunga Papan Wedding',
            'description' => 'Pilihan katalog wedding.',
            'sort_order' => 1,
            'is_active' => 1,
            'delete_catalog_images' => [$catalogImages[0]->id],
        ])->assertRedirect();

        $this->assertCount(1, $category->catalogImages()->get());
        Storage::disk('public')->assertMissing($catalogImages[0]->image_path);
    }

    public function test_deactivating_a_category_keeps_its_record(): void
    {
        $admin = $this->createAdmin();
        $category = Category::factory()->create(['is_active' => true]);

        $this->actingAs($admin)
            ->post(route('admin.categories.deactivate', $category))
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'is_active' => 0,
            'deleted_at' => null,
        ]);
    }

    public function test_admin_can_permanently_delete_an_unused_category(): void
    {
        $admin = $this->createAdmin();
        $category = Category::factory()->create();

        $this->actingAs($admin)
            ->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    private function createAdmin(): User
    {
        $user = User::factory()->create();
        $user->role = 'admin';
        $user->save();

        return $user;
    }
}
