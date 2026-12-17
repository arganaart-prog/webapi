<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_users_can_access_the_catalog_dashboard(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));

        $staff = User::factory()->create();
        $this->actingAs($staff)->get('/admin')->assertForbidden();

        $admin = $this->createAdmin();
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Dashboard katalog');
    }

    public function test_admin_can_create_update_and_deactivate_a_product_without_changing_its_code(): void
    {
        $admin = $this->createAdmin();
        $category = Category::factory()->create(['name' => 'Bunga Papan']);

        $response = $this->actingAs($admin)->post(route('admin.products.store'), [
            'name' => 'Papan Ucapan Bahagia',
            'category_id' => $category->id,
            'description' => 'Rangkaian bunga papan.',
            'keywords' => "happy, ucapan bahagia\npapan bunga",
            'status' => 'draft',
        ]);

        $product = Product::firstOrFail();
        $response->assertRedirect(route('admin.products.show', $product));
        $this->assertMatchesRegularExpression('/^FG-BP-\d{3,}$/', $product->code);
        $this->assertSame(['happy', 'ucapan bahagia', 'papan bunga'], $product->keywords);

        $code = $product->code;
        $this->put(route('admin.products.update', $product), [
            'code' => $code,
            'name' => 'Papan Ucapan Bahagia Premium',
            'category_id' => $category->id,
            'keywords' => 'premium, papan',
            'status' => 'active',
        ])->assertRedirect(route('admin.products.show', $product));

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Papan Ucapan Bahagia Premium',
            'code' => $code,
            'status' => 'active',
        ]);

        $this->put(route('admin.products.update', $product), [
            'code' => $code,
            'name' => 'Papan Ucapan Bahagia Premium',
            'category_id' => $category->id,
            'keywords' => 'premium, papan',
            'status' => 'inactive',
        ])->assertRedirect(route('admin.products.show', $product));
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'code' => $code,
            'status' => 'inactive',
            'deleted_at' => null,
        ]);
    }

    public function test_product_list_can_filter_by_name_code_category_and_status(): void
    {
        $admin = $this->createAdmin();
        $category = Category::factory()->create();
        Product::factory()->for($category)->create([
            'code' => 'FG-TEST-001',
            'name' => 'Produk Dashboard Aktif',
            'status' => 'active',
        ]);
        Product::factory()->for($category)->create([
            'code' => 'FG-TEST-002',
            'name' => 'Produk Dashboard Draft',
            'status' => 'draft',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.products.index', [
                'search' => 'FG-TEST-001',
                'category_id' => $category->id,
                'status' => 'active',
            ]))
            ->assertOk()
            ->assertSee('Produk Dashboard Aktif')
            ->assertDontSee('Produk Dashboard Draft');
    }

    public function test_generated_product_codes_are_unique_for_products_in_the_same_category(): void
    {
        $admin = $this->createAdmin();
        $category = Category::factory()->create(['name' => 'Hand Bouquet']);
        $this->actingAs($admin);

        foreach (['Bouquet Satu', 'Bouquet Dua'] as $name) {
            $this->post(route('admin.products.store'), [
                'name' => $name,
                'category_id' => $category->id,
                'status' => 'draft',
            ])->assertRedirect();
        }

        $codes = Product::orderBy('id')->pluck('code')->all();
        $this->assertCount(2, array_unique($codes));
        $this->assertSame(['FG-HB-001', 'FG-HB-002'], $codes);
    }

    public function test_admin_can_open_edit_form_for_product_with_inactive_category(): void
    {
        $admin = $this->createAdmin();
        $category = Category::factory()->create(['name' => 'Kategori Lama', 'is_active' => false]);
        $product = Product::factory()->for($category)->create(['name' => 'Produk Lama']);

        $this->actingAs($admin)
            ->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('Produk Lama')
            ->assertSee('Kategori Lama');
    }

    public function test_admin_can_edit_product_code_and_duplicate_code_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $category = Category::factory()->create(['name' => 'Bunga Papan']);
        $product = Product::factory()->for($category)->create([
            'code' => 'BP-DC-09',
            'name' => 'Bunga Papan Lama',
        ]);
        $other = Product::factory()->for($category)->create([
            'code' => 'SF-02',
            'name' => 'Standing Flower',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.products.update', $product), [
                'code' => 'tbl-02',
                'name' => 'Bunga Papan Baru',
                'category_id' => $category->id,
                'status' => 'active',
            ])
            ->assertRedirect(route('admin.products.show', $product));

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'code' => 'TBL-02',
            'name' => 'Bunga Papan Baru',
        ]);

        $this->put(route('admin.products.update', $product), [
            'code' => $other->code,
            'name' => 'Bunga Papan Baru',
            'category_id' => $category->id,
            'status' => 'active',
        ])->assertSessionHasErrors('code');
    }

    public function test_admin_login_rejects_staff_accounts(): void
    {
        $staff = User::factory()->create();

        $this->post(route('admin.login.store'), [
            'email' => $staff->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
    }

    public function test_admin_can_permanently_delete_an_unused_product(): void
    {
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create();

        $this->actingAs($admin)
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    private function createAdmin(): User
    {
        $user = User::factory()->create();
        $user->role = 'admin';
        $user->save();

        return $user;
    }
}
