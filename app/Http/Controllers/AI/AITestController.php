<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Models\AISetting;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Message;
use App\Services\AI\AIServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AITestController extends Controller
{
    private AIServiceInterface $aiService;

    public function __construct(AIServiceInterface $aiService)
    {
        $this->aiService = $aiService;
    }

    /**
     * Test AI intent classification
     */
    public function testIntentClassification(Request $request)
    {
        $message = $request->input('message', 'Halo, ada bunga papan untuk wedding?');
        
        try {
            $intent = $this->aiService->classifyIntent($message);
            $entities = $this->aiService->extractEntities($message);
            $requiresEscalation = $this->aiService->requiresHumanEscalation($message);
            
            return response()->json([
                'success' => true,
                'message' => $message,
                'intent_classification' => $intent,
                'entity_extraction' => $entities,
                'requires_human_escalation' => $requiresEscalation,
            ]);
        } catch (\Exception $e) {
            Log::error('AI test error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Test AI response generation
     */
    public function testResponseGeneration(Request $request)
    {
        $message = $request->input('message', 'Halo, saya ingin melihat katalog bunga papan');
        
        try {
            // Create test conversation
            $customer = Customer::first() ?? Customer::create([
                'name' => 'Test Customer',
                'whatsapp_number' => '+6289999999999',
                'city' => 'Malang',
                'province' => 'Jawa Timur',
            ]);
            
            $conversation = Conversation::create([
                'customer_id' => $customer->id,
                'status' => 'active',
                'ai_enabled' => true,
            ]);
            
            // Create customer message
            $customerMessage = Message::create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'customer',
                'content' => $message,
                'message_type' => 'text',
                'delivery_status' => 'sent',
            ]);
            
            // Process with AI
            $aiMessage = $this->aiService->processCustomerMessage($customerMessage, $conversation);
            
            return response()->json([
                'success' => true,
                'customer_message' => $message,
                'ai_response' => $aiMessage->content,
                'conversation_id' => $conversation->id,
                'message_id' => $aiMessage->id,
            ]);
        } catch (\Exception $e) {
            Log::error('AI response test error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Test catalog response generation
     */
    public function testCatalogResponse(Request $request)
    {
        $category = $request->input('category', 'Bunga Papan');
        
        $sampleProducts = [
            [
                'code' => 'BP-001',
                'name' => 'Bunga Papan Wedding Premium',
                'price' => 1500000,
                'description' => 'Bunga papan untuk pernikahan dengan desain premium',
            ],
            [
                'code' => 'BP-002',
                'name' => 'Bunga Papan Duka Cita',
                'price' => 1200000,
                'description' => 'Bunga papan untuk duka cita dengan desain elegan',
            ],
            [
                'code' => 'BP-003',
                'name' => 'Bunga Papan Congratulations',
                'price' => 1300000,
                'description' => 'Bunga papan untuk ucapan selamat',
            ],
        ];
        
        try {
            $response = $this->aiService->generateCatalogResponse($category, $sampleProducts);
            
            return response()->json([
                'success' => true,
                'category' => $category,
                'catalog_response' => $response,
            ]);
        } catch (\Exception $e) {
            Log::error('Catalog response test error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Test partner response parsing
     */
    public function testPartnerResponseParsing(Request $request)
    {
        $partnerResponse = $request->input('response', 'TERSEDIA HARGA: 475000 ESTIMASI: 3 JAM');
        
        try {
            $parsedData = $this->aiService->parsePartnerResponse($partnerResponse);
            
            return response()->json([
                'success' => true,
                'partner_response' => $partnerResponse,
                'parsed_data' => $parsedData,
            ]);
        } catch (\Exception $e) {
            Log::error('Partner response parsing test error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get AI settings
     */
    public function getAISettings()
    {
        try {
            $settings = AISetting::active()->get();
            
            return response()->json([
                'success' => true,
                'settings' => $settings,
            ]);
        } catch (\Exception $e) {
            Log::error('AI settings fetch error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Test complete AI workflow
     */
    public function testCompleteWorkflow()
    {
        try {
            // Test 1: Intent Classification
            $intentTest = $this->aiService->classifyIntent('Halo, ada bunga papan untuk wedding?');
            
            // Test 2: Entity Extraction
            $entityTest = $this->aiService->extractEntities('Saya mau pesan BP-001 untuk daerah Malang', [
                ['code' => 'BP-001', 'name' => 'Bunga Papan Wedding Premium']
            ]);
            
            // Test 3: Response Generation
            $customer = Customer::first();
            $conversation = Conversation::create([
                'customer_id' => $customer->id,
                'status' => 'active',
                'ai_enabled' => true,
            ]);
            
            $customerMessage = Message::create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'customer',
                'content' => 'Bisa lihat katalog hand bouquet?',
                'message_type' => 'text',
                'delivery_status' => 'sent',
            ]);
            
            $aiMessage = $this->aiService->processCustomerMessage($customerMessage, $conversation);
            
            // Test 4: Catalog Response
            $catalogResponse = $this->aiService->generateCatalogResponse('Hand Bouquet', [
                ['code' => 'HB-001', 'name' => 'Hand Bouquet Roses', 'price' => 350000, 'description' => 'Bouquet tangan dengan bunga mawar'],
                ['code' => 'HB-002', 'name' => 'Hand Bouquet Lilies', 'price' => 400000, 'description' => 'Bouquet tangan dengan bunga lili'],
            ]);
            
            // Test 5: Partner Response Parsing
            $parsedResponse = $this->aiService->parsePartnerResponse('TERSEDIA HARGA: 475000 ESTIMASI: 3 JAM');
            
            // Test 6: Order Confirmation
            $orderConfirmation = $this->aiService->generateOrderConfirmationMessage([
                'order_number' => 'FG-20261213-0001',
                'date' => date('d/m/Y'),
                'total' => 1500000,
                'product_list' => "1. Bunga Papan Wedding Premium (BP-001) - Rp 1,500,000",
            ], [
                'name' => 'Budi Santoso',
            ]);
            
            return response()->json([
                'success' => true,
                'tests' => [
                    'intent_classification' => $intentTest,
                    'entity_extraction' => $entityTest,
                    'response_generation' => [
                        'customer_message' => $customerMessage->content,
                        'ai_response' => $aiMessage->content,
                    ],
                    'catalog_response' => $catalogResponse,
                    'partner_response_parsing' => $parsedResponse,
                    'order_confirmation' => $orderConfirmation,
                ],
                'message' => 'All AI tests completed successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Complete AI workflow test error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}