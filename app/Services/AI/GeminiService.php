<?php

namespace App\Services\AI;

use App\Enums\MessageSenderType;
use App\Models\AISetting;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Catalog\ProductSearchService;
use Exception;
use Google\Cloud\AIPlatform\V1\Content;
use Google\Cloud\AIPlatform\V1\GenerateContentRequest;
use Google\Cloud\AIPlatform\V1\GenerateContentResponse;
use Google\Cloud\AIPlatform\V1\GenerationConfig;
use Google\Cloud\AIPlatform\V1\HarmCategory;
use Google\Cloud\AIPlatform\V1\SafetySetting;
use Google\Cloud\AIPlatform\V1\Client\PredictionServiceClient;
use Google\Cloud\AIPlatform\V1\Part;
use Illuminate\Support\Facades\Log;

class GeminiService implements AIServiceInterface
{
    private ?PredictionServiceClient $client;
    private string $model;
    private array $config;
    private AISetting $aiSetting;
    private ProductSearchService $productSearchService;

    public function __construct(ProductSearchService $productSearchService)
    {
        $this->productSearchService = $productSearchService;
        $this->initializeClient();
        $this->loadAISettings();
    }

    private function initializeClient(): void
    {
        try {
            $apiKey = env('GEMINI_API_KEY');
            $this->model = env('GEMINI_MODEL', 'gemini-2.0-flash');
            
            // Allow mock mode for development/testing
            $useMock = empty($apiKey) || env('APP_ENV') === 'testing';
            
            if ($useMock) {
                $this->client = null; // Use mock mode
                Log::info('GeminiService initialized in MOCK mode (no API key provided)');
            } else {
                if (empty($apiKey)) {
                    throw new Exception('GEMINI_API_KEY is not configured in environment variables');
                }

                // Initialize the client with API key
                $this->client = new PredictionServiceClient([
                    'credentials' => $apiKey,
                    'apiEndpoint' => 'us-central1-aiplatform.googleapis.com',
                ]);

                Log::info('GeminiService initialized with model: ' . $this->model);
            }

        } catch (Exception $e) {
            Log::error('Failed to initialize GeminiService: ' . $e->getMessage());
            // Fall back to mock mode
            $this->client = null;
            Log::info('GeminiService falling back to MOCK mode');
        }
    }

    private function loadAISettings(): void
    {
        $this->aiSetting = AISetting::getDefault() ?? $this->createDefaultAISetting();
        
        $this->config = [
            'temperature' => $this->aiSetting->temperature,
            'max_tokens' => $this->aiSetting->max_tokens,
            'context_window' => $this->aiSetting->context_window,
        ];
    }

    private function createDefaultAISetting(): AISetting
    {
        return AISetting::create([
            'personality_name' => 'Floragate Standard',
            'system_instructions' => 'Anda adalah Floragate AI, asisten virtual untuk Floragate - The Gateway to Meaningful Moments.',
            'model_name' => $this->model,
            'temperature' => 0.7,
            'max_tokens' => 1000,
            'context_window' => 10,
            'is_active' => true,
        ]);
    }

    public function processCustomerMessage(Message $customerMessage, Conversation $conversation): Message
    {
        try {
            $context = $this->getConversationContext($conversation);
            $userMessage = $customerMessage->content;
            
            // Classify intent
            $intent = $this->classifyIntent($userMessage);

            // Check if escalation is needed before looking up catalog data.
            if ($this->requiresHumanEscalation($userMessage, $context)) {
                $response = "Permintaan ini memerlukan perhatian khusus dari tim kami. Mohon menunggu sebentar, tim administrator akan segera menghubungi Anda.";

                $conversation->update(['status' => 'escalated', 'ai_enabled' => false]);

                return $this->createAiMessage($conversation, $response);
            }

            if (
                isset($intent['catalog_request'])
                || isset($intent['product_inquiry'])
                || isset($intent['price_inquiry'])
                || isset($intent['stock_inquiry'])
            ) {
                $entities = $this->extractEntities($userMessage);
                $criteria = ['limit' => 10];

                if (!empty($entities['product_codes'])) {
                    $criteria['product_code'] = $entities['product_codes'][0];
                } elseif (isset($intent['catalog_request']) && !empty($entities['categories'])) {
                    $criteria['category'] = $entities['categories'][0];
                } elseif (!isset($intent['catalog_request'])) {
                    $searchText = preg_replace(
                        '/\b(berapa|harga|produk|tolong|saya|mau|ingin|ada|apakah|tersedia|stok|kode|nama|cari|untuk|yang|di|dari|dong)\b/iu',
                        ' ',
                        $userMessage
                    );
                    $searchText = preg_replace('/[^\p{L}\p{N}\s-]/u', ' ', $searchText);
                    $criteria['search_text'] = trim(preg_replace('/\s+/', ' ', $searchText));
                }

                $products = $this->productSearchService->searchForAI($criteria);

                if (isset($intent['catalog_request'])) {
                    $category = $entities['categories'][0] ?? 'Katalog';

                    return $this->createAiMessage(
                        $conversation,
                        $this->generateCatalogResponse(
                            $category,
                            $this->customerCatalogProducts($products)
                        )
                    );
                }

                if (isset($intent['price_inquiry'])) {
                    return $this->createAiMessage(
                        $conversation,
                        $this->generatePriceInquiryResponse($this->customerCatalogProducts($products))
                    );
                }

                if (isset($intent['stock_inquiry'])) {
                    return $this->createAiMessage(
                        $conversation,
                        $this->generateStockInquiryResponse($products)
                    );
                }

                if (isset($intent['product_inquiry'])) {
                    return $this->createAiMessage(
                        $conversation,
                        $this->generateCatalogResponse(
                            'Katalog',
                            $this->customerCatalogProducts($products)
                        )
                    );
                }

                $context['catalog_products'] = $products;
            }
            
            // Generate response based on intent
            $aiResponse = $this->generateResponse($conversation, $userMessage, $context);
            
            // Validate response before sending
            if (!$this->validateResponse($aiResponse)) {
                $aiResponse = "Mohon maaf, saya sedang mengalami kendala teknis. Tim kami akan segera menghubungi Anda.";
            }
            
            return $this->createAiMessage($conversation, $aiResponse);

        } catch (Exception $e) {
            Log::error('Error processing customer message: ' . $e->getMessage());
            
            return $this->createAiMessage($conversation, 
                "Mohon maaf, terjadi kesalahan teknis. Tim kami akan segera menghubungi Anda."
            );
        }
    }

    public function generateResponse(Conversation $conversation, string $userMessage, array $context = []): string
    {
        try {
            $systemPrompt = $this->aiSetting->getSystemPrompt();
            $conversationHistory = $this->formatConversationHistory($conversation);
            
            $prompt = $this->buildPrompt($systemPrompt, $conversationHistory, $userMessage, $context);
            
            $response = $this->callGeminiAPI($prompt);
            
            return $this->cleanResponse($response);

        } catch (Exception $e) {
            Log::error('Error generating AI response: ' . $e->getMessage());
            return "Maaf, saya sedang mengalami masalah teknis. Mohon coba lagi atau hubungi tim kami.";
        }
    }

    public function classifyIntent(string $message): array
    {
        $message = strtolower(trim($message));
        
        $intents = [
            'greeting' => ['halo', 'hai', 'selamat', 'pagi', 'siang', 'sore', 'malam'],
            'product_inquiry' => ['bunga', 'produk', 'katalog', 'barang', 'item', 'ada'],
            'price_inquiry' => ['harga', 'berapa', 'mahal', 'murah', 'rp', 'rupiah'],
            'stock_inquiry' => ['stok', 'tersedia', 'ada', 'kosong', 'habis', 'ready'],
            'catalog_request' => ['katalog', 'lihat', 'tampilkan', 'show', 'foto', 'gambar'],
            'order_request' => ['pesan', 'order', 'beli', 'mau', 'ingin', 'pengen'],
            'delivery_inquiry' => ['ongkir', 'ongkitr', 'ongkos kirim', 'biaya kirim', 'biaya pengiriman', 'kirim', 'antar', 'delivery', 'pengiriman', 'alamat', 'lokasi'],
            'complaint' => ['komplain', 'kecewa', 'masalah', 'error', 'salah', 'rusak'],
            'thank_you' => ['terima kasih', 'thanks', 'makasih', 'sukses'],
            'goodbye' => ['bye', 'dadah', 'sampai jumpa', 'selesai'],
        ];

        $detectedIntents = [];
        foreach ($intents as $intent => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($message, $keyword)) {
                    $detectedIntents[$intent] = ($detectedIntents[$intent] ?? 0) + 1;
                }
            }
        }

        if (empty($detectedIntents)) {
            return ['unknown' => 1];
        }

        arsort($detectedIntents);
        return $detectedIntents;
    }

    public function extractEntities(string $message, array $availableProducts = []): array
    {
        $entities = [
            'product_codes' => [],
            'product_names' => [],
            'categories' => [],
            'prices' => [],
            'quantities' => [],
            'locations' => [],
            'dates' => [],
            'times' => [],
        ];

        // Extract product codes (like BP-001, HB-001)
        preg_match_all('/\b([A-Z]{2,}(?:-[A-Z0-9]+)*-\d{3})\b/', strtoupper($message), $codeMatches);
        $entities['product_codes'] = $codeMatches[1] ?? [];

        // Extract numbers that could be prices or quantities
        preg_match_all('/\b(\d+)\b/', $message, $numberMatches);
        $numbers = $numberMatches[1] ?? [];

        foreach ($numbers as $number) {
            if ($number > 10000) {
                $entities['prices'][] = (int) $number;
            } elseif ($number <= 100) {
                $entities['quantities'][] = (int) $number;
            }
        }

        // Extract locations (Indonesian cities)
        $indonesianCities = ['malang', 'surabaya', 'sidoarjo', 'jakarta', 'bandung', 'yogyakarta', 'semarang'];
        foreach ($indonesianCities as $city) {
            if (str_contains(strtolower($message), $city)) {
                $entities['locations'][] = ucfirst($city);
            }
        }

        // Extract product categories
        $categories = ['bunga papan', 'hand bouquet', 'standing flower', 'bunga meja'];
        foreach ($categories as $category) {
            if (str_contains(strtolower($message), $category)) {
                $entities['categories'][] = $category;
            }
        }

        return $entities;
    }

    public function requiresHumanEscalation(string $message, array $context = []): bool
    {
        $message = strtolower($message);
        
        // Keywords that require human intervention
        $escalationKeywords = [
            'manager', 'pemilik', 'bos', 'atasan',
            'komplain serius', 'kecewa berat', 'marah',
            'hukum', 'pengaduan', 'polisi',
            'refund', 'pengembalian uang', 'ganti rugi',
            'kebocoran data', 'privasi', 'rahasia',
        ];

        foreach ($escalationKeywords as $keyword) {
            if (str_contains($message, $keyword)) {
                return true;
            }
        }

        // Check for angry tone (multiple exclamation marks, caps)
        if (substr_count($message, '!') > 3 || substr_count($message, '??') > 1) {
            return true;
        }

        // Check message length (very long messages might need human review)
        if (strlen($message) > 500) {
            return true;
        }

        return false;
    }

    public function generateCatalogResponse(string $category, array $products): string
    {
        if (empty($products)) {
            return "Saya tidak menemukan produk aktif dalam kategori {$category} di katalog saat ini.";
        }

        $response = "Berikut produk dalam kategori {$category}:\n\n";
        
        foreach ($products as $index => $product) {
            $response .= ($index + 1) . ". {$product['name']}\n";
            $response .= "   Kode: {$product['code']}\n";
            if (!empty($product['active_offers'])) {
                foreach ($product['active_offers'] as $offer) {
                    $response .= "   Desain: {$offer['design_name']} ({$offer['code']})\n";
                    $response .= "   Harga katalog: " . $this->formatCatalogPrice($offer['catalog_price'] ?? null) . "\n";
                    if (!empty($offer['service_areas'])) {
                        $response .= '   Area layanan: ' . implode(', ', $offer['service_areas']) . "\n";
                    } elseif (!empty($offer['service_area_unavailable'])) {
                        $response .= "   Area layanan: belum tersedia\n";
                    }
                }
            } elseif (($product['price'] ?? null) !== null) {
                $response .= "   Harga katalog: " . $this->formatCatalogPrice($product['price']) . "\n";
            } else {
                $response .= "   Harga katalog: belum tersedia\n";
            }
            
            if (!empty($product['description'])) {
                $response .= "   Deskripsi: {$product['description']}\n";
            }
            
            $response .= "\n";
        }

        $response .= "Harga yang tercantum adalah harga katalog, belum dikonfirmasi oleh mitra. Ketersediaan stok perlu dikonfirmasi kepada mitra florist.";
        
        return $response;
    }

    private function generatePriceInquiryResponse(array $products): string
    {
        if (empty($products)) {
            return "Saya tidak menemukan produk yang cocok di katalog saat ini. Silakan kirim nama atau kode produk yang ingin ditanyakan.";
        }

        $response = "Informasi harga katalog:\n\n";
        foreach ($products as $product) {
            $response .= "{$product['name']} ({$product['code']}): ";
            if (!empty($product['active_offers'])) {
                $response .= "\n";
                foreach ($product['active_offers'] as $offer) {
                    $response .= "  {$offer['design_name']} ({$offer['code']}): ";
                    $response .= $this->formatCatalogPrice($offer['catalog_price'] ?? null).".\n";
                }
            } elseif (($product['price'] ?? null) === null) {
                $response .= "harga katalog belum tersedia.\n";
            } else {
                $response .= $this->formatCatalogPrice($product['price']).".\n";
            }
        }

        return $response . "\nHarga katalog bukan penawaran terbaru. Harga final dan ketersediaan harus dikonfirmasi oleh mitra florist.";
    }

    private function generateStockInquiryResponse(array $products): string
    {
        if (empty($products)) {
            return "Saya tidak menemukan produk yang cocok di katalog. Silakan kirim nama atau kode produk; stok tetap perlu dikonfirmasi kepada mitra florist sebelum dapat dipastikan.";
        }

        $product = $products[0];
        return "Saya menemukan {$product['name']} ({$product['code']}) di katalog, tetapi katalog tidak memastikan stok terkini. Ketersediaannya perlu dikonfirmasi kepada mitra florist sebelum dapat dipastikan.";
    }

    public function generateStockInquiryMessage(array $productData, array $partnerData, array $customerData): string
    {
        return "Selamat siang, Mitra Floragate.\n\n" .
               "Mohon konfirmasi ketersediaan produk berikut:\n\n" .
               "Kode Produk: {$productData['code']}\n" .
               "Nama Produk: {$productData['name']}\n" .
               "Kategori: {$productData['category']}\n" .
               "Area Pengiriman: {$customerData['location']}\n\n" .
               "Mohon informasikan:\n" .
               "1. Apakah produk tersedia?\n" .
               "2. Harga terbaru.\n" .
               "3. Estimasi pengerjaan.\n\n" .
               "Terima kasih.";
    }

    public function parsePartnerResponse(string $partnerResponse): array
    {
        $response = strtolower(trim($partnerResponse));
        
        $parsedData = [
            'availability' => 'unknown',
            'price' => null,
            'production_hours' => null,
            'confidence' => 0.5,
        ];

        // Check availability
        if (str_contains($response, 'tidak') || str_contains($response, 'habis') || str_contains($response, 'kosong')) {
            $parsedData['availability'] = 'not_available';
            $parsedData['confidence'] = 0.7;
        } elseif (str_contains($response, 'tersedia') || str_contains($response, 'ready') || str_contains($response, 'ada')) {
            $parsedData['availability'] = 'available';
            $parsedData['confidence'] = 0.8;
        } elseif (str_contains($response, 'pre order') || str_contains($response, 'pre-order')) {
            $parsedData['availability'] = 'pre_order';
            $parsedData['confidence'] = 0.6;
        }

        // Extract price
        preg_match_all('/\b(\d{3,})\b/', $partnerResponse, $priceMatches);
        if (!empty($priceMatches[1])) {
            $possiblePrices = array_filter($priceMatches[1], fn($price) => $price > 10000 && $price < 10000000);
            if (!empty($possiblePrices)) {
                $parsedData['price'] = (int) max($possiblePrices);
            }
        }

        // Extract production time
        if (preg_match('/(\d+)\s*(jam|hari)/i', $partnerResponse, $timeMatches)) {
            $value = (int) $timeMatches[1];
            $unit = strtolower($timeMatches[2]);
            
            if ($unit === 'hari') {
                $parsedData['production_hours'] = $value * 24;
            } else {
                $parsedData['production_hours'] = $value;
            }
        }

        return $parsedData;
    }

    public function generateOrderConfirmationMessage(array $orderData, array $customerData): string
    {
        return "Halo Bapak/Ibu {$customerData['name']},\n\n" .
               "Berikut detail pesanan Anda:\n\n" .
               "Nomor Pesanan: {$orderData['order_number']}\n" .
               "Tanggal: {$orderData['date']}\n" .
               "Total: Rp " . number_format($orderData['total'], 0, ',', '.') . "\n\n" .
               "Produk:\n{$orderData['product_list']}\n\n" .
               "Terima kasih telah memilih Floragate.";
    }

    public function getContextSummary(Conversation $conversation): string
    {
        $messages = $conversation->messages()
            ->orderBy('created_at', 'desc')
            ->limit($this->config['context_window'])
            ->get()
            ->reverse();

        $summary = "Konteks Percakapan:\n";
        
        foreach ($messages as $message) {
            $sender = match($message->sender_type) {
                'customer' => 'Pelanggan',
                'ai' => 'AI',
                'admin' => 'Admin',
                default => 'Sistem',
            };
            
            $summary .= "{$sender}: {$message->content}\n";
        }

        return $summary;
    }

    public function validateResponse(string $response): bool
    {
        // Check for empty response
        if (empty(trim($response))) {
            return false;
        }

        // Check for error messages from AI
        $errorPatterns = [
            '/sorry.*error/i',
            '/cannot.*process/i',
            '/error.*occurred/i',
            '/technical.*difficulty/i',
            '/failed.*generate/i',
        ];

        foreach ($errorPatterns as $pattern) {
            if (preg_match($pattern, $response)) {
                return false;
            }
        }

        // Check for appropriate length
        $responseLength = strlen($response);
        if ($responseLength < 10 || $responseLength > 2000) {
            return false;
        }

        // Check for inappropriate content
        $inappropriateKeywords = ['fuck', 'shit', 'asshole', 'idiot', 'stupid'];
        foreach ($inappropriateKeywords as $keyword) {
            if (stripos($response, $keyword) !== false) {
                return false;
            }
        }

        return true;
    }

    private function getConversationContext(Conversation $conversation): array
    {
        $context = $conversation->context_data ?? [];
        
        // Add recent messages
        $recentMessages = $conversation->messages()
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($message) {
                return [
                    'sender' => $message->sender_type->value,
                    'content' => $message->content,
                    'time' => $message->created_at->format('H:i'),
                ];
            })
            ->toArray();

        $context['recent_messages'] = $recentMessages;
        
        // Add customer information if available
        if ($conversation->customer) {
            $context['customer'] = [
                'name' => $conversation->customer->name,
                'location' => $conversation->customer->city,
            ];
        }

        return $context;
    }

    private function formatConversationHistory(Conversation $conversation): string
    {
        $messages = $conversation->messages()
            ->orderBy('created_at', 'desc')
            ->limit($this->config['context_window'])
            ->get()
            ->reverse();

        $history = '';
        foreach ($messages as $message) {
            $role = match($message->sender_type) {
                MessageSenderType::Customer => 'user',
                MessageSenderType::AI => 'assistant',
                default => 'system',
            };
            
            $history .= "{$role}: {$message->content}\n";
        }

        return $history;
    }

    private function buildPrompt(string $systemPrompt, string $conversationHistory, string $userMessage, array $context): string
    {
        $prompt = "{$systemPrompt}\n\n";
        
        if (!empty($conversationHistory)) {
            $prompt .= "Riwayat percakapan:\n{$conversationHistory}\n\n";
        }
        
        if (!empty($context)) {
            $prompt .= "Informasi tambahan:\n";
            if (isset($context['customer'])) {
                $prompt .= "- Nama pelanggan: {$context['customer']['name']}\n";
                $prompt .= "- Lokasi: {$context['customer']['location']}\n";
            }
            if (!empty($context['customer_occasion'])) {
                $prompt .= "- Acara/kebutuhan pelanggan: {$context['customer_occasion']}\n";
            }

            if (!empty($context['catalog_products'])) {
                $prompt .= "- Produk katalog yang cocok:\n";
                foreach ($context['catalog_products'] as $product) {
                    $category = $product['category']['name'] ?? 'Tanpa kategori';
                    $price = $this->formatCatalogPrice($product['catalog_price'] ?? null);
                    $prompt .= "  - {$product['name']} ({$product['code']}), kategori: {$category}, harga katalog: {$price}\n";
                    foreach ($product['active_offers'] ?? [] as $offer) {
                        $offerPrice = $this->formatCatalogPrice($offer['catalog_price'] ?? null);
                        $prompt .= "    Desain {$offer['design_name']} ({$offer['code']}), harga katalog: {$offerPrice}\n";
                    }
                }
                $prompt .= "Gunakan hanya produk dan penawaran di atas. Jangan menambah produk, harga, stok, area, atau konfirmasi mitra yang tidak tercantum. Harga katalog bukan konfirmasi harga final atau ketersediaan dari mitra.\n";
            }

            $prompt .= "\n";
        }
        
        $prompt .= "Pesan terbaru dari pelanggan: {$userMessage}\n\n";
        $prompt .= "Respon AI (gunakan bahasa Indonesia yang sopan dan profesional):";
        
        return $prompt;
    }

    /**
     * @param array<int, array<string, mixed>> $products
     * @return array<int, array<string, mixed>>
     */
    private function customerCatalogProducts(array $products): array
    {
        return array_map(static function (array $product): array {
            $offers = array_map(static fn (array $offer): array => [
                'code' => $offer['code'],
                'design_name' => $offer['design_name'],
                'catalog_price' => $offer['catalog_price'],
                'service_areas' => $offer['service_areas'],
                'service_area_unavailable' => $offer['service_area_unavailable'],
            ], $product['active_offers'] ?? []);

            return [
                'code' => $product['code'],
                'name' => $product['name'],
                'price' => $offers[0]['catalog_price'] ?? $product['catalog_price'] ?? null,
                'description' => $product['short_description'] ?? $product['description'] ?? null,
                'active_offers' => $offers,
            ];
        }, $products);
    }

    private function formatCatalogPrice(mixed $price): string
    {
        return $price === null
            ? 'belum tersedia'
            : 'Rp '.number_format((float) $price, 0, ',', '.');
    }

    private function callGeminiAPI(string $prompt): string
    {
        try {
            // Use mock response if no client is available (development/testing mode)
            if ($this->client === null) {
                Log::info('Using mock Gemini response (development mode)');
                return $this->getMockResponse($prompt);
            }
            
            // Note: This is a simplified version. Actual implementation may vary
            // based on the Google Cloud AI Platform PHP SDK
            
            Log::info('Gemini API called with prompt length: ' . strlen($prompt));
            
            // For now, we'll return a mock response since API setup requires actual credentials
            // In production, you would use the actual SDK call
            
            return $this->getMockResponse($prompt);
            
            // Actual implementation would look something like:
            /*
            $contents = [
                new Content([
                    'role' => 'user',
                    'parts' => [
                        new Part(['text' => $prompt]),
                    ],
                ]),
            ];
            
            $generationConfig = new GenerationConfig([
                'temperature' => $this->config['temperature'],
                'max_output_tokens' => $this->config['max_tokens'],
            ]);
            
            $safetySettings = [
                new SafetySetting([
                    'category' => HarmCategory::HARM_CATEGORY_HARASSMENT,
                    'threshold' => SafetySetting::HarmBlockThreshold::BLOCK_MEDIUM_AND_ABOVE,
                ]),
            ];
            
            $request = new GenerateContentRequest([
                'model' => $this->model,
                'contents' => $contents,
                'generation_config' => $generationConfig,
                'safety_settings' => $safetySettings,
            ]);
            
            $response = $this->client->generateContent($request);
            $responseText = $response->getCandidates()[0]->getContent()->getParts()[0]->getText();
            
            return $responseText;
            */
            
        } catch (Exception $e) {
            Log::error('Gemini API call failed: ' . $e->getMessage());
            // Fall back to mock response
            return $this->getMockResponse($prompt);
        }
    }

    private function getMockResponse(string $prompt): string
    {
        // Simple mock response based on prompt content
        $promptLower = strtolower($prompt);
        
        if (str_contains($promptLower, 'halo') || str_contains($promptLower, 'hai')) {
            return "Selamat datang di Floragate - The Gateway to Meaningful Moments. Terima kasih telah menghubungi kami. Ada yang dapat kami bantu hari ini?";
        }
        
        if (str_contains($promptLower, 'bunga papan') || str_contains($promptLower, 'katalog')) {
            return "Baik, saya akan menampilkan katalog bunga papan untuk Anda. Mohon menunggu sebentar.";
        }
        
        if (str_contains($promptLower, 'harga') || str_contains($promptLower, 'berapa')) {
            return "Untuk informasi harga yang akurat, saya perlu melakukan pengecekan terlebih dahulu kepada mitra florist kami. Bisa Anda beri tahu kode produk atau kategori yang Anda minati?";
        }
        
        if (str_contains($promptLower, 'stok') || str_contains($promptLower, 'tersedia')) {
            return "Baik, saya akan melakukan pengecekan ketersediaan produk terlebih dahulu kepada mitra florist kami. Mohon menunggu sebentar.";
        }
        
        return "Terima kasih telah menghubungi Floragate. Untuk membantu Anda dengan lebih baik, bisa Anda jelaskan apa yang Anda butuhkan? Apakah Anda ingin melihat katalog produk, menanyakan harga, atau melakukan pemesanan?";
    }

    private function cleanResponse(string $response): string
    {
        // Remove any markdown formatting
        $response = preg_replace('/\*\*(.*?)\*\*/', '$1', $response);
        $response = preg_replace('/\*(.*?)\*/', '$1', $response);
        $response = preg_replace('/`(.*?)`/', '$1', $response);
        
        // Trim whitespace
        $response = trim($response);
        
        // Ensure response ends with proper punctuation
        if (!preg_match('/[.!?]$/', $response)) {
            $response .= '.';
        }
        
        return $response;
    }

    private function createAiMessage(Conversation $conversation, string $content): Message
    {
        return Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'ai',
            'content' => $content,
            'message_type' => 'text',
            'delivery_status' => 'sent',
        ]);
    }

    public function __destruct()
    {
        if ($this->client !== null) {
            $this->client->close();
        }
    }
}