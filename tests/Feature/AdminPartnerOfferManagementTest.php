<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Partner;
use App\Models\PartnerProduct;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminPartnerOfferManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_offer_form_explains_that_its_service_area_controls_delivery_matching(): void
    {
        $this->actingAs($this->createAdmin())
            ->get(route('admin.offers.create'))
            ->assertOk()
            ->assertSee('Area pada penawaran inilah yang dipakai untuk mencocokkan permintaan ongkir')
            ->assertSee('area profil mitra saja tidak cukup');
    }

    public function test_admin_can_create_multiple_designs_for_the_same_partner_and_product(): void
    {
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-410',
            'name' => 'Bunga Papan',
        ]);
        $partner = $this->createPartner();
        $this->actingAs($admin);

        $this->post(route('admin.offers.store'), $this->offerPayload($product, $partner, 'Desain Mawar', 350000, 550000))
            ->assertRedirect();
        $this->post(route('admin.offers.store'), $this->offerPayload($product, $partner, 'Desain Lily', 400000, 650000))
            ->assertRedirect();

        $offers = PartnerProduct::orderBy('id')->get();
        $this->assertCount(2, $offers);
        $this->assertNotSame($offers[0]->code, $offers[1]->code);
        $this->assertSame('Varian ukuran standar', $offers[0]->design_name);
        $this->assertSame('350000.00', $offers[0]->partner_price);
        $this->assertSame('550000.00', $offers[0]->floragate_price);
        $this->assertSame('400000.00', $offers[1]->partner_price);
        $this->assertSame('650000.00', $offers[1]->floragate_price);
        $this->assertSame(['Jakarta Selatan', 'Depok'], $offers[0]->service_areas);
    }

    public function test_rupiah_dot_format_is_saved_as_numeric_price(): void
    {
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-RUPIAH',
            'name' => 'Bunga Papan Rupiah',
        ]);
        $partner = $this->createPartner();

        $payload = $this->offerPayload($product, $partner, 'Desain Format Harga', 350000, 550000);
        $payload['partner_price'] = '350.000';
        $payload['floragate_price'] = '550.000';

        $this->actingAs($admin)
            ->post(route('admin.offers.store'), $payload)
            ->assertRedirect();

        $offer = PartnerProduct::firstOrFail();
        $this->assertSame('350000.00', $offer->partner_price);
        $this->assertSame('550000.00', $offer->floragate_price);
    }

    public function test_inactive_partner_cannot_receive_a_new_offer(): void
    {
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create();
        $partner = $this->createPartner('inactive');

        $this->actingAs($admin)
            ->post(route('admin.offers.store'), $this->offerPayload($product, $partner, 'Desain Nonaktif', 100000, 150000))
            ->assertSessionHasErrors('partner_id');

        $this->assertDatabaseCount('partner_products', 0);
    }

    public function test_legacy_catalog_api_allows_multiple_designs_and_rejects_staff_users(): void
    {
        $staff = User::factory()->create();
        $product = Product::factory()->for(Category::factory())->create();
        $partner = $this->createPartner();
        $payload = [
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'design_name' => 'API Design One',
            'partner_price' => 100000,
            'floragate_price' => 150000,
            'availability' => 'in_stock',
        ];

        $this->actingAs($staff)->postJson('/api/admin/catalog/partner-products', $payload)->assertForbidden();
        $this->assertDatabaseCount('partner_products', 0);

        $admin = $this->createAdmin();
        $this->actingAs($admin)->postJson('/api/admin/catalog/partner-products', $payload)->assertCreated();
        $payload['design_name'] = 'API Design Two';
        $this->postJson('/api/admin/catalog/partner-products', $payload)->assertCreated();

        $this->assertDatabaseCount('partner_products', 2);
        $this->assertSame(
            2,
            PartnerProduct::where('product_id', $product->id)->where('partner_id', $partner->id)->count()
        );
    }

    public function test_offer_filters_by_area_and_inactive_keeps_the_offer_record(): void
    {
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create();
        $partner = $this->createPartner();
        $this->actingAs($admin)
            ->post(route('admin.offers.store'), $this->offerPayload($product, $partner, 'Desain Area', 100000, 150000))
            ->assertRedirect();

        $offer = PartnerProduct::firstOrFail();
        $this->get(route('admin.offers.index', [
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'category_id' => $product->category_id,
            'status' => 'draft',
            'area' => 'Depok',
            'min_price' => 140000,
            'max_price' => 160000,
        ]))
            ->assertOk()
            ->assertSee($offer->code);
        $payload = $this->offerPayload($product, $partner, 'Desain Area', 120000, 160000);
        $payload['status'] = 'inactive';
        $this->put(route('admin.offers.update', $offer), $payload)
            ->assertRedirect(route('admin.offers.edit', $offer));

        $this->assertDatabaseHas('partner_products', [
            'id' => $offer->id,
            'status' => 'inactive',
        ]);
    }

    public function test_deactivating_an_offer_preserves_order_item_history(): void
    {
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create();
        $partner = $this->createPartner();
        $offer = PartnerProduct::create([
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'code' => 'FG-HISTORY-001',
            'design_name' => 'Desain Bersejarah',
            'partner_price' => 100000,
            'floragate_price' => 150000,
            'status' => 'draft',
        ]);
        $customer = Customer::create([
            'name' => 'Pelanggan Riwayat',
            'whatsapp_number' => '+6281234567800',
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'customer_id' => $customer->id,
            'order_number' => 'FG-HISTORY-ORDER-001',
            'status' => 'draft',
            'total_price' => 150000,
            'payment_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $product->id,
            'partner_product_id' => $offer->id,
            'quantity' => 1,
            'unit_price' => 150000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = $this->offerPayload($product, $partner, 'Desain Bersejarah', 100000, 150000);
        $payload['status'] = 'inactive';
        $this->actingAs($admin)
            ->put(route('admin.offers.update', $offer), $payload)
            ->assertRedirect(route('admin.offers.edit', $offer));

        $this->assertDatabaseHas('order_items', [
            'order_id' => $orderId,
            'partner_product_id' => $offer->id,
        ]);
    }

    public function test_admin_can_permanently_delete_an_unused_offer(): void
    {
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create();
        $partner = $this->createPartner();
        $offer = PartnerProduct::create([
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'code' => 'FG-OFFER-001',
            'design_name' => 'Desain Sederhana',
            'partner_price' => 100000,
            'floragate_price' => 150000,
            'service_areas' => ['Jakarta'],
            'status' => 'draft',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.offers.destroy', $offer))
            ->assertRedirect(route('admin.offers.index'));

        $this->assertDatabaseMissing('partner_products', ['id' => $offer->id]);
    }

    private function offerPayload(Product $product, Partner $partner, string $design, int $partnerPrice, int $salePrice): array
    {
        return [
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'design_name' => $design,
            'partner_price' => $partnerPrice,
            'floragate_price' => $salePrice,
            'service_areas' => 'Jakarta Selatan, Depok',
            'production_estimate_hours' => 24,
            'status' => 'draft',
        ];
    }

    private function createPartner(string $status = 'active'): Partner
    {
        return Partner::create([
            'business_name' => 'Florist Offer '.$status,
            'contact_person' => 'Mawar',
            'whatsapp_number' => '+6281234567890',
            'service_areas' => ['Jakarta Selatan'],
            'status' => $status,
        ]);
    }

    private function createAdmin(): User
    {
        $user = User::factory()->create();
        $user->role = 'admin';
        $user->save();

        return $user;
    }
}
