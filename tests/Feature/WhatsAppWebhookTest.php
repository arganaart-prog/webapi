<?php

namespace Tests\Feature;

use App\Jobs\ProcessIncomingWhatsAppMessage;
use App\Models\Category;
use App\Models\CategoryCatalogImage;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\DeliveryQuote;
use App\Models\Message;
use App\Models\Partner;
use App\Models\PartnerProduct;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\StockRequest;
use App\Models\StockResponse;
use App\Models\WhatsAppWebhookEvent;
use App\Services\AI\AIServiceInterface;
use App\Services\AI\GeminiVisionComparisonService;
use App\Services\Catalog\ProductSearchService;
use App\Services\Location\OpenStreetMapLocationService;
use App\Services\WhatsApp\WhatsAppCloudApiService;
use App\Services\WhatsApp\WhatsAppPhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        config([
            'services.whatsapp.verify_token' => 'verify-test-token',
            'services.whatsapp.app_secret' => 'app-secret-test',
            'services.whatsapp.access_token' => 'access-token-test',
            'services.whatsapp.phone_number_id' => 'phone-number-id-test',
            'services.whatsapp.api_version' => 'v27.0',
            'services.whatsapp.review_number' => '+628158842097',
            'services.whatsapp.admin_phone' => '+6281234567899',
            'services.whatsapp.stock_check_template.enabled' => true,
            'services.whatsapp.stock_check_template.name' => 'cek_stok_produk_mitra',
            'services.whatsapp.stock_check_template.language' => 'id',
            'services.whatsapp.admin_escalation_template.enabled' => true,
            'services.whatsapp.admin_escalation_template.name' => 'eskalasi_pertanyaan_admin',
            'services.whatsapp.admin_escalation_template.language' => 'id',
            'services.whatsapp.customer_reply_template.enabled' => true,
            'services.whatsapp.customer_reply_template.name' => 'info_balasan_floragate',
            'services.whatsapp.customer_reply_template.language' => 'id',
            'services.gemini.api_key' => 'gemini-api-key-test',
            'services.gemini.model' => 'gemini-2.5-flash',
            'services.openstreetmap.nominatim_url' => 'https://nominatim.test/search',
            'services.openstreetmap.nominatim_reverse_url' => 'https://nominatim.test/reverse',
        ]);
    }

    public function test_webhook_verification_and_signed_delivery_are_idempotent(): void
    {
        $this->get('/api/webhook/whatsapp?hub_mode=subscribe&hub_verify_token=verify-test-token&hub_challenge=challenge-123')
            ->assertOk()
            ->assertSeeText('challenge-123');

        $body = json_encode([
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'contacts' => [['wa_id' => '6281234567890', 'profile' => ['name' => 'Test']]],
                        'messages' => [[
                            'from' => '6281234567890',
                            'id' => 'wamid.incoming-1',
                            'type' => 'text',
                            'text' => ['body' => 'Halo'],
                        ]],
                    ],
                ]],
            ]],
        ], JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $body, 'app-secret-test');
        Queue::fake();

        $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body)->assertOk();
        $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body)->assertOk();

        $this->assertDatabaseCount('whatsapp_webhook_events', 1);
        Queue::assertPushed(ProcessIncomingWhatsAppMessage::class, 1);
    }

    public function test_invalid_signature_is_rejected_without_storing_an_event(): void
    {
        $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid',
        ], '{"entry":[]}')->assertUnauthorized();

        $this->assertDatabaseCount('whatsapp_webhook_events', 0);
    }

    public function test_outgoing_whatsapp_delivery_status_is_logged(): void
    {
        Log::shouldReceive('log')
            ->once()
            ->with(
                'warning',
                'WhatsApp outgoing message status received.',
                \Mockery::on(fn (array $context): bool =>
                    $context['whatsapp_message_id'] === 'wamid.partner-request'
                    && $context['status'] === 'failed'
                    && $context['errors'][0]['code'] === 131047
                )
            );
        $body = json_encode([
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'statuses' => [[
                            'id' => 'wamid.partner-request',
                            'status' => 'failed',
                            'errors' => [['code' => 131047, 'title' => 'Delivery failed']],
                        ]],
                    ],
                ]],
            ]],
        ], JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $body, 'app-secret-test');

        $this->call('POST', '/api/webhook/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body)->assertOk();
    }

    public function test_admin_echo_is_saved_and_pauses_bot_for_two_minutes(): void
    {
        $customer = Customer::create([
            'name' => 'Pelanggan',
            'whatsapp_number' => '+6281234567890',
            'is_active' => true,
        ]);
        $conversation = $customer->conversations()->create([
            'status' => 'waiting_admin',
            'ai_enabled' => true,
        ]);
        $event = $this->createEvent('wamid.echo-1', 'smb_message_echoes', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Saya sedang membantu pelanggan ini.',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.echo-1', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $customer = Customer::where('whatsapp_number', '+6281234567890')->firstOrFail();
        $this->assertEqualsWithDelta(now()->addMinutes(2)->timestamp, $customer->bot_paused_until->timestamp, 2);
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'wamid.echo-1',
            'sender_type' => 'admin',
            'content' => 'Saya sedang membantu pelanggan ini.',
        ]);
        $this->assertSame('active', $conversation->fresh()->status->value);
        $this->assertSame('processed', $event->fresh()->status);
    }

    public function test_customer_message_uses_ai_workflow_and_sends_a_graph_api_reply(): void
    {
        $this->fakeGraphApi();
        $event = $this->createEvent('wamid.customer-1', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Halo',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.customer-1', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'wamid.customer-1',
            'sender_type' => 'customer',
        ]);
        $this->assertDatabaseHas('messages', [
            'sender_type' => 'ai',
            'delivery_status' => 'sent',
        ]);
        $this->assertSame('processed', $event->fresh()->status);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567890'
            && $request['type'] === 'text'
        );
    }

    public function test_delayed_customer_jobs_are_skipped_while_conversation_waits_for_partner_or_admin(): void
    {
        $this->fakeGraphApi();
        foreach (['waiting_partner', 'waiting_admin'] as $index => $status) {
            $phone = '+62812345678'.(90 + $index);
            $customer = Customer::create([
                'name' => 'Pelanggan',
                'whatsapp_number' => $phone,
                'is_active' => true,
            ]);
            $conversation = $customer->conversations()->create([
                'status' => $status,
                'ai_enabled' => true,
            ]);
            $event = $this->createEvent('wamid.delayed-'.$status, 'message', [
                'phone' => $phone,
                'contact_name' => 'Pelanggan',
                'body' => 'Tolong jelaskan layanan yang tersedia.',
                'message_type' => 'text',
                'message' => ['id' => 'wamid.delayed-'.$status, 'type' => 'text'],
            ]);

            $this->runJob($event);

            $this->assertSame('processed', $event->fresh()->status);
            $this->assertSame($status, $conversation->fresh()->status->value);
            $this->assertDatabaseHas('messages', [
                'whatsapp_message_id' => 'wamid.delayed-'.$status,
                'sender_type' => 'customer',
            ]);
            $this->assertDatabaseMissing('messages', [
                'conversation_id' => $conversation->id,
                'sender_type' => 'ai',
            ]);
        }

        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
        );
    }

    public function test_first_customer_greeting_is_reflected_in_the_reply(): void
    {
        $this->fakeGraphApi();
        $event = $this->createEvent('wamid.customer-good-evening', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Selamat malam',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.customer-good-evening', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $reply = Message::where('sender_type', 'ai')->firstOrFail();
        $this->assertStringStartsWith('Selamat malam', $reply->content);
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567890'
            && str_contains((string) $request['text']['body'], 'Selamat malam')
        );
    }

    public function test_unknown_question_escalates_once_holds_followups_and_admin_reply_resumes_conversation(): void
    {
        $this->fakeGraphApi();
        $event = $this->createEvent('wamid.admin-escalation-1', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Dewi',
            'body' => 'Bisakah Anda menjelaskan cara kerja panel surya untuk rumah?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.admin-escalation-1', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $conversation = Conversation::firstOrFail();
        $this->assertSame('waiting_admin', $conversation->status->value);
        $this->assertSame('processed', $event->fresh()->status);
        $this->assertNotNull($event->fresh()->admin_escalation_sent_at);
        $this->assertNull($event->fresh()->response_message_id);
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567899'
            && $request['type'] === 'template'
            && $request['template']['name'] === 'eskalasi_pertanyaan_admin'
            && $request['template']['language']['code'] === 'id'
            && array_column($request['template']['components'][0]['parameters'], 'text') === [
                'Dewi',
                '+6281234567890',
                "Bisakah Anda menjelaskan cara kerja panel surya untuk rumah?\n\nReferensi percakapan: FGADM-{$conversation->id}",
            ]
        );
        $event->forceFill(['status' => 'queued'])->save();
        $conversation->forceFill(['status' => 'active'])->save();
        $this->runJob($event);
        $this->assertSame(1, Http::recorded(
            fn (ClientRequest $request): bool =>
                $request['to'] === '6281234567899'
                && $request['type'] === 'template'
                && $request['template']['name'] === 'eskalasi_pertanyaan_admin'
        )->count());

        $followup = $this->createEvent('wamid.admin-escalation-followup', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Dewi',
            'body' => 'Ada kabar?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.admin-escalation-followup', 'type' => 'text'],
        ]);
        $this->runJob($followup);
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'wamid.admin-escalation-followup',
            'sender_type' => 'customer',
        ]);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567890'
            && str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
        );

        $adminReply = $this->createEvent('wamid.admin-reply-1', 'message', [
            'phone' => '+6281234567899',
            'contact_name' => 'Admin Floragate',
            'body' => "FGADM-{$conversation->id} Tim kami siap membantu dan akan menghubungi Anda.",
            'message_type' => 'text',
            'message' => ['id' => 'wamid.admin-reply-1', 'type' => 'text'],
        ]);
        $this->runJob($adminReply);

        $this->assertSame('active', $conversation->fresh()->status->value);
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'wamid.admin-reply-1',
            'sender_type' => 'admin',
        ]);
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567890'
            && $request['type'] === 'text'
            && $request['text']['body'] === 'Tim kami siap membantu dan akan menghubungi Anda.'
        );

        $secondQuestion = $this->createEvent('wamid.admin-escalation-2', 'message', [
            'phone' => '+6281234567888',
            'contact_name' => null,
            'body' => 'Can you help me choose a laptop?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.admin-escalation-2', 'type' => 'text'],
        ]);
        $this->runJob($secondQuestion);
        $this->assertSame(
            'waiting_admin',
            Customer::where('whatsapp_number', '+6281234567888')->firstOrFail()
                ->conversations()->latest('id')->firstOrFail()->status->value
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567899'
            && $request['type'] === 'text'
            && str_contains((string) $request['text']['body'], 'Nama pelanggan: Pelanggan Baru')
            && str_contains((string) $request['text']['body'], 'Can you help me choose a laptop?')
        );
    }

    public function test_unmatched_stock_product_is_escalated_without_an_ai_customer_reply(): void
    {
        $this->fakeGraphApi();
        $event = $this->createEvent('wamid.stock-not-found', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Apakah stok FG-NONCATALOG-404 tersedia?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.stock-not-found', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $conversation = Conversation::firstOrFail();
        $this->assertSame('waiting_admin', $conversation->status->value);
        $this->assertSame('processed', $event->fresh()->status);
        $this->assertDatabaseMissing('messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'ai',
        ]);
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567899'
            && $request['type'] === 'template'
            && $request['template']['name'] === 'eskalasi_pertanyaan_admin'
            && str_contains(
                (string) $request['template']['components'][0]['parameters'][2]['text'],
                'FG-NONCATALOG-404'
            )
        );
    }

    public function test_stock_inquiry_creates_requests_only_for_consenting_active_offers_and_parses_reply(): void
    {
        config([
            'app.url' => 'https://floragate.test',
            'filesystems.disks.public.url' => 'https://floragate.test/storage',
        ]);
        Storage::fake('public');
        config(['filesystems.disks.public.url' => 'https://floragate.test/storage']);
        Storage::disk('public')->put('catalog/bunga-papan.jpg', $this->makeJpeg());
        $this->fakeGraphApi();
        $category = Category::factory()->create(['name' => 'Bunga Papan']);
        $product = Product::factory()->for($category)->create([
            'code' => 'FG-BP-001',
            'name' => 'Bunga Papan Wedding',
            'keywords' => ['wedding'],
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        $this->createPublishedPartnerOffer($product, '+6281234567892', false, 'Partner Tanpa Izin');
        ProductImage::create([
            'product_id' => $product->id,
            'image_path' => 'catalog/bunga-papan.jpg',
            'disk' => 'public',
            'image_type' => 'catalog',
            'is_primary' => true,
            'is_current' => true,
        ]);
        $this->assertTrue(Storage::disk('public')->exists('catalog/bunga-papan.jpg'));

        $event = $this->createEvent('wamid.stock-1', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Apakah stok BP-001 tersedia di Bandung?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.stock-1', 'type' => 'text'],
        ]);
        $this->runJob($event);

        $stockRequest = StockRequest::firstOrFail();
        $this->assertSame($partner->id, $stockRequest->partner_id);
        $this->assertSame('sent_to_partner', $stockRequest->status->value);
        $this->assertSame('waiting_partner', $stockRequest->conversation->fresh()->status->value);
        $this->assertDatabaseCount('stock_requests', 1);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567890'
        );
        $this->assertDatabaseMissing('messages', [
            'conversation_id' => $stockRequest->conversation_id,
            'sender_type' => 'ai',
        ]);
        $customerMessage = Message::where('whatsapp_message_id', 'wamid.stock-1')->firstOrFail();
        $customerMessage->forceFill([
            'created_at' => now()->subHours(25),
            'updated_at' => now()->subHours(25),
        ])->save();
        $customerMessage->refresh();
        $this->assertTrue($customerMessage->created_at->lt(now()->subHours(24)));

        $partnerEvent = $this->createEvent('wamid.partner-1', 'message', [
            'phone' => $partner->whatsapp_number,
            'contact_name' => $partner->business_name,
            'body' => 'Bunga Papan Wedding tidak tersedia, bunga merah belum ada; boleh diganti warna putih.',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.partner-1', 'type' => 'text'],
        ]);
        $this->runJob($partnerEvent);

        $response = StockResponse::firstOrFail();
        $this->assertSame('not_available', $response->availability->value);
        $this->assertSame('partner_responded', $stockRequest->fresh()->status->value);
        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'wamid.partner-1',
            'sender_type' => 'partner',
        ]);
        $customerReply = Message::where('conversation_id', $stockRequest->conversation_id)
            ->where('sender_type', 'ai')
            ->firstOrFail();
        $this->assertSame('sent', $customerReply->delivery_status->value);
        $this->assertStringContainsString('Bunga Papan Wedding', $customerReply->content);
        $this->assertStringContainsString('tidak tersedia', $customerReply->content);
        $this->assertStringContainsString('bunga merah belum ada', $customerReply->content);
        $this->assertSame('active', $stockRequest->conversation->fresh()->status->value);
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567891'
            && $request['type'] === 'template'
            && $request['template']['name'] === 'cek_stok_produk_mitra'
            && $request['template']['language']['code'] === 'id'
            && $request['template']['components'][0]['type'] === 'header'
            && $request['template']['components'][0]['parameters'][0]['image']['link'] === 'https://floragate.test/storage/catalog/bunga-papan.jpg'
            && $request['template']['components'][1]['type'] === 'body'
            && $request['template']['components'][1]['parameters'][0]['text'] === 'Bunga Papan Wedding'
            && !str_contains(json_encode($request->data()), 'FG-BP-001')
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567890'
            && $request['type'] === 'template'
            && $request['template']['name'] === 'info_balasan_floragate'
            && str_contains(
                (string) $request['template']['components'][0]['parameters'][0]['text'],
                'tidak tersedia'
            )
        );
    }

    public function test_partner_stock_check_uses_image_caption_within_open_service_window(): void
    {
        config([
            'app.url' => 'https://floragate.test',
            'filesystems.disks.public.url' => 'https://floragate.test/storage',
        ]);
        Storage::fake('public');
        config(['filesystems.disks.public.url' => 'https://floragate.test/storage']);
        Storage::disk('public')->put('catalog/bunga-papan-open.jpg', $this->makeJpeg());
        $this->fakeGraphApi();
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-OPEN',
            'name' => 'Bunga Papan Wedding',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        ProductImage::create([
            'product_id' => $product->id,
            'image_path' => 'catalog/bunga-papan-open.jpg',
            'disk' => 'public',
            'image_type' => 'catalog',
            'is_primary' => true,
            'is_current' => true,
        ]);
        $this->assertTrue(Storage::disk('public')->exists('catalog/bunga-papan-open.jpg'));
        $this->assertSame(
            1,
            count(app(ProductSearchService::class)->searchForAI(['product_name' => 'Bunga Papan Wedding']))
        );
        $customer = Customer::create([
            'name' => 'Pelanggan',
            'whatsapp_number' => '+6281234567890',
            'is_active' => true,
        ]);
        $conversation = $customer->conversations()->create([
            'status' => 'active',
            'ai_enabled' => true,
        ]);
        $this->createEvent('wamid.partner-window-open', 'message', [
            'phone' => $partner->whatsapp_number,
            'contact_name' => $partner->business_name,
            'body' => 'Siap menerima pertanyaan.',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.partner-window-open', 'type' => 'text'],
        ]);
        $event = $this->createEvent('wamid.stock-open-window', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Stok Bunga Papan Wedding ada?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.stock-open-window', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $this->assertSame('waiting_partner', $conversation->fresh()->status->value);
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567891'
            && $request['type'] === 'image'
            && $request['image']['link'] === 'https://floragate.test/storage/catalog/bunga-papan-open.jpg'
            && str_contains((string) $request['image']['caption'], 'Bunga Papan Wedding')
            && str_contains((string) $request['image']['caption'], 'silakan langsung sertakan di balasan ya')
            && !str_contains((string) $request['image']['caption'], 'FG-BP-OPEN')
        );
    }

    public function test_stock_inquiry_without_area_still_checks_catalog_product_with_partner(): void
    {
        config([
            'app.url' => 'https://floragate.test',
            'filesystems.disks.public.url' => 'https://floragate.test/storage',
        ]);
        Storage::fake('public');
        config(['filesystems.disks.public.url' => 'https://floragate.test/storage']);
        Storage::disk('public')->put('catalog/bunga-papan.jpg', $this->makeJpeg());
        $this->fakeGraphApi();
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-001',
            'name' => 'Bunga Papan Wedding',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        ProductImage::create([
            'product_id' => $product->id,
            'image_path' => 'catalog/bunga-papan.jpg',
            'disk' => 'public',
            'image_type' => 'catalog',
            'is_primary' => true,
            'is_current' => true,
        ]);
        $event = $this->createEvent('wamid.stock-no-area', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Apakah stok FG-BP-001 tersedia?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.stock-no-area', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $this->assertNull($event->fresh()->response_message_id);
        $request = StockRequest::firstOrFail();
        $this->assertSame($partner->id, $request->partner_id);
        $this->assertSame('waiting_partner', $request->conversation->fresh()->status->value);
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567891'
            && $request['type'] === 'template'
            && $request['template']['name'] === 'cek_stok_produk_mitra'
        );
    }

    public function test_catalog_image_reply_uses_public_showcase_and_never_private_reference(): void
    {
        $this->fakeGraphApi();
        $category = Category::factory()->create(['name' => 'Bunga Papan']);
        $product = Product::factory()->for($category)->create([
            'code' => 'FG-BP-002',
            'name' => 'Bunga Papan Elegan',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);

        $event = $this->createEvent('wamid.catalog-1', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Tolong lihat gambar FG-BP-002',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.catalog-1', 'type' => 'text'],
        ]);
        $this->runJob($event);

        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['type'] === 'image'
            && str_contains((string) $request['image']['link'], 'showcase-public.jpg')
            && !str_contains((string) $request['image']['link'], 'reference-private.jpg')
        );
        $imageMessage = Message::where('message_type', 'image')->firstOrFail();
        $this->assertSame(Conversation::firstOrFail()->id, $imageMessage->conversation_id);
        $this->assertStringContainsString('showcase-public.jpg', $imageMessage->media_url);
        $this->assertStringNotContainsString('reference-private.jpg', $imageMessage->media_url);
    }

    public function test_customer_image_at_threshold_is_kept_internal_and_not_sent_as_match_details(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $customerImage = $this->makeJpeg();
        Storage::disk('public')->put('offers/showcase-public.jpg', $customerImage);
        Storage::disk('local')->put('offers/reference-private.jpg', 'private-partner-image');
        $category = Category::factory()->create(['name' => 'Bunga Papan']);
        $product = Product::factory()->for($category)->create([
            'code' => 'FG-BP-VISUAL',
            'name' => 'Bunga Papan Wedding',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        $this->fakeIncomingImageGraph($customerImage, [
            'offer_id' => PartnerProduct::firstOrFail()->id,
            'color' => 75,
            'size' => 75,
            'flower_shape' => 75,
            'layout' => 75,
        ]);
        $event = $this->createImageEvent('wamid.visual-match-1');

        $this->runJob($event);

        $this->assertSame('processed', $event->fresh()->status);
        $this->assertSame(75, $event->fresh()->visual_match_data['score']);
        $this->assertNotNull($event->fresh()->visual_review_sent_at);
        $customerReply = Message::findOrFail($event->fresh()->response_message_id);
        $this->assertStringNotContainsString('Rp 450.000', $customerReply->content);
        $this->assertStringNotContainsString('kemiripan visual', $customerReply->content);
        $this->assertStringContainsString('Gambar Anda sudah kami terima', $customerReply->content);
        $this->assertStringNotContainsString('showcase-public.jpg', $customerReply->content);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567890'
            && $request['type'] === 'image'
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), 'generativelanguage.googleapis.com')
            && count(array_filter(
                array_column($request->data()['contents'][0]['parts'] ?? [], 'inlineData'),
                fn (array $imageData): bool => isset($imageData['data'])
            )) === 2
            && !in_array(
                base64_encode('private-partner-image'),
                array_column(
                    array_filter(
                        array_column($request->data()['contents'][0]['parts'] ?? [], 'inlineData'),
                        fn (array $imageData): bool => isset($imageData['data'])
                    ),
                    'data'
                ),
                true
            )
        );
        $this->assertSame(['id' => 'wamid.visual-match-1', 'type' => 'image'], $event->fresh()->payload['message']);
        $this->assertSame($partner->id, PartnerProduct::firstOrFail()->partner_id);
        $requestCount = Http::recorded()->count();
        $this->runJob($event->fresh());
        $this->assertSame($requestCount, Http::recorded()->count());
    }

    public function test_customer_image_below_threshold_is_escalated_to_admin_not_to_a_partner(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $customerImage = $this->makeJpeg();
        Storage::disk('public')->put('offers/showcase-public.jpg', $customerImage);
        Storage::disk('local')->put('offers/reference-private.jpg', 'private-partner-image');
        $category = Category::factory()->create(['name' => 'Bunga Papan']);
        $product = Product::factory()->for($category)->create([
            'code' => 'FG-BP-LOW',
            'name' => 'Bunga Papan Mawar',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        $this->fakeIncomingImageGraph($customerImage, [
            'offer_id' => PartnerProduct::firstOrFail()->id,
            'color' => 60,
            'size' => 60,
            'flower_shape' => 60,
            'layout' => 60,
        ]);
        $event = $this->createImageEvent('wamid.visual-review-1');

        $this->runJob($event);

        $this->assertSame('processed', $event->fresh()->status);
        $this->assertSame(60, $event->fresh()->visual_match_data['score']);
        $this->assertNull($event->fresh()->visual_review_sent_at);
        $this->assertNotNull($event->fresh()->admin_escalation_sent_at);
        $this->assertSame('waiting_admin', Conversation::firstOrFail()->status->value);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567899'
            && $request['type'] === 'image'
            && isset($request['image']['id'])
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567891'
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567899'
            && $request['type'] === 'template'
            && $request['template']['name'] === 'eskalasi_pertanyaan_admin'
            && count($request['template']['components'][0]['parameters']) === 3
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567890'
            && $request['type'] === 'image'
        );
        $this->assertSame($partner->id, PartnerProduct::firstOrFail()->partner_id);
    }

    public function test_registered_partner_cannot_be_used_as_the_admin_escalation_recipient(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $customerImage = $this->makeJpeg();
        Storage::disk('public')->put('offers/showcase-public.jpg', $customerImage);
        $product = Product::factory()->for(Category::factory())->create();
        $partner = $this->createPublishedPartnerOffer($product, '+628158842097', true);
        config(['services.whatsapp.admin_phone' => $partner->whatsapp_number]);
        $this->fakeIncomingImageGraph($customerImage, [
            'offer_id' => PartnerProduct::firstOrFail()->id,
            'color' => 60,
            'size' => 60,
            'flower_shape' => 60,
            'layout' => 60,
        ]);
        $event = $this->createImageEvent('wamid.visual-review-partner-guard');

        try {
            $this->runJob($event);
            $this->fail('A registered partner must not receive admin escalation messages.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('registered partner number', $exception->getMessage());
        }

        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '628158842097'
        );
    }

    public function test_customer_is_asked_occasion_before_browsing_without_stating_the_need(): void
    {
        $this->fakeGraphApi();
        $event = $this->createEvent('wamid.occasion-question-1', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Saya mau lihat katalog bunga papan',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.occasion-question-1', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $this->assertDatabaseHas('messages', [
            'whatsapp_message_id' => 'wamid.outgoing-1',
            'sender_type' => 'ai',
        ]);
        $this->assertStringContainsString('acara apa', (string) Message::where('sender_type', 'ai')->firstOrFail()->content);
        $this->assertDatabaseMissing('messages', ['message_type' => 'image']);
    }

    public function test_customer_occasion_context_completes_pending_catalog_request(): void
    {
        Storage::fake('public');
        $this->fakeGraphApi();
        $category = Category::factory()->create(['name' => 'Bunga Papan']);
        $occasionCategory = Category::factory()->create(['name' => 'Bunga Papan Duka Cita']);
        foreach (['catalog-1.jpg', 'catalog-2.jpg'] as $index => $path) {
            Storage::disk('public')->put('categories/'.$path, $this->makeJpeg());
            CategoryCatalogImage::create([
                'category_id' => $occasionCategory->id,
                'image_path' => 'categories/'.$path,
                'disk' => 'public',
                'sort_order' => $index,
            ]);
        }
        $product = Product::factory()->for($category)->create([
            'code' => 'FG-BP-DUKA-001',
            'name' => 'Bunga Papan Duka Cita',
        ]);
        $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        $catalogEvent = $this->createEvent('wamid.occasion-catalog-1', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Saya mau lihat katalog bunga papan',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.occasion-catalog-1', 'type' => 'text'],
        ]);
        $this->runJob($catalogEvent);

        $this->assertTrue(Conversation::firstOrFail()->context_data['pending_catalog_request']);
        $conversation = Conversation::firstOrFail();
        $conversation->forceFill([
            'context_data' => array_merge($conversation->context_data ?? [], [
                'preferred_category' => 'Bunga Papan',
            ]),
        ])->save();
        $occasionEvent = $this->createEvent('wamid.occasion-answer-1', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Untuk duka cita',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.occasion-answer-1', 'type' => 'text'],
        ]);

        $this->runJob($occasionEvent);

        $context = Conversation::firstOrFail()->context_data;
        $this->assertSame('duka cita', $context['customer_occasion']);
        $this->assertArrayNotHasKey('pending_catalog_request', $context);
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['type'] === 'image'
            && str_contains((string) $request['image']['link'], 'catalog-1.jpg')
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['type'] === 'image'
            && str_contains((string) $request['image']['link'], 'catalog-2.jpg')
        );
    }

    public function test_explicit_deal_sends_private_partner_reference_only_to_consenting_partner(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('local')->put('offers/reference-private.jpg', $this->makeJpeg());
        $this->fakeGraphApi();

        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-DEAL',
            'name' => 'Bunga Papan Wedding',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);

        $selectionEvent = $this->createEvent('wamid.deal-selection', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Saya tertarik dengan FG-BP-DEAL',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.deal-selection', 'type' => 'text'],
        ]);
        $this->runJob($selectionEvent);

        $dealEvent = $this->createEvent('wamid.deal-confirmation', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Deal, saya pesan desain ini',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.deal-confirmation', 'type' => 'text'],
        ]);
        $this->runJob($dealEvent);

        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/media')
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567891'
            && $request['type'] === 'image'
            && str_contains((string) $request['image']['caption'], 'Nomor pelanggan')
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567890'
            && $request['type'] === 'image'
        );
    }

    public function test_delivery_quote_is_requested_and_partner_reply_is_relayed_without_partner_identity(): void
    {
        $this->fakeGraphApi();
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-SHIP-001',
            'name' => 'Bunga Papan Wedding',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true, 'Florist Rahasia');
        $selectionEvent = $this->createEvent('wamid.delivery-product-selection', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Saya tertarik dengan FG-BP-SHIP-001',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-product-selection', 'type' => 'text'],
        ]);
        $this->runJob($selectionEvent);
        $customerEvent = $this->createEvent('wamid.delivery-request-1', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Berapa ongkitr ke Bandung?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-request-1', 'type' => 'text'],
        ]);

        $this->runJob($customerEvent);

        $quote = DeliveryQuote::firstOrFail();
        $this->assertSame('requested', $quote->status);
        $this->assertSame('Bandung', $quote->service_area);
        $this->assertNull($customerEvent->fresh()->response_message_id);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567890'
            && $request['type'] === 'text'
            && str_contains((string) $request['text']['body'], 'sedang meminta estimasi ongkos kirim')
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567891'
            && $request['type'] === 'text'
            && str_contains((string) $request['text']['body'], 'FGDQ-'.$quote->id)
        );

        $partnerEvent = $this->createEvent('wamid.delivery-response-1', 'message', [
            'phone' => $partner->whatsapp_number,
            'contact_name' => $partner->business_name,
            'body' => 'FGDQ-'.$quote->id.' ONGKIR: 25rb',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-response-1', 'type' => 'text'],
        ]);
        $this->runJob($partnerEvent);

        $this->assertSame('needs_clarification', $quote->fresh()->status);
        $this->assertDatabaseMissing('messages', [
            'conversation_id' => $quote->conversation_id,
            'content' => 'Estimasi ongkos kirim ke Bandung adalah Rp 25 berdasarkan informasi mitra.',
        ]);

        $validPartnerEvent = $this->createEvent('wamid.delivery-response-2', 'message', [
            'phone' => $partner->whatsapp_number,
            'contact_name' => $partner->business_name,
            'body' => 'FGDQ-'.$quote->id.' ONGKIR: 25000',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-response-2', 'type' => 'text'],
        ]);
        $this->runJob($validPartnerEvent);

        $this->assertSame('responded', $quote->fresh()->status);
        $this->assertSame('25000.00', $quote->fresh()->quoted_fee);
        $reply = Message::where('content', 'like', '%Rp 25.000%')->firstOrFail();
        $this->assertStringContainsString('Rp 25.000', $reply->content);
        $this->assertStringNotContainsString('Florist Rahasia', $reply->content);
        Http::assertSent(fn (ClientRequest $request): bool =>
            $request['to'] === '6281234567890'
            && $request['type'] === 'text'
            && str_contains((string) $request['text']['body'], 'Rp 25.000')
        );
    }

    public function test_delivery_quote_uses_configured_template_and_matches_unreferenced_partner_reply(): void
    {
        config([
            'services.whatsapp.delivery_quote_template.enabled' => true,
            'services.whatsapp.delivery_quote_template.name' => 'cek_ongkir_mitra',
            'services.whatsapp.delivery_quote_template.language' => 'id',
        ]);
        $this->fakeGraphApi([[
            'name' => 'Universitas Brawijaya',
            'display_name' => 'Universitas Brawijaya, Lowokwaru, Kota Malang, Jawa Timur, Indonesia',
            'lat' => '-7.9525',
            'lon' => '112.6145',
            'address' => ['city' => 'Malang', 'state' => 'Jawa Timur'],
        ]]);
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-TEMPLATE-001',
            'name' => 'Bunga Papan',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        $partner->forceFill(['service_areas' => ['Malang']])->save();
        PartnerProduct::firstOrFail()->forceFill(['service_areas' => ['Malang']])->save();
        $requestEvent = $this->createEvent('wamid.delivery-template-request', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Ongkir ke Universitas Brawijaya berapa?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-template-request', 'type' => 'text'],
        ]);

        $this->runJob($requestEvent);

        $quote = DeliveryQuote::where('whatsapp_webhook_event_id', $requestEvent->id)->firstOrFail();
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567891'
            && $request['type'] === 'template'
            && $request['template']['name'] === 'cek_ongkir_mitra'
            && $request['template']['language']['code'] === 'id'
            && $request['template']['components'][0]['type'] === 'body'
            && $request['template']['components'][0]['parameters'][0]['text'] === 'Malang'
            && $request['template']['components'][0]['parameters'][1]['text'] === 'Universitas Brawijaya'
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567891'
            && $request['type'] === 'text'
        );

        $partnerEvent = $this->createEvent('wamid.delivery-template-response', 'message', [
            'phone' => $partner->whatsapp_number,
            'contact_name' => $partner->business_name,
            'body' => 'Rp 25.000',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-template-response', 'type' => 'text'],
        ]);
        $this->runJob($partnerEvent);

        $this->assertSame('responded', $quote->fresh()->status);
        $this->assertSame('25000.00', $quote->fresh()->quoted_fee);
    }

    public function test_delivery_inquiry_without_destination_asks_customer_for_the_city(): void
    {
        $this->fakeGraphApi();
        $event = $this->createEvent('wamid.delivery-no-area', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Berapa ongkitr?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-no-area', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $clarification = $event->fresh()->responseMessage;
        $this->assertStringContainsString('kota atau kecamatan', (string) $clarification?->content);
        $this->assertDatabaseCount('delivery_quotes', 0);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567890'
            && $request['type'] === 'text'
        );
    }

    public function test_city_only_destination_routes_directly_when_matching_offer_uses_city_prefix(): void
    {
        $this->fakeGraphApi();
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-CITY-001',
            'name' => 'Bunga Papan',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        $partner->forceFill(['service_areas' => ['Kota Malang']])->save();
        PartnerProduct::firstOrFail()->forceFill(['service_areas' => ['Kota Malang']])->save();
        $event = $this->createEvent('wamid.delivery-city-only-malang', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Ongkir ke Malang berapa?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-city-only-malang', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $quote = DeliveryQuote::where('whatsapp_webhook_event_id', $event->id)->firstOrFail();
        $this->assertSame('Kota Malang', $quote->service_area);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), 'nominatim.test/search')
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567891'
            && str_contains((string) $request['text']['body'], 'FGDQ-'.$quote->id)
        );
    }

    public function test_openstreetmap_landmark_resolves_to_service_area_without_preconfirmation(): void
    {
        $this->fakeGraphApi([[
            'name' => 'Universitas Brawijaya',
            'display_name' => 'Universitas Brawijaya, Lowokwaru, Kota Malang, Jawa Timur, Indonesia',
            'lat' => '-7.9525',
            'lon' => '112.6145',
            'address' => ['city' => 'Malang', 'state' => 'Jawa Timur'],
        ]]);
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-UB-001',
            'name' => 'Bunga Papan',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        $partner->forceFill(['service_areas' => ['Malang']])->save();
        PartnerProduct::firstOrFail()->forceFill(['service_areas' => ['Malang']])->save();
        $event = $this->createEvent('wamid.delivery-universitas-brawijaya', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Tolong cek ongkir ke Universitas Brawijaya.',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-universitas-brawijaya', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $quote = DeliveryQuote::where('whatsapp_webhook_event_id', $event->id)->firstOrFail();
        $this->assertSame('Malang', $quote->service_area);
        $this->assertNull($event->fresh()->response_message_id);
        $this->assertSame(
            'Universitas Brawijaya, Lowokwaru, Kota Malang, Jawa Timur, Indonesia',
            $quote->destination_address
        );
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567891'
            && str_contains((string) $request['text']['body'], 'FGDQ-'.$quote->id)
            && str_contains((string) $request['text']['body'], 'Lowokwaru, Kota Malang')
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567890'
        );
    }

    public function test_its_is_resolved_to_surabaya_and_quote_reply_confirms_the_place(): void
    {
        $this->fakeGraphApi([[
            'name' => 'Institut Teknologi Sepuluh Nopember',
            'display_name' => 'Institut Teknologi Sepuluh Nopember, Sukolilo, Kota Surabaya, Jawa Timur, Indonesia',
            'lat' => '-7.2822',
            'lon' => '112.7955',
            'address' => ['city' => 'Surabaya', 'state' => 'Jawa Timur'],
        ]]);
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-ITS-001',
            'name' => 'Bunga Papan',
        ]);
        $surabayaPartner = $this->createPublishedPartnerOffer($product, '+6281234567891', true, 'Mitra Surabaya');
        $surabayaPartner->forceFill(['service_areas' => ['Surabaya']])->save();
        $surabayaOffer = PartnerProduct::where('partner_id', $surabayaPartner->id)->firstOrFail();
        $surabayaOffer->forceFill(['service_areas' => ['Surabaya']])->save();
        $malangPartner = $this->createPublishedPartnerOffer($product, '+6281234567892', true, 'Mitra Malang');
        $malangPartner->forceFill(['service_areas' => ['Malang']])->save();
        PartnerProduct::where('partner_id', $malangPartner->id)->firstOrFail()
            ->forceFill(['service_areas' => ['Malang']])->save();

        $customerEvent = $this->createEvent('wamid.delivery-its', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Berapa ongkir ITS?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-its', 'type' => 'text'],
        ]);
        $this->runJob($customerEvent);

        $quote = DeliveryQuote::where('whatsapp_webhook_event_id', $customerEvent->id)->firstOrFail();
        $this->assertSame('Surabaya', $quote->service_area);
        $this->assertSame('Institut Teknologi Sepuluh Nopember (ITS)', $quote->destination_name);
        $this->assertNotNull($quote->location_source_url);
        Http::assertSent(function (ClientRequest $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_contains($request->url(), 'nominatim.test/search')
                && ($query['q'] ?? null) === 'Institut Teknologi Sepuluh Nopember, Indonesia';
        });
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567891'
            && str_contains((string) $request['text']['body'], 'FGDQ-'.$quote->id)
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567892'
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567890'
        );

        $partnerEvent = $this->createEvent('wamid.delivery-its-response', 'message', [
            'phone' => '+6281234567891',
            'contact_name' => 'Mitra Surabaya',
            'body' => 'FGDQ-'.$quote->id.' ONGKIR: 25000',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-its-response', 'type' => 'text'],
        ]);
        $this->runJob($partnerEvent);

        $estimate = $partnerEvent->fresh()->responseMessage;
        $this->assertStringContainsString('Institut Teknologi Sepuluh Nopember (ITS)', (string) $estimate?->content);
        $this->assertStringContainsString('Surabaya', (string) $estimate?->content);
        $this->assertStringContainsString('Rp 25.000', (string) $estimate?->content);
        $this->assertStringContainsString('Apakah', (string) $estimate?->content);
        $this->assertStringContainsString('?', (string) $estimate?->content);
        $this->assertStringContainsString('OpenStreetMap contributors', (string) $estimate?->content);

        $confirmationEvent = $this->createEvent('wamid.delivery-its-confirmed', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Ya, benar',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-its-confirmed', 'type' => 'text'],
        ]);
        $this->runJob($confirmationEvent);

        $confirmation = $confirmationEvent->fresh()->responseMessage;
        $this->assertStringContainsString('Baik, estimasi ongkos kirim', (string) $confirmation?->content);
        $this->assertStringContainsString('Rp 25.000', (string) $confirmation?->content);
        $this->assertArrayNotHasKey(
            'pending_delivery_quote_confirmation',
            $quote->conversation->fresh()->context_data ?? []
        );
    }

    public function test_unserved_resolved_city_is_escalated_to_the_configured_review_number(): void
    {
        $this->fakeGraphApi([[
            'name' => 'Pasuruan',
            'display_name' => 'Pasuruan, Jawa Timur, Indonesia',
            'lat' => '-7.6453',
            'lon' => '112.9075',
            'address' => ['city' => 'Pasuruan', 'state' => 'Jawa Timur'],
        ]]);
        $event = $this->createEvent('wamid.delivery-unserved-pasuruan', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Bisa kirim ke Pasuruan? Berapa ongkirnya?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-unserved-pasuruan', 'type' => 'text'],
        ]);

        $this->runJob($event);

        $this->assertDatabaseCount('delivery_quotes', 0);
        $this->assertNotNull($event->fresh()->delivery_escalation_sent_at);
        $this->assertNotNull($event->fresh()->delivery_escalation_message_id);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '628158842097'
            && str_contains((string) $request['text']['body'], 'Pasuruan')
            && str_contains((string) $request['text']['body'], '+6281234567890')
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567890'
        );
    }

    public function test_ambiguous_osm_place_does_not_route_a_quote_to_the_wrong_city(): void
    {
        $this->fakeGraphApi([
            [
                'name' => 'Cak Uut',
                'display_name' => 'Cak Uut, Malang, Jawa Timur, Indonesia',
                'lat' => '-7.95',
                'lon' => '112.63',
                'address' => ['city' => 'Malang', 'state' => 'Jawa Timur'],
            ],
            [
                'name' => 'Cak Uut',
                'display_name' => 'Cak Uut, Surabaya, Jawa Timur, Indonesia',
                'lat' => '-7.25',
                'lon' => '112.75',
                'address' => ['city' => 'Surabaya', 'state' => 'Jawa Timur'],
            ],
        ]);
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-AMBIGUOUS-001',
            'name' => 'Bunga Papan',
        ]);
        foreach ([
            ['+6281234567891', 'Malang'],
            ['+6281234567892', 'Surabaya'],
        ] as [$phone, $area]) {
            $partner = $this->createPublishedPartnerOffer($product, $phone, true);
            $partner->forceFill(['service_areas' => [$area]])->save();
            PartnerProduct::where('partner_id', $partner->id)->firstOrFail()
                ->forceFill(['service_areas' => [$area]])->save();
        }

        $event = $this->createEvent('wamid.delivery-ambiguous-place', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Berapa ongkir ke Cak Uut?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-ambiguous-place', 'type' => 'text'],
        ]);
        $this->runJob($event);

        $this->assertDatabaseCount('delivery_quotes', 0);
        $clarification = $event->fresh()->responseMessage;
        $this->assertStringContainsString('kota atau kecamatan', (string) $clarification?->content);
        $this->assertStringContainsString('Malang', (string) $clarification?->content);
        $this->assertStringContainsString('Surabaya', (string) $clarification?->content);
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && in_array($request['to'], ['6281234567891', '6281234567892'], true)
        );
    }

    public function test_unresolved_landmark_asks_for_pin_and_accepts_customer_city_reply(): void
    {
        $this->fakeGraphApi();
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-LOCATION-001',
            'name' => 'Bunga Papan',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        $partner->forceFill(['service_areas' => ['Malang']])->save();
        PartnerProduct::firstOrFail()->forceFill(['service_areas' => ['Malang']])->save();

        $previousRequest = $this->createEvent('wamid.delivery-malang-context', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Berapa ongkir ke Politeknik Negeri Malang?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-malang-context', 'type' => 'text'],
        ]);
        $this->runJob($previousRequest);

        $landmarkEvent = $this->createEvent('wamid.delivery-landmark', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Ongkir ke Institut Teknologi Nasional kena berapa?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-landmark', 'type' => 'text'],
        ]);
        $this->runJob($landmarkEvent);

        $clarification = $landmarkEvent->fresh()->responseMessage;
        $this->assertStringContainsString('Institut Teknologi Nasional', (string) $clarification?->content);
        $this->assertStringContainsString('pin lokasi', (string) $clarification?->content);
        $this->assertStringNotContainsString('Malang', (string) $clarification?->content);
        $this->assertStringNotContainsString('Institut Teknologi Nasional kena', (string) $clarification?->content);
        $this->assertDatabaseMissing('delivery_quotes', [
            'whatsapp_webhook_event_id' => $landmarkEvent->id,
        ]);

        $confirmationEvent = $this->createEvent('wamid.delivery-location-confirmed', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Ya, Malang',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-location-confirmed', 'type' => 'text'],
        ]);
        $this->runJob($confirmationEvent);

        $confirmedQuote = DeliveryQuote::where('whatsapp_webhook_event_id', $confirmationEvent->id)
            ->firstOrFail();
        $this->assertSame('Malang', $confirmedQuote->service_area);
        $this->assertSame('Institut Teknologi Nasional', $confirmedQuote->destination_name);
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567891'
            && str_contains((string) $request['text']['body'], 'FGDQ-'.$confirmedQuote->id)
            && str_contains((string) $request['text']['body'], 'Institut Teknologi Nasional')
        );
    }

    public function test_customer_shared_location_is_reverse_geocoded_and_sent_to_matching_partner(): void
    {
        $this->fakeGraphApi([], [
            'name' => 'Universitas Brawijaya',
            'display_name' => 'Universitas Brawijaya, Lowokwaru, Kota Malang, Jawa Timur, Indonesia',
            'lat' => '-7.9525',
            'lon' => '112.6145',
            'address' => ['city' => 'Malang', 'state' => 'Jawa Timur'],
        ]);
        $product = Product::factory()->for(Category::factory())->create([
            'code' => 'FG-BP-SHARELOC-001',
            'name' => 'Bunga Papan',
        ]);
        $partner = $this->createPublishedPartnerOffer($product, '+6281234567891', true);
        $partner->forceFill(['service_areas' => ['Malang']])->save();
        PartnerProduct::firstOrFail()->forceFill(['service_areas' => ['Malang']])->save();

        $requestEvent = $this->createEvent('wamid.delivery-shareloc-request', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => 'Berapa ongkir ke Kampus Florist X?',
            'message_type' => 'text',
            'message' => ['id' => 'wamid.delivery-shareloc-request', 'type' => 'text'],
        ]);
        $this->runJob($requestEvent);
        $this->assertStringContainsString(
            'pin lokasi',
            (string) $requestEvent->fresh()->responseMessage?->content
        );

        $locationEvent = $this->createEvent('wamid.delivery-shareloc-pin', 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => '',
            'message_type' => 'location',
            'message' => [
                'id' => 'wamid.delivery-shareloc-pin',
                'type' => 'location',
                'location' => [
                    'latitude' => -7.9525,
                    'longitude' => 112.6145,
                ],
            ],
        ]);
        $this->runJob($locationEvent);

        $quote = DeliveryQuote::where('whatsapp_webhook_event_id', $locationEvent->id)->firstOrFail();
        $this->assertSame('Malang', $quote->service_area);
        $this->assertSame('Universitas Brawijaya', $quote->destination_name);
        $this->assertSame(
            'Universitas Brawijaya, Lowokwaru, Kota Malang, Jawa Timur, Indonesia',
            $quote->destination_address
        );
        Http::assertSent(function (ClientRequest $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_contains($request->url(), 'nominatim.test/reverse')
                && ($query['lat'] ?? null) === '-7.9525'
                && ($query['lon'] ?? null) === '112.6145';
        });
        Http::assertSent(fn (ClientRequest $request): bool =>
            str_contains($request->url(), '/v27.0/phone-number-id-test/messages')
            && $request['to'] === '6281234567891'
            && str_contains((string) $request['text']['body'], 'Lowokwaru, Kota Malang')
        );
    }

    private function runJob(WhatsAppWebhookEvent $event): void
    {
        app(ProcessIncomingWhatsAppMessage::class, ['eventId' => $event->id])->handle(
            app(AIServiceInterface::class),
            app(ProductSearchService::class),
            app(WhatsAppCloudApiService::class),
            app(WhatsAppPhoneNumber::class),
            app(GeminiVisionComparisonService::class),
            app(OpenStreetMapLocationService::class)
        );
    }

    private function createEvent(string $wamid, string $type, array $payload): WhatsAppWebhookEvent
    {
        return WhatsAppWebhookEvent::create([
            'wamid' => $wamid,
            'event_type' => $type,
            'payload' => $payload,
            'status' => 'queued',
        ]);
    }

    private function createPublishedPartnerOffer(
        Product $product,
        string $phone,
        bool $communicationConsent,
        string $name = 'Mitra Florist'
    ): Partner {
        $partner = Partner::create([
            'business_name' => $name,
            'contact_person' => 'Kontak',
            'whatsapp_number' => $phone,
            'service_areas' => ['Bandung'],
            'status' => 'active',
            'communication_consent' => $communicationConsent,
        ]);
        $offer = PartnerProduct::create([
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'code' => 'FG-BP-001-M001-O'.$partner->id,
            'design_name' => 'Desain Florist',
            'partner_price' => 300000,
            'floragate_price' => 450000,
            'service_areas' => ['Bandung'],
            'status' => 'active',
            'service_area_unavailable' => false,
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

        return $partner;
    }

    private function fakeGraphApi(array $openStreetMapResults = [], array $reverseGeocodeResult = []): void
    {
        $counter = 0;
        Http::fake(function (ClientRequest $request) use (&$counter, $openStreetMapResults, $reverseGeocodeResult) {
            if (str_contains($request->url(), 'nominatim.test/search')) {
                return Http::response($openStreetMapResults);
            }

            if (str_contains($request->url(), 'nominatim.test/reverse')) {
                return Http::response($reverseGeocodeResult);
            }

            if (str_ends_with($request->url(), '/phone-number-id-test/media')) {
                return Http::response(['id' => 'uploaded-deal-media']);
            }

            $counter++;

            return Http::response([
                'messages' => [['id' => 'wamid.outgoing-'.$counter]],
            ]);
        });
    }

    private function createImageEvent(string $wamid): WhatsAppWebhookEvent
    {
        return $this->createEvent($wamid, 'message', [
            'phone' => '+6281234567890',
            'contact_name' => 'Pelanggan',
            'body' => '',
            'message_type' => 'image',
            'message' => [
                'id' => $wamid,
                'type' => 'image',
                'image' => ['id' => 'media-incoming-1', 'mime_type' => 'image/jpeg'],
            ],
        ]);
    }

    private function makeJpeg(): string
    {
        $image = UploadedFile::fake()->image('reference.jpg', 10, 10);

        return file_get_contents($image->getPathname());
    }

    private function fakeIncomingImageGraph(string $image, array $scores): void
    {
        $outgoingCounter = 0;
        Http::fake(function (ClientRequest $request) use ($image, $scores, &$outgoingCounter) {
            if (str_contains($request->url(), '/media-incoming-1')) {
                return Http::response([
                    'url' => 'https://lookaside.fbsbx.com/customer-image',
                    'mime_type' => 'image/jpeg',
                ]);
            }

            if ($request->url() === 'https://lookaside.fbsbx.com/customer-image') {
                return Http::response($image, 200, ['Content-Type' => 'image/jpeg']);
            }

            if (str_contains($request->url(), 'generativelanguage.googleapis.com')) {
                return Http::response([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode(['matches' => [$scores]], JSON_THROW_ON_ERROR),
                            ]],
                        ],
                    ]],
                ]);
            }

            if (str_ends_with($request->url(), '/phone-number-id-test/media')) {
                return Http::response(['id' => 'uploaded-review-media']);
            }

            $outgoingCounter++;
            return Http::response([
                'messages' => [['id' => 'wamid.outgoing-visual-'.$outgoingCounter]],
            ]);
        });
    }
}
