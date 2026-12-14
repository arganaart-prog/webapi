<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Enums\ConversationStatus;
use App\Services\AI\GeminiService;
use App\Services\Catalog\ProductSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogProductSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_searches_products_by_name_code_and_category(): void
    {
        $category = Category::factory()->create([
            'name' => 'Bunga Papan Wedding',
            'slug' => 'bunga-papan-wedding',
        ]);
        $product = Product::factory()->for($category)->create([
            'code' => 'BP-101',
            'name' => 'Bunga Papan Wedding Premium',
            'keywords' => ['wedding premium', 'bunga papan'],
        ]);
        $search = app(ProductSearchService::class);

        $this->assertSame(
            ['BP-101'],
            collect($search->searchForAI(['search_text' => 'Wedding Premium']))->pluck('code')->all()
        );
        $this->assertSame(
            ['BP-101'],
            collect($search->searchForAI(['product_code' => 'BP-101']))->pluck('code')->all()
        );
        $this->assertSame(
            ['BP-101'],
            collect($search->searchForAI(['category' => 'bunga-papan-wedding']))->pluck('code')->all()
        );
        $this->assertSame($product->id, $search->searchForAI(['category' => 'Bunga Papan Wedding'])[0]['id']);
        $this->assertSame(
            ['BP-101'],
            collect($search->searchForAI(['search_text' => 'bunga papan']))->pluck('code')->all()
        );
    }

    public function test_search_only_returns_active_products_and_price_filters(): void
    {
        $category = Category::factory()->create();
        Product::factory()->for($category)->create([
            'code' => 'BP-201',
            'name' => 'Wedding Flower Active',
            'catalog_price' => 500000,
            'status' => 'active',
        ]);
        Product::factory()->for($category)->create([
            'code' => 'BP-202',
            'name' => 'Wedding Flower Inactive',
            'catalog_price' => 600000,
            'status' => 'inactive',
        ]);
        Product::factory()->for($category)->create([
            'code' => 'BP-203',
            'name' => 'Wedding Flower Discontinued',
            'catalog_price' => 500000,
            'status' => 'discontinued',
        ]);
        $search = app(ProductSearchService::class);

        $results = $search->searchForAI(['search_text' => 'Wedding Flower']);
        $this->assertSame(['BP-201'], collect($results)->pluck('code')->all());
        $this->assertSame(
            ['BP-201'],
            collect($search->searchForAI(['min_price' => 400000, 'max_price' => 550000]))
                ->pluck('code')
                ->all()
        );
        $this->assertSame([], $search->searchForAI(['category' => 'unknown-category']));
    }

    public function test_catalog_response_uses_active_database_products_and_catalog_price(): void
    {
        $category = Category::factory()->create([
            'name' => 'Bunga Papan',
            'slug' => 'bunga-papan',
        ]);
        Product::factory()->for($category)->create([
            'code' => 'BP-301',
            'name' => 'Bunga Papan Ceria',
            'catalog_price' => 725000,
        ]);
        Product::factory()->for($category)->create([
            'code' => 'BP-302',
            'name' => 'Bunga Papan Nonaktif',
            'status' => 'inactive',
        ]);

        $response = $this->askGemini('Tampilkan katalog bunga papan');

        $this->assertStringContainsString('Bunga Papan Ceria', $response);
        $this->assertStringContainsString('BP-301', $response);
        $this->assertStringContainsString('Rp 725.000', $response);
        $this->assertStringNotContainsString('Bunga Papan Nonaktif', $response);
        $this->assertStringContainsString('belum dikonfirmasi oleh mitra', $response);
    }

    public function test_price_inquiry_reports_missing_price_without_inventing_a_value(): void
    {
        $category = Category::factory()->create();
        Product::factory()->for($category)->create([
            'code' => 'HB-401',
            'name' => 'Hand Bouquet Tanpa Harga',
            'catalog_price' => null,
        ]);

        $response = $this->askGemini('Berapa harga Hand Bouquet Tanpa Harga?');

        $this->assertStringContainsString('Hand Bouquet Tanpa Harga', $response);
        $this->assertStringContainsString('harga katalog belum tersedia', $response);
        $this->assertStringNotContainsString('Rp ', $response);

        $unknownResponse = $this->askGemini('Berapa harga Produk Hantu?');
        $this->assertStringContainsString('tidak menemukan produk', $unknownResponse);
        $this->assertStringNotContainsString('Produk Hantu', $unknownResponse);
    }

    public function test_stock_inquiry_requires_partner_confirmation(): void
    {
        $category = Category::factory()->create();
        Product::factory()->for($category)->create([
            'code' => 'SF-501',
            'name' => 'Standing Flower Anggrek',
        ]);

        $response = $this->askGemini('Apakah SF-501 tersedia?');

        $this->assertStringContainsString('Standing Flower Anggrek', $response);
        $this->assertStringContainsString('tidak memastikan stok terkini', $response);
        $this->assertStringContainsString('dikonfirmasi kepada mitra florist', $response);
        $this->assertStringNotContainsString('stok tersedia', strtolower($response));
    }

    private function askGemini(string $content): string
    {
        $conversation = Conversation::create([
            'status' => ConversationStatus::Active,
            'ai_enabled' => true,
        ]);
        $this->assertSame(ConversationStatus::Active, $conversation->status);
        $customerMessage = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'customer',
            'content' => $content,
            'message_type' => 'text',
            'delivery_status' => 'sent',
        ]);

        return app(GeminiService::class)
            ->processCustomerMessage($customerMessage, $conversation)
            ->content;
    }
}
