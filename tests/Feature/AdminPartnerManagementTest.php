<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Partner;
use App\Models\PartnerProduct;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminPartnerManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_partner_and_normalize_indonesian_whatsapp_number(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->post(route('admin.partners.store'), [
            'business_name' => 'Florist Melati',
            'contact_person' => 'Sari',
            'whatsapp_number' => '0812 3456 7890',
            'service_areas' => "Jakarta Selatan,\nDepok",
            'status' => 'active',
            'communication_consent' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('partners', [
            'business_name' => 'Florist Melati',
            'whatsapp_number' => '+6281234567890',
            'status' => 'active',
            'communication_consent' => 1,
        ]);
        $this->assertSame(
            ['Jakarta Selatan', 'Depok'],
            Partner::firstOrFail()->service_areas
        );
    }

    public function test_invalid_or_duplicate_whatsapp_numbers_are_rejected(): void
    {
        $admin = $this->createAdmin();
        Partner::create([
            'business_name' => 'Florist Existing',
            'contact_person' => 'Ayu',
            'whatsapp_number' => '+6281234567890',
            'service_areas' => ['Jakarta'],
            'status' => 'active',
        ]);

        $payload = [
            'business_name' => 'Florist Another',
            'contact_person' => 'Budi',
            'whatsapp_number' => '0812-3456-7890',
            'service_areas' => 'Bandung',
            'status' => 'active',
        ];

        $this->actingAs($admin)
            ->post(route('admin.partners.store'), $payload)
            ->assertSessionHasErrors('whatsapp_number');

        $payload['whatsapp_number'] = 'abc';
        $this->post(route('admin.partners.store'), $payload)
            ->assertSessionHasErrors('whatsapp_number');
    }

    public function test_inactive_partner_remains_listed_and_can_be_reactivated(): void
    {
        $admin = $this->createAdmin();
        $partner = Partner::create([
            'business_name' => 'Florist Nonaktif',
            'contact_person' => 'Dina',
            'whatsapp_number' => '+6281234567890',
            'service_areas' => ['Bandung'],
            'status' => 'inactive',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.partners.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee('Florist Nonaktif');

        $this->put(route('admin.partners.update', $partner), [
            'business_name' => 'Florist Nonaktif',
            'contact_person' => 'Dina',
            'whatsapp_number' => '+6281234567890',
            'service_areas' => 'Bandung',
            'status' => 'active',
        ])->assertRedirect();

        $this->assertDatabaseHas('partners', [
            'id' => $partner->id,
            'status' => 'active',
        ]);
    }

    public function test_legacy_scalar_service_area_renders_on_partner_list_and_edit_form(): void
    {
        $admin = $this->createAdmin();
        $partner = Partner::create([
            'business_name' => 'Florist Data Lama',
            'contact_person' => 'Ayu',
            'whatsapp_number' => '+6281234567890',
            'service_areas' => ['Bandung'],
            'status' => 'active',
        ]);
        DB::table('partners')
            ->where('id', $partner->id)
            ->update(['service_areas' => json_encode('Bandung', JSON_THROW_ON_ERROR)]);

        $this->actingAs($admin)
            ->get(route('admin.partners.index'))
            ->assertOk()
            ->assertSee('Bandung');

        $this->get(route('admin.partners.edit', $partner))
            ->assertOk()
            ->assertSee('Bandung');

        $this->assertSame(['Bandung'], $partner->fresh()->service_areas);
    }

    public function test_partner_list_shows_why_a_partner_cannot_receive_delivery_requests(): void
    {
        $admin = $this->createAdmin();
        Partner::create([
            'business_name' => 'Florist Belum Siap',
            'contact_person' => 'Ayu',
            'whatsapp_number' => '+6281234567890',
            'service_areas' => ['Malang'],
            'status' => 'active',
            'communication_consent' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.partners.index'))
            ->assertOk()
            ->assertSee('Izin WhatsApp belum aktif')
            ->assertSee('Belum ada penawaran aktif berarea')
            ->assertSee('Kelola penawaran');
    }

    public function test_partner_list_marks_published_area_offer_as_ready_for_delivery_requests(): void
    {
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create(['status' => 'active']);
        $partner = Partner::create([
            'business_name' => 'Florist Siap',
            'contact_person' => 'Ayu',
            'whatsapp_number' => '+6281234567890',
            'service_areas' => ['Malang'],
            'status' => 'active',
            'communication_consent' => true,
        ]);
        $offer = PartnerProduct::create([
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'code' => 'FG-READY-OFFER',
            'design_name' => 'Desain Siap',
            'partner_price' => 300000,
            'floragate_price' => 450000,
            'service_areas' => ['Malang'],
            'service_area_unavailable' => false,
            'status' => 'active',
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'partner_product_id' => $offer->id,
            'image_path' => 'offers/showcase-public.jpg',
            'disk' => 'public',
            'image_type' => 'showcase',
            'is_current' => true,
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'partner_product_id' => $offer->id,
            'image_path' => 'offers/reference-private.jpg',
            'disk' => 'local',
            'image_type' => 'partner_reference',
            'is_current' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.partners.index'))
            ->assertOk()
            ->assertSee('Siap (1 penawaran)');
    }

    public function test_admin_can_permanently_delete_an_unused_partner(): void
    {
        $admin = $this->createAdmin();
        $partner = Partner::create([
            'business_name' => 'Florist Hapus',
            'contact_person' => 'Dina',
            'whatsapp_number' => '+6281234567899',
            'service_areas' => ['Bandung'],
            'status' => 'inactive',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.partners.destroy', $partner))
            ->assertRedirect(route('admin.partners.index'));

        $this->assertDatabaseMissing('partners', ['id' => $partner->id]);
    }

    private function createAdmin(): User
    {
        $user = User::factory()->create();
        $user->role = 'admin';
        $user->save();

        return $user;
    }
}
