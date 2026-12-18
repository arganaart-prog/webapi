# API DOCUMENTATION - Floragate AI Platform

## Overview

Floragate AI Platform menyediakan berbagai API endpoint untuk mengintegrasikan dengan sistem eksternal. Dokumentasi ini mencakup endpoint untuk testing, integrasi AI, dan manajemen data.

---

## BASE URL
```
http://127.0.0.1:8000 (Development)
https://your-domain.com (Production)
```

---

## AI TESTING ENDPOINTS

### 1. Test Intent Classification
**GET/POST** `/api/ai-test/intent`

Mengklasifikasikan intent dari pesan pelanggan.

**Parameters:**
- `message` (query/body) - Pesan pelanggan untuk diklasifikasikan

**Example Request:**
```bash
GET /api/ai-test/intent?message=Halo%20saya%20mau%20lihat%20bunga%20papan
```

**Example Response:**
```json
{
  "success": true,
  "message": "Halo saya mau lihat bunga papan",
  "intent_classification": {
    "greeting": 1,
    "product_inquiry": 1,
    "catalog_request": 1
  },
  "entity_extraction": {
    "product_codes": [],
    "product_names": [],
    "categories": ["bunga papan"],
    "prices": [],
    "quantities": [],
    "locations": [],
    "dates": [],
    "times": []
  },
  "requires_human_escalation": false
}
```

### 2. Test Response Generation
**GET/POST** `/api/ai-test/response`

Menguji generasi respons AI berdasarkan pesan pelanggan.

**Parameters:**
- `message` (query/body) - Pesan pelanggan untuk direspons

**Example Request:**
```bash
POST /api/ai-test/response
Content-Type: application/json

{
  "message": "Bisa lihat katalog hand bouquet?"
}
```

**Example Response:**
```json
{
  "success": true,
  "customer_message": "Bisa lihat katalog hand bouquet?",
  "ai_response": "Baik, saya akan menampilkan katalog hand bouquet untuk Anda. Mohon menunggu sebentar.",
  "conversation_id": 1,
  "message_id": 2
}
```

### 3. Test Catalog Response
**GET/POST** `/api/ai-test/catalog`

Menguji generasi respons katalog produk.

**Parameters:**
- `category` (query/body) - Kategori produk

**Example Request:**
```bash
GET /api/ai-test/catalog?category=Bunga%20Papan
```

**Example Response:**
```json
{
  "success": true,
  "category": "Bunga Papan",
  "catalog_response": "Berikut produk dalam kategori Bunga Papan:\n\n1. Bunga Papan Wedding Premium\n   Kode: BP-001\n   Harga: Rp 1.500.000\n   Deskripsi: Bunga papan untuk pernikahan dengan desain premium\n\n2. Bunga Papan Duka Cita\n   Kode: BP-002\n   Harga: Rp 1.200.000\n   Deskripsi: Bunga papan untuk duka cita dengan desain elegan\n\nSilakan beri tahu kode produk yang Anda minati untuk pengecekan ketersediaan lebih lanjut."
}
```

### 4. Test Partner Response Parsing
**GET/POST** `/api/ai-test/partner-response`

Menguji parsing respons dari mitra florist.

**Parameters:**
- `response` (query/body) - Respons mentah dari mitra

**Example Request:**
```bash
POST /api/ai-test/partner-response
Content-Type: application/json

{
  "response": "TERSEDIA HARGA: 475000 ESTIMASI: 3 JAM"
}
```

**Example Response:**
```json
{
  "success": true,
  "partner_response": "TERSEDIA HARGA: 475000 ESTIMASI: 3 JAM",
  "parsed_data": {
    "availability": "available",
    "price": 475000,
    "production_hours": 3,
    "confidence": 0.8
  }
}
```

### 5. Get AI Settings
**GET** `/api/ai-test/settings`

Mendapatkan konfigurasi AI saat ini.

**Example Request:**
```bash
GET /api/ai-test/settings
```

**Example Response:**
```json
{
  "success": true,
  "settings": [
    {
      "id": 1,
      "personality_name": "Floragate Standard",
      "system_instructions": "Anda adalah Floragate AI, asisten virtual untuk Floragate - The Gateway to Meaningful Moments.",
      "model_name": "gemini-2.0-flash",
      "temperature": 0.7,
      "max_tokens": 1000,
      "context_window": 10,
      "is_active": true,
      "created_at": "2026-12-13T00:00:00.000000Z",
      "updated_at": "2026-12-13T00:00:00.000000Z"
    }
  ]
}
```

### 6. Test Complete Workflow
**GET** `/api/ai-test/workflow`

Menguji seluruh workflow AI dari klasifikasi intent hingga respons akhir.

**Example Request:**
```bash
GET /api/ai-test/workflow
```

**Example Response:**
```json
{
  "success": true,
  "tests": {
    "intent_classification": {
      "greeting": 1,
      "product_inquiry": 1,
      "catalog_request": 1
    },
    "entity_extraction": {
      "product_codes": ["BP-001"],
      "product_names": [],
      "categories": ["bunga papan"],
      "prices": [],
      "quantities": [],
      "locations": ["Malang"],
      "dates": [],
      "times": []
    },
    "response_generation": {
      "customer_message": "Bisa lihat katalog hand bouquet?",
      "ai_response": "Baik, saya akan menampilkan katalog hand bouquet untuk Anda. Mohon menunggu sebentar."
    },
    "catalog_response": "Berikut produk dalam kategori Hand Bouquet:\n\n1. Hand Bouquet Roses\n   Kode: HB-001\n   Harga: Rp 350.000\n   Deskripsi: Bouquet tangan dengan bunga mawar\n\n2. Hand Bouquet Lilies\n   Kode: HB-002\n   Harga: Rp 400.000\n   Deskripsi: Bouquet tangan dengan bunga lili\n\nSilakan beri tahu kode produk yang Anda minati untuk pengecekan ketersediaan lebih lanjut.",
    "partner_response_parsing": {
      "availability": "available",
      "price": 475000,
      "production_hours": 3,
      "confidence": 0.8
    },
    "order_confirmation": "Halo Bapak/Ibu Budi Santoso,\n\nBerikut detail pesanan Anda:\n\nNomor Pesanan: FG-20261213-0001\nTanggal: 13/12/2026\nTotal: Rp 1.500.000\n\nProduk:\n1. Bunga Papan Wedding Premium (BP-001) - Rp 1,500,000\n\nTerima kasih telah memilih Floragate."
  },
  "message": "All AI tests completed successfully"
}
```

---

## AI SERVICE INTERFACE

### `AIServiceInterface`

Interface utama untuk layanan AI Floragate.

**Methods:**

#### 1. `processCustomerMessage(Message $customerMessage, Conversation $conversation): Message`
Memproses pesan pelanggan dan menghasilkan respons AI.

#### 2. `generateResponse(Conversation $conversation, string $userMessage, array $context = []): string`
Menghasilkan respons AI berdasarkan konteks percakapan.

#### 3. `classifyIntent(string $message): array`
Mengklasifikasikan intent dari pesan.

#### 4. `extractEntities(string $message, array $availableProducts = []): array`
Mengekstrak entitas dari pesan (kode produk, lokasi, harga, dll).

#### 5. `requiresHumanEscalation(string $message, array $context = []): bool`
Menentukan apakah pesan memerlukan eskalasi ke manusia.

#### 6. `generateCatalogResponse(string $category, array $products): string`
Menghasilkan respons katalog produk.

#### 7. `generateStockInquiryMessage(array $productData, array $partnerData, array $customerData): string`
Menghasilkan pesan inquiry stok untuk mitra.

#### 8. `parsePartnerResponse(string $partnerResponse): array`
Memparsing respons dari mitra.

#### 9. `generateOrderConfirmationMessage(array $orderData, array $customerData): string`
Menghasilkan pesan konfirmasi pesanan.

#### 10. `getContextSummary(Conversation $conversation): string`
Mendapatkan ringkasan konteks percakapan.

#### 11. `validateResponse(string $response): bool`
Memvalidasi respons AI sebelum dikirim.

---

## CONFIGURATION

### Environment Variables

```env
# AI Configuration
GEMINI_API_KEY=your_gemini_api_key_here
GEMINI_MODEL=gemini-2.0-flash
GEMINI_VISION_MODEL=gemini-2.5-flash

# WhatsApp Configuration
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_BUSINESS_ACCOUNT_ID=
WHATSAPP_ACCESS_TOKEN=
WHATSAPP_APP_SECRET=
WHATSAPP_VERIFY_TOKEN=
WHATSAPP_API_VERSION=v27.0
WHATSAPP_REVIEW_NUMBER=
WHATSAPP_DELIVERY_QUOTE_TEMPLATE_ENABLED=true
WHATSAPP_DELIVERY_QUOTE_TEMPLATE_NAME=cek_ongkir_mitra
WHATSAPP_DELIVERY_QUOTE_TEMPLATE_LANGUAGE=id
WHATSAPP_STOCK_CHECK_TEMPLATE_ENABLED=true
WHATSAPP_STOCK_CHECK_TEMPLATE_NAME=cek_stok_produk_mitra
WHATSAPP_STOCK_CHECK_TEMPLATE_LANGUAGE=id
WHATSAPP_ADMIN_ESCALATION_TEMPLATE_ENABLED=true
WHATSAPP_ADMIN_ESCALATION_TEMPLATE_NAME=eskalasi_pertanyaan_admin
WHATSAPP_ADMIN_ESCALATION_TEMPLATE_LANGUAGE=id
WHATSAPP_CUSTOMER_REPLY_TEMPLATE_ENABLED=true
WHATSAPP_CUSTOMER_REPLY_TEMPLATE_NAME=info_balasan_floragate
WHATSAPP_CUSTOMER_REPLY_TEMPLATE_LANGUAGE=id

# Queue
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=210
```

Stock checks are sent to consenting active partners with the product's public
HTTPS catalog image and no product code. When the partner or admin has no open
24-hour WhatsApp service window, the corresponding enabled, approved template
is used; configure the matching `WHATSAPP_*_TEMPLATE_ENABLED` value as `true`.
The admin escalation template body uses customer name, customer phone, and
question/summary parameters. Admin replies sent to the official WhatsApp
business number should include the supplied `FGADM-{conversation_id}` reference;
that resumes the waiting conversation and relays the reply to its customer.
Admin escalation is sent to `WHATSAPP_ADMIN_PHONE` when set, otherwise to
`WHATSAPP_REVIEW_NUMBER`. Delayed customer jobs check the current conversation
status when they run and are marked processed without an AI reply while the
conversation is `waiting_partner` or `waiting_admin`.

## META WHATSAPP WEBHOOK

Register the Meta callback URL as `https://your-public-domain/api/webhook/whatsapp`.
The GET endpoint verifies Meta's `hub.mode`, `hub.verify_token`, and
`hub.challenge` parameters. The POST endpoint validates `X-Hub-Signature-256`,
stores each inbound `wamid` once, and queues message processing.

The queue worker must be running; the configured queue connection is `database`:

```bash
php artisan queue:work database --queue=default --tries=3 --timeout=180
```

Migrations `200005` (visual review state) and `200006` (delivery quotes) must
only be applied after verifying the effective DB host, database name, and account
are the development connection. They were not run as part of this implementation.
Do not run a migration against `floragate_ai`:

```bash
php artisan migrate:status --database=mysql
```

Manual WhatsApp Business App echoes are stored as admin messages and pause AI
responses for that customer for 30 minutes. Stock inquiries are sent only to
active partners who have enabled communication consent and have a published
offer serving the requested area. Replies must include the `FGSR-{id}` reference
to be matched safely when multiple inquiries are pending.

When a customer asks for delivery cost, the conversation must identify a product
and a destination area served by a published offer before a request is sent.
Only active, consenting partners are asked. They must reply with
`FGDQ-{id} ONGKIR: [nominal]`; the fee is relayed to the customer as an estimate,
not a confirmed order total. Ambiguous replies are not interpreted as a price.

Catalog images are sent only from public showcase files. Partner-reference
images remain private and are never attached to customer messages. For Meta to
fetch a showcase image, its public URL must be reachable over HTTPS; local
`localhost` URLs are not reachable from Meta.

Incoming customer images are temporarily downloaded for analysis and compared
against at most 16 published showcase images using `GEMINI_VISION_MODEL`. The
score is the simple average of estimated color, relative size, flower shape,
and layout similarity. It ignores board/lettering/background and is not proof
that two products are identical. A score of 75 or higher sends the public
showcase for that offer; a lower score, incomplete catalog, or analysis failure
routes the image to `WHATSAPP_REVIEW_NUMBER`. Configure that as an authorized
WhatsApp recipient before enabling image processing. The incoming media ID is
removed from the stored webhook payload after successful processing; the
original WhatsApp message and a manually forwarded review copy may still be
retained by WhatsApp and its configured backups.

The webhook never places an order automatically. A customer and admin must
confirm product specifications and the total cost before an order is sent to a
partner. Partner-reference images are reserved for that partner's approved
order coordination and are not sent to customers or used as public showcase.

### Service Provider

AI Service terdaftar melalui `AIServiceProvider`:
```php
// bootstrap/providers.php
App\Providers\AIServiceProvider::class,
```

Dapat diakses melalui:
```php
// Dependency Injection
use App\Services\AI\AIServiceInterface;

public function __construct(AIServiceInterface $aiService)
{
    $this->aiService = $aiService;
}

// atau menggunakan facade
$aiService = app('ai-service');
```

---

## TESTING

### Unit Tests
```bash
# Run all AI service tests
php artisan test --testsuite=Unit --filter=AIServiceTest

# Run specific test
php artisan test --filter=test_it_can_classify_intent
```

### Manual Testing
1. Start development server:
   ```bash
   php artisan serve --host=127.0.0.1 --port=8000
   ```

2. Test endpoints via browser atau curl:
   ```bash
   curl "http://127.0.0.1:8000/api/ai-test/intent?message=Halo%20ada%20bunga%20papan"
   ```

---

## ERROR HANDLING

### Common Error Responses

#### 400 Bad Request
```json
{
  "success": false,
  "error": "Message parameter is required"
}
```

#### 500 Internal Server Error
```json
{
  "success": false,
  "error": "Failed to initialize GeminiService: GEMINI_API_KEY is not configured"
}
```

### Logging
Semua error dicatat di:
- `storage/logs/laravel.log`
- Console output selama development

---

## INTENT CLASSIFICATION TYPES

### Supported Intents:
1. **greeting** - Sapaan (halo, hai, selamat pagi)
2. **product_inquiry** - Inquiry produk (bunga, produk, barang)
3. **price_inquiry** - Inquiry harga (berapa, harga, rupiah)
4. **stock_inquiry** - Inquiry stok (stok, tersedia, ada)
5. **catalog_request** - Permintaan katalog (katalog, lihat, tampilkan)
6. **order_request** - Permintaan pesanan (pesan, order, beli)
7. **delivery_inquiry** - Inquiry pengiriman (kirim, antar, delivery)
8. **complaint** - Komplain (komplain, kecewa, masalah)
9. **thank_you** - Ucapan terima kasih
10. **goodbye** - Ucapan selamat tinggal
11. **unknown** - Intent tidak diketahui

### Entity Extraction:
- **product_codes**: Kode produk (BP-001, HB-001)
- **product_names**: Nama produk
- **categories**: Kategori produk
- **prices**: Harga (angka > 10,000)
- **quantities**: Jumlah (angka ≤ 100)
- **locations**: Lokasi (kota di Indonesia)
- **dates**: Tanggal
- **times**: Waktu

---

## MOCK MODE

Ketika `GEMINI_API_KEY` tidak dikonfigurasi atau di environment testing, service akan berjalan dalam mode mock.

### Mock Responses:
- **Greeting**: "Selamat datang di Floragate - The Gateway to Meaningful Moments..."
- **Product Inquiry**: "Baik, saya akan menampilkan katalog..."
- **Price Inquiry**: "Untuk informasi harga yang akurat..."
- **Stock Inquiry**: "Baik, saya akan melakukan pengecekan..."
- **Default**: "Terima kasih telah menghubungi Floragate..."

---

## NEXT STEPS

1. **Integrasi WhatsApp**: Implementasi webhook dan pengiriman pesan
2. **Database Integration**: Koneksi AI service dengan database produk dan mitra
3. **Production Deployment**: Setup API key Gemini dan konfigurasi produksi
4. **Monitoring**: Implementasi logging dan monitoring AI responses
5. **Rate Limiting**: Proteksi endpoint dari abuse

---

## NOTES

- AI Service dirancang modular untuk memudahkan penggantian provider AI
- Semua komunikasi eksternal di-handle dengan error handling yang robust
- Mode mock memungkinkan development tanpa API key
- Unit tests memastikan fungsionalitas kritis tetap bekerja

---

*Last Updated: December 13, 2026*