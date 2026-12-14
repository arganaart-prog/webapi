<?php

namespace Tests\Unit;

use App\Services\AI\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AIServiceTest extends TestCase
{
    use RefreshDatabase;

    private GeminiService $aiService;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Mock the Google Cloud dependency since we don't have actual API keys
        $this->aiService = app(GeminiService::class);
    }

    /** @test */
    public function it_can_classify_intent()
    {
        $message = 'Halo, ada bunga papan untuk wedding?';
        $intent = $this->aiService->classifyIntent($message);
        
        $this->assertIsArray($intent);
        $this->assertNotEmpty($intent);
        
        // Should detect greeting and product inquiry
        $this->assertArrayHasKey('greeting', $intent);
        $this->assertArrayHasKey('product_inquiry', $intent);
    }

    /** @test */
    public function it_can_extract_entities()
    {
        $message = 'Saya mau pesan BP-001 untuk daerah Malang';
        $entities = $this->aiService->extractEntities($message, [
            ['code' => 'BP-001', 'name' => 'Bunga Papan Wedding Premium']
        ]);
        
        $this->assertIsArray($entities);
        $this->assertArrayHasKey('product_codes', $entities);
        $this->assertArrayHasKey('locations', $entities);
        
        // Should extract product code BP-001
        $this->assertContains('BP-001', $entities['product_codes']);
        
        // Should extract location Malang
        $this->assertContains('Malang', $entities['locations']);
    }

    /** @test */
    public function it_can_determine_if_escalation_is_needed()
    {
        $normalMessage = 'Halo, bisa lihat katalog?';
        $escalationMessage = 'Saya mau komplain serius tentang pesanan saya!';
        
        $normalResult = $this->aiService->requiresHumanEscalation($normalMessage);
        $escalationResult = $this->aiService->requiresHumanEscalation($escalationMessage);
        
        $this->assertFalse($normalResult);
        $this->assertTrue($escalationResult);
    }

    /** @test */
    public function it_can_generate_catalog_response()
    {
        $category = 'Bunga Papan';
        $products = [
            [
                'code' => 'BP-001',
                'name' => 'Bunga Papan Wedding Premium',
                'price' => 1500000,
                'description' => 'Bunga papan untuk pernikahan dengan desain premium',
            ],
            [
                'code' => 'HB-001',
                'name' => 'Hand Bouquet',
                'description' => 'Rangkaian bunga tangan',
            ],
        ];
        
        $response = $this->aiService->generateCatalogResponse($category, $products);
        
        $this->assertIsString($response);
        $this->assertNotEmpty($response);
        $this->assertStringContainsString('Bunga Papan', $response);
        $this->assertStringContainsString('BP-001', $response);
        // Check for price in any format (1,500,000 or 1.500.000)
        $this->assertTrue(
            str_contains($response, '1,500,000') || str_contains($response, '1.500.000'),
            'Response should contain price 1,500,000 or 1.500.000'
        );
        $this->assertStringContainsString('Harga katalog: belum tersedia', $response);
    }

    /** @test */
    public function it_can_parse_partner_response()
    {
        $partnerResponse = 'TERSEDIA HARGA: 475000 ESTIMASI: 3 JAM';
        $parsedData = $this->aiService->parsePartnerResponse($partnerResponse);
        
        $this->assertIsArray($parsedData);
        $this->assertArrayHasKey('availability', $parsedData);
        $this->assertArrayHasKey('price', $parsedData);
        $this->assertArrayHasKey('production_hours', $parsedData);
        
        $this->assertEquals('available', $parsedData['availability']);
        $this->assertEquals(475000, $parsedData['price']);
        $this->assertEquals(3, $parsedData['production_hours']);
    }

    /** @test */
    public function it_can_generate_order_confirmation()
    {
        $orderData = [
            'order_number' => 'FG-20261213-0001',
            'date' => '13/12/2026',
            'total' => 1500000,
            'product_list' => "1. Bunga Papan Wedding Premium (BP-001) - Rp 1,500,000",
        ];
        
        $customerData = [
            'name' => 'Budi Santoso',
        ];
        
        $response = $this->aiService->generateOrderConfirmationMessage($orderData, $customerData);
        
        $this->assertIsString($response);
        $this->assertNotEmpty($response);
        $this->assertStringContainsString('Budi Santoso', $response);
        $this->assertStringContainsString('FG-20261213-0001', $response);
        $this->assertStringContainsString('1,500,000', $response);
    }

    /** @test */
    public function it_can_validate_responses()
    {
        $validResponse = 'Terima kasih telah menghubungi Floragate. Ada yang bisa kami bantu?';
        $invalidResponse = '';
        $errorResponse = 'Sorry, I encountered an error while processing your request.';
        
        $this->assertTrue($this->aiService->validateResponse($validResponse));
        $this->assertFalse($this->aiService->validateResponse($invalidResponse));
        $this->assertFalse($this->aiService->validateResponse($errorResponse));
    }

    /** @test */
    public function it_can_generate_stock_inquiry_message()
    {
        $productData = [
            'code' => 'BP-001',
            'name' => 'Bunga Papan Wedding Premium',
            'category' => 'Bunga Papan',
        ];
        
        $partnerData = [
            'business_name' => 'Florist Indah Malang',
        ];
        
        $customerData = [
            'location' => 'Malang Kota',
        ];
        
        $message = $this->aiService->generateStockInquiryMessage($productData, $partnerData, $customerData);
        
        $this->assertIsString($message);
        $this->assertNotEmpty($message);
        $this->assertStringContainsString('BP-001', $message);
        $this->assertStringContainsString('Bunga Papan Wedding Premium', $message);
        $this->assertStringContainsString('Malang Kota', $message);
        $this->assertStringContainsString('Mitra Floragate', $message);
    }
}