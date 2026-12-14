<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        ])->assertRedirect();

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
