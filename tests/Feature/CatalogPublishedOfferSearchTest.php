<?php

namespace Tests\Feature;

use App\Enums\ConversationStatus;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Partner;
use App\Models\PartnerProduct;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\AI\GeminiService;
use App\Services\Catalog\ProductSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogPublishedOfferSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_search_finds_products_by_keyword_and_only_returns_complete_published_offers(): void
    {
        $category = Category::factory()->create([
            'name' => 'Hand Bouquet',
            'slug' => 'hand-bouquet',
        ]);
        $product = Product::factory()->for($category)->create([
            'code' => 'FG-HB-702',
            'name' => 'Bouquet Ceria',
            'keywords' => ['valentine', 'romantic gift'],
            'catalog_price' => 999999,
        ]);
        $partner = $this->createPartner();
        $published = $this->createOffer($product, $partner, [
            'code' => 'FG-HB-702-M001-O001',
            'design_name' => 'Mawar Valentine',
            'partner_price' => 320000,
            'floragate_price' => 475000,
            'status' => 'active',
            'service_areas' => ['Bandung'],
        ]);
        $this->createImage($product, $published, 'showcase', 'public/offers/showcase.jpg', 'public');
        $this->createImage($product, $published, 'partner_reference', 'offers/private/reference.jpg', 'local');
        $this->createOffer($product, $partner, [
            'code' => 'FG-HB-702-M001-O002',
            'design_name' => 'Draft Rahasia',
            'partner_price' => 100000,
            'floragate_price' => 150000,
            'status' => 'draft',
            'service_areas' => ['Jakarta'],
        ]);
        $this->createOffer($product, $partner, [
            'code' => 'FG-HB-702-M001-O003',
            'design_name' => 'Nonaktif Rahasia',
            'partner_price' => 110000,
            'floragate_price' => 170000,
            'status' => 'inactive',
            'service_areas' => ['Jakarta'],
        ]);
        $incomplete = $this->createOffer($product, $partner, [
            'code' => 'FG-HB-702-M001-O004',
            'design_name' => 'Aktif Tanpa Gambar',
            'partner_price' => 120000,
            'floragate_price' => 180000,
            'status' => 'active',
            'service_areas' => ['Jakarta'],
        ]);
        $this->createImage($product, $incomplete, 'partner_reference', 'offers/private/incomplete.jpg', 'local');

        $results = app(ProductSearchService::class)->searchForAI(['search_text' => 'valentine']);

        $this->assertCount(1, $results);
        $this->assertSame('Bouquet Ceria', $results[0]['name']);
        $this->assertCount(1, $results[0]['active_offers']);
        $this->assertSame('Mawar Valentine', $results[0]['active_offers'][0]['design_name']);
        $this->assertSame('475000.00', $results[0]['active_offers'][0]['catalog_price']);
        $this->assertArrayNotHasKey('partner_price', $results[0]['active_offers'][0]);
        $this->assertStringNotContainsString('reference.jpg', json_encode($results[0]));
        $this->assertSame(
            ['FG-HB-702-M001-O001'],
            array_column($results[0]['active_offers'], 'code')
        );
    }

    public function test_ai_price_response_uses_floragate_catalog_price_and_never_partner_cost(): void
    {
        $category = Category::factory()->create([
            'name' => 'Hand Bouquet',
            'slug' => 'hand-bouquet',
        ]);
        $product = Product::factory()->for($category)->create([
            'code' => 'FG-HB-703',
            'name' => 'Bouquet Valentine',
            'keywords' => ['valentine'],
            'catalog_price' => 999999,
        ]);
        $partner = $this->createPartner();
        $offer = $this->createOffer($product, $partner, [
            'code' => 'FG-HB-703-M001-O001',
            'design_name' => 'Mawar Valentine Premium',
            'partner_price' => 320000,
            'floragate_price' => 475000,
            'status' => 'active',
            'service_areas' => ['Bandung'],
        ]);
        $this->createImage($product, $offer, 'showcase', 'offers/showcase.jpg', 'public');
        $this->createImage($product, $offer, 'partner_reference', 'offers/private.jpg', 'local');

        $response = $this->askGemini('Berapa harga valentine?');

        $this->assertStringContainsString('Mawar Valentine Premium', $response);
        $this->assertStringContainsString('Rp 475.000', $response);
        $this->assertStringNotContainsString('Rp 320.000', $response);
        $this->assertStringNotContainsString('Rp 999.999', $response);
        $this->assertStringContainsString('Harga final dan ketersediaan harus dikonfirmasi', $response);
        $this->assertStringNotContainsString('offers/private.jpg', $response);
    }

    public function test_public_product_response_includes_showcase_but_never_partner_reference(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['name' => 'Produk Publik']);
        $partner = $this->createPartner();
        $offer = $this->createOffer($product, $partner, [
            'code' => 'FG-PUBLIC-001',
            'design_name' => 'Desain Publik',
            'partner_price' => 100000,
            'floragate_price' => 150000,
            'status' => 'active',
            'service_areas' => ['Depok'],
        ]);
        $this->createImage($product, $offer, 'showcase', 'offers/showcase-public.jpg', 'public');
        $this->createImage($product, $offer, 'partner_reference', 'offers/reference-private.jpg', 'local');

        $this->get('/api/catalog/products/'.$product->id)
            ->assertOk()
            ->assertSee('Desain Publik')
            ->assertSee('showcase-public.jpg')
            ->assertDontSee('reference-private.jpg')
            ->assertDontSee('100000');
    }

    public function test_showcase_images_remain_attached_to_their_own_offers(): void
    {
        $product = Product::factory()->for(Category::factory())->create();
        $firstPartner = $this->createPartner();
        $secondPartner = Partner::create([
            'business_name' => 'Florist AI 2',
            'contact_person' => 'Ayu',
            'whatsapp_number' => '+6281234567891',
            'service_areas' => ['Bandung'],
            'status' => 'active',
        ]);
        $first = $this->createOffer($product, $firstPartner, [
            'code' => 'FG-OFFER-A',
            'design_name' => 'Desain A',
            'status' => 'active',
        ]);
        $second = $this->createOffer($product, $secondPartner, [
            'code' => 'FG-OFFER-B',
            'design_name' => 'Desain B',
            'status' => 'active',
        ]);
        $this->createImage($product, $first, 'showcase', 'offers/a/showcase.jpg', 'public');
        $this->createImage($product, $first, 'partner_reference', 'offers/a/reference.jpg', 'local');
        $this->createImage($product, $second, 'showcase', 'offers/b/showcase.jpg', 'public');
        $this->createImage($product, $second, 'partner_reference', 'offers/b/reference.jpg', 'local');

        $publicOffers = app(ProductSearchService::class)->publicOffers($product);

        $this->assertSame(['FG-OFFER-A', 'FG-OFFER-B'], array_column($publicOffers, 'code'));
        $this->assertStringContainsString('offers/a/showcase.jpg', $publicOffers[0]['showcase_image_url']);
        $this->assertStringContainsString('offers/b/showcase.jpg', $publicOffers[1]['showcase_image_url']);
        $this->assertStringNotContainsString('reference.jpg', json_encode($publicOffers));
    }

    private function createPartner(): Partner
    {
        return Partner::create([
            'business_name' => 'Florist AI',
            'contact_person' => 'Sari',
            'whatsapp_number' => '+6281234567890',
            'service_areas' => ['Bandung'],
            'status' => 'active',
        ]);
    }

    private function createOffer(Product $product, Partner $partner, array $attributes): PartnerProduct
    {
        return PartnerProduct::create(array_merge([
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'design_name' => 'Desain',
            'partner_price' => 100000,
            'floragate_price' => 150000,
            'service_areas' => ['Bandung'],
            'status' => 'draft',
        ], $attributes));
    }

    private function createImage(
        Product $product,
        PartnerProduct $offer,
        string $type,
        string $path,
        string $disk
    ): ProductImage {
        return ProductImage::create([
            'product_id' => $product->id,
            'partner_product_id' => $offer->id,
            'image_path' => $path,
            'disk' => $disk,
            'image_type' => $type,
            'alt_text' => $type,
            'is_current' => true,
        ]);
    }

    private function askGemini(string $content): string
    {
        $conversation = Conversation::create([
            'status' => ConversationStatus::Active,
            'ai_enabled' => true,
        ]);
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'customer',
            'content' => $content,
            'message_type' => 'text',
            'delivery_status' => 'sent',
        ]);

        return app(GeminiService::class)
            ->processCustomerMessage($message, $conversation)
            ->content;
    }
}
