<?php

namespace App\Jobs;

use App\Enums\Availability;
use App\Enums\StockRequestStatus;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\DeliveryQuote;
use App\Models\Message;
use App\Models\Partner;
use App\Models\PartnerProduct;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\StockResponse;
use App\Models\WhatsAppWebhookEvent;
use App\Services\AI\AIServiceInterface;
use App\Services\AI\GeminiVisionComparisonService;
use App\Services\Catalog\ProductSearchService;
use App\Services\WhatsApp\WhatsAppCloudApiService;
use App\Services\WhatsApp\WhatsAppPhoneNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessIncomingWhatsAppMessage implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 180;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $eventId)
    {
    }

    public function uniqueId(): string
    {
        return (string) $this->eventId;
    }

    public function handle(
        AIServiceInterface $aiService,
        ProductSearchService $productSearch,
        WhatsAppCloudApiService $cloudApi,
        WhatsAppPhoneNumber $phoneNumbers,
        GeminiVisionComparisonService $vision
    ): void {
        $event = WhatsAppWebhookEvent::findOrFail($this->eventId);
        if ($event->status === 'processed') {
            return;
        }

        $event->update(['status' => 'processing', 'failure_reason' => null]);
        $payload = $event->payload ?? [];

        if (($event->event_type ?? '') === 'smb_message_echoes') {
            $this->processAdminEcho($event, $payload, $phoneNumbers);
            return;
        }

        $partner = $this->findPartnerByPhone((string) ($payload['phone'] ?? ''), $phoneNumbers);
        if ($partner !== null) {
            $this->processPartnerReply($event, $payload, $partner, $aiService, $phoneNumbers, $cloudApi);
            return;
        }

        $this->processCustomerMessage(
            $event,
            $payload,
            $aiService,
            $productSearch,
            $cloudApi,
            $phoneNumbers,
            $vision
        );
    }

    public function failed(Throwable $exception): void
    {
        WhatsAppWebhookEvent::whereKey($this->eventId)->update([
            'status' => 'failed',
            'failure_reason' => mb_substr($exception->getMessage(), 0, 4000),
        ]);
    }

    private function processAdminEcho(
        WhatsAppWebhookEvent $event,
        array $payload,
        WhatsAppPhoneNumber $phoneNumbers
    ): void {
        [$customer, $conversation, $message] = $this->storeConversationMessage(
            $event,
            $payload,
            'admin',
            $phoneNumbers
        );

        $customer->forceFill(['bot_paused_until' => now()->addMinutes(2)])->save();
        $conversation->forceFill(['last_message_at' => $message->created_at])->save();
        $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
    }

    private function processCustomerMessage(
        WhatsAppWebhookEvent $event,
        array $payload,
        AIServiceInterface $aiService,
        ProductSearchService $productSearch,
        WhatsAppCloudApiService $cloudApi,
        WhatsAppPhoneNumber $phoneNumbers,
        GeminiVisionComparisonService $vision
    ): void {
        [$customer, $conversation, $customerMessage] = $this->storeConversationMessage(
            $event,
            $payload,
            'customer',
            $phoneNumbers
        );

        $conversation->forceFill(['last_message_at' => $customerMessage->created_at])->save();

        $adminReplyAfterCustomerMessage = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_type', 'admin')
            ->where('created_at', '>', $customerMessage->created_at)
            ->exists();

        if ($customer->bot_paused_until?->isFuture()
            || $adminReplyAfterCustomerMessage
            || !$conversation->ai_enabled) {
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        if (($payload['message_type'] ?? 'text') === 'image') {
            $this->processCustomerImage(
                $event,
                $payload,
                $customer,
                $conversation,
                $cloudApi,
                $vision,
                $phoneNumbers
            );
            return;
        }

        if (($payload['message_type'] ?? 'text') !== 'text' || trim((string) $customerMessage->content) === '') {
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        $body = (string) $customerMessage->content;
        $greeting = $this->firstMessageGreeting($customerMessage, $conversation, $body);
        if ($greeting !== null && $this->isGreetingOnly($body)) {
            $timeOfDay = match ($greeting) {
                'Selamat pagi' => 'pagi',
                'Selamat siang' => 'siang',
                'Selamat sore' => 'sore',
                'Selamat malam' => 'malam',
                default => null,
            };
            $greetingReply = $timeOfDay === null
                ? 'Halo, selamat datang di Floragate. Ada yang dapat kami bantu hari ini?'
                : "{$greeting}, selamat datang di Floragate. Ada yang bisa kami bantu {$timeOfDay} ini?";
            $responseMessage = $this->createAiReply($event, $conversation, $greetingReply);
            $this->sendTextReply($event, $responseMessage, $customer->whatsapp_number, $cloudApi);
            $conversation->forceFill(['last_message_at' => now()])->save();
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        $intent = $aiService->classifyIntent($body);
        $contextData = $conversation->context_data ?? [];
        $completingCatalogRequest = !empty($contextData['pending_catalog_request']);
        $occasion = $this->detectOccasion($body);
        $mentionedProduct = $this->findProductFromMessage($body);
        if ($mentionedProduct !== null) {
            $contextData['selected_product_id'] = $mentionedProduct->id;
        }
        if ($occasion !== null) {
            $contextData['customer_occasion'] = $occasion;
        }
        if ($mentionedProduct !== null || $occasion !== null) {
            $conversation->forceFill(['context_data' => $contextData])->save();
        }

        if ($this->isExplicitDealConfirmation($body) && !empty($contextData['selected_product_id'])) {
            $dealReply = $this->sendPartnerReferenceAfterDeal(
                $event,
                $customer,
                $conversation,
                $body,
                $contextData,
                $cloudApi
            );
            $responseMessage = $this->createAiReply(
                $event,
                $conversation,
                $this->withGreeting($greeting, $dealReply)
            );
            $this->sendTextReply($event, $responseMessage, $customer->whatsapp_number, $cloudApi);
            $conversation->forceFill(['context_data' => $contextData])->save();
            $conversation->forceFill(['last_message_at' => now()])->save();
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        if (isset($intent['delivery_inquiry'])) {
            $this->requestDeliveryQuotes(
                $event,
                $customer,
                $conversation,
                $body,
                $cloudApi
            );
            $conversation->forceFill(['last_message_at' => now()])->save();
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        if ($this->shouldAskOccasion($body, $intent, $contextData)) {
            $contextData['pending_catalog_request'] = true;
            $entities = $aiService->extractEntities($body);
            if (!empty($entities['categories'])) {
                $contextData['preferred_category'] = $entities['categories'][0];
            }
            $conversation->forceFill(['context_data' => $contextData])->save();
            $responseMessage = $this->createAiReply(
                $event,
                $conversation,
                $this->withGreeting(
                    $greeting,
                    'Agar saya bisa merekomendasikan rangkaian yang sesuai, bunga ini dibutuhkan untuk acara apa? Misalnya pernikahan, ulang tahun, duka cita, wisuda, atau grand opening.'
                )
            );
            $this->sendTextReply($event, $responseMessage, $customer->whatsapp_number, $cloudApi);
            $conversation->forceFill(['last_message_at' => now()])->save();
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        if ($completingCatalogRequest && $occasion !== null) {
            unset($contextData['pending_catalog_request']);
            $conversation->forceFill(['context_data' => $contextData])->save();

            $responseMessage = $this->createAiReply(
                $event,
                $conversation,
                $this->withGreeting(
                    $greeting,
                    "Baik, untuk kebutuhan {$occasion} saya akan menampilkan pilihan rangkaian yang sesuai."
                )
            );
            $this->sendTextReply($event, $responseMessage, $customer->whatsapp_number, $cloudApi);

            if ($this->isFlowerBoardCatalogRequest($body, $contextData)) {
                $this->sendCompleteFlowerBoardCatalog(
                    $event,
                    $customer,
                    $conversation,
                    $occasion,
                    $cloudApi
                );
            } else {
                $this->sendCatalogShowcase(
                    $event,
                    $customer,
                    $conversation,
                    (string) $customerMessage->content,
                    $aiService,
                    $productSearch,
                    $cloudApi
                );
            }

            $conversation->forceFill(['last_message_at' => now()])->save();
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        $stockRequestResult = null;
        if (isset($intent['stock_inquiry']) && $conversation->ai_enabled) {
            $stockRequestResult = $this->sendStockRequests(
                $event,
                $customer,
                $conversation,
                (string) $customerMessage->content,
                $aiService,
                $productSearch,
                $cloudApi,
                $phoneNumbers
            );

            if (in_array($stockRequestResult, ['requested', 'missing_area', 'no_partner'], true)) {
                $conversation->forceFill(['last_message_at' => now()])->save();
                $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
                return;
            }
        }

        $responseMessage = $event->responseMessage;
        if (!$responseMessage) {
            $responseMessage = $aiService->processCustomerMessage($customerMessage, $conversation);
            $event->forceFill(['response_message_id' => $responseMessage->id])->save();
        }

        $responseMessage->forceFill([
            'content' => $this->withGreeting($greeting, (string) $responseMessage->content),
        ])->save();
        $this->sendTextReply($event, $responseMessage, $customer->whatsapp_number, $cloudApi);

        $shouldSendCatalog = isset($intent['catalog_request'])
            || isset($intent['product_inquiry'])
            || (
                !empty($contextData['pending_catalog_request'])
                && !empty($contextData['customer_occasion'])
            );
        if ($conversation->ai_enabled && $shouldSendCatalog) {
            $this->sendCatalogShowcase(
                $event,
                $customer,
                $conversation,
                (string) $customerMessage->content,
                $aiService,
                $productSearch,
                $cloudApi
            );
            if (!empty($contextData['pending_catalog_request'])) {
                unset($contextData['pending_catalog_request']);
                $conversation->forceFill(['context_data' => $contextData])->save();
            }
        }

        $conversation->forceFill(['last_message_at' => now()])->save();
        $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
    }

    private function detectOccasion(string $body): ?string
    {
        $occasions = [
            'pernikahan' => ['wedding', 'pernikahan', 'menikah', 'nikah'],
            'duka cita' => ['duka cita', 'berduka', 'pemakaman', 'belasungkawa'],
            'ulang tahun' => ['ulang tahun', 'ultah', 'birthday'],
            'wisuda' => ['wisuda', 'kelulusan', 'graduation'],
            'grand opening' => ['grand opening', 'pembukaan toko', 'pembukaan usaha'],
            'anniversary' => ['anniversary', 'hari jadi'],
            'ucapan selamat' => ['congratulations', 'selamat atas', 'promosi jabatan'],
        ];
        $body = mb_strtolower($body);

        foreach ($occasions as $occasion => $terms) {
            foreach ($terms as $term) {
                if (str_contains($body, $term)) {
                    return $occasion;
                }
            }
        }

        return null;
    }

    private function firstMessageGreeting(
        Message $customerMessage,
        Conversation $conversation,
        string $body
    ): ?string {
        $hasPreviousCustomerMessage = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_type', 'customer')
            ->where('id', '!=', $customerMessage->id)
            ->exists();
        if ($hasPreviousCustomerMessage) {
            return null;
        }

        if (preg_match('/^\s*selamat\s+(pagi|siang|sore|malam)\b/iu', $body, $matches)) {
            return 'Selamat '.mb_strtolower($matches[1]);
        }

        foreach (['pagi', 'siang', 'sore', 'malam'] as $timeOfDay) {
            if (preg_match('/^\s*'.preg_quote($timeOfDay, '/').'\b/iu', $body)) {
                return 'Selamat '.$timeOfDay;
            }
        }

        if (preg_match('/^\s*(halo|hai|hi|hello)\b/iu', $body)) {
            return 'Halo';
        }

        return null;
    }

    private function isGreetingOnly(string $body): bool
    {
        return preg_match(
            '/^\s*(?:(?:selamat\s+)?(?:pagi|siang|sore|malam)|halo|hai|hi|hello)[\s!,.?]*$/iu',
            $body
        ) === 1;
    }

    private function withGreeting(?string $greeting, string $response): string
    {
        if (
            $greeting === null
            || str_starts_with(mb_strtolower(ltrim($response)), mb_strtolower($greeting))
        ) {
            return $response;
        }

        return "{$greeting}, terima kasih sudah menghubungi Floragate.\n\n{$response}";
    }

    private function shouldAskOccasion(string $body, array $intent, array $contextData): bool
    {
        if (!empty($contextData['customer_occasion']) || $this->detectOccasion($body) !== null) {
            return false;
        }

        if (preg_match('/\b[A-Z0-9]+(?:-[A-Z0-9]+){1,}\b/i', $body)) {
            return false;
        }

        return isset($intent['catalog_request'])
            || isset($intent['product_inquiry'])
            || isset($intent['order_request'])
            || isset($intent['price_inquiry']);
    }

    private function requestDeliveryQuotes(
        WhatsAppWebhookEvent $event,
        Customer $customer,
        Conversation $conversation,
        string $body,
        WhatsAppCloudApiService $cloudApi
    ): void {
        $area = $this->findDeliveryArea($body);
        if (!$area) {
            Log::info('WhatsApp delivery quote was not requested because no destination area was detected.', [
                'event_id' => $event->id,
            ]);
            return;
        }

        $offers = PartnerProduct::query()
            ->published()
            ->with(['partner', 'product'])
            ->get()
            ->filter(function (PartnerProduct $offer) use ($area): bool {
                if (!$offer->partner?->communication_consent) {
                    return false;
                }

                foreach ($offer->service_areas ?? [] as $serviceArea) {
                    if (mb_strtolower((string) $serviceArea) === mb_strtolower($area)) {
                        return true;
                    }
                }

                return false;
            })
            ->unique('partner_id')
            ->values();

        if ($offers->isEmpty()) {
            Log::warning('WhatsApp delivery quote was not requested because no eligible partner serves the destination.', [
                'event_id' => $event->id,
                'service_area' => $area,
            ]);
            return;
        }

        foreach ($offers as $offer) {
            $quote = DeliveryQuote::firstOrCreate(
                [
                    'whatsapp_webhook_event_id' => $event->id,
                    'partner_product_id' => $offer->id,
                ],
                [
                    'customer_id' => $customer->id,
                    'conversation_id' => $conversation->id,
                    'service_area' => $area,
                    'status' => 'requested',
                    'expires_at' => now()->addDay(),
                ]
            );

            if ($quote->partner_request_message_id) {
                continue;
            }

            $reference = 'FGDQ-'.$quote->id;
            $requestMessage = "Halo, pelanggan bertanya tentang ongkos kirim ke {$area}. Pesan pelanggan: \"{$body}\".\n\nMohon bantu cek estimasi ongkos kirim untuk tujuan tersebut dan infokan apakah ada ketentuan khusus.\n\nBalas dengan format: {$reference} ONGKIR: [nominal rupiah]. Contoh: {$reference} ONGKIR: 25000.";
            $wamid = $cloudApi->sendText($offer->partner->whatsapp_number, $requestMessage);
            $quote->forceFill([
                'partner_request_message_id' => $wamid,
                'requested_at' => now(),
            ])->save();
            Log::info('WhatsApp delivery quote request submitted to partner.', [
                'delivery_quote_id' => $quote->id,
                'partner_id' => $offer->partner_id,
                'whatsapp_message_id' => $wamid,
            ]);
        }

    }

    private function isExplicitDealConfirmation(string $body): bool
    {
        $message = mb_strtolower(trim($body));

        if ($message === '') {
            return false;
        }

        foreach ([
            'deal',
            'pesan',
            'ambil',
            'setuju',
            'konfirmasi',
            'lanjutkan',
            'jadi',
        ] as $phrase) {
            if (str_contains($message, $phrase)) {
                return true;
            }
        }

        return false;
    }

    private function sendPartnerReferenceAfterDeal(
        WhatsAppWebhookEvent $event,
        Customer $customer,
        Conversation $conversation,
        string $body,
        array &$contextData,
        WhatsAppCloudApiService $cloudApi
    ): string {
        $productId = (int) $contextData['selected_product_id'];
        $sentOfferIds = array_map('intval', $contextData['partner_reference_sent_offer_ids'] ?? []);

        $offers = PartnerProduct::query()
            ->published()
            ->with(['partner', 'partnerReferenceImage', 'product'])
            ->where('product_id', $productId)
            ->get()
            ->filter(fn (PartnerProduct $offer): bool =>
                $offer->partner?->communication_consent
                && $offer->partnerReferenceImage !== null
            )
            ->reject(fn (PartnerProduct $offer): bool => in_array($offer->id, $sentOfferIds, true));

        if ($offers->isEmpty()) {
            return 'Pesanan akan diperiksa oleh admin Floragate. Kami belum mengirim referensi desain secara otomatis karena belum ada penawaran mitra yang siap dikonfirmasi.';
        }

        foreach ($offers as $offer) {
            $image = $offer->partnerReferenceImage;
            if (!$image || $image->disk !== 'local' || !Storage::disk('local')->exists($image->image_path)) {
                continue;
            }

            $contents = Storage::disk('local')->get($image->image_path);
            $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
            if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                continue;
            }

            $caption = sprintf(
                'Pesanan dari pelanggan Floragate.%sNomor pelanggan: %s%sProduk: %s (%s)%sDesain: %s%sPesan pelanggan: %s',
                "\n",
                $customer->whatsapp_number,
                "\n",
                $offer->product->name,
                $offer->product->code,
                "\n",
                $offer->design_name,
                "\n",
                mb_substr($body, 0, 500)
            );

            $cloudApi->sendUploadedImage(
                $offer->partner->whatsapp_number,
                $contents,
                $mimeType,
                $caption
            );
            $sentOfferIds[] = $offer->id;
        }

        $contextData['partner_reference_sent_offer_ids'] = array_values(array_unique($sentOfferIds));

        if ($sentOfferIds === []) {
            return 'Pesanan akan diperiksa oleh admin Floragate. Referensi privat mitra belum tersedia untuk dikirim.';
        }

        return 'Baik, pesanan Anda telah dicatat untuk konfirmasi lanjutan. Tim kami akan memeriksa detail, harga final, waktu produksi, dan pengiriman sebelum pesanan dipastikan.';
    }

    private function sendCategoryCatalogImages(
        WhatsAppWebhookEvent $event,
        Customer $customer,
        Conversation $conversation,
        Category $category,
        \Illuminate\Support\Collection $images,
        WhatsAppCloudApiService $cloudApi
    ): void {
        $total = $images->count();
        foreach ($images as $index => $image) {
            $message = Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('metadata->category_catalog_event_id', $event->id)
                ->where('metadata->category_catalog_image_id', $image->id)
                ->first();

            if (!$message) {
                $message = Message::create([
                    'conversation_id' => $conversation->id,
                    'sender_type' => 'ai',
                    'content' => sprintf('Katalog %s (%d/%d).', $category->name, $index + 1, $total),
                    'message_type' => 'image',
                    'media_url' => Storage::disk('public')->url($image->image_path),
                    'delivery_status' => 'failed',
                    'metadata' => [
                        'category_catalog' => true,
                        'category_id' => $category->id,
                        'category_catalog_event_id' => $event->id,
                        'category_catalog_image_id' => $image->id,
                    ],
                ]);
            }

            if ($index === 0 && !$event->showcase_message_id) {
                $event->forceFill(['showcase_message_id' => $message->id])->save();
            }

            if ($message->whatsapp_message_id) {
                continue;
            }

            $wamid = $cloudApi->sendImage(
                $customer->whatsapp_number,
                (string) $message->media_url,
                (string) $message->content
            );
            $message->forceFill([
                'whatsapp_message_id' => $wamid,
                'delivery_status' => 'sent',
            ])->save();
        }
    }

    private function isFlowerBoardCatalogRequest(string $body, array $contextData): bool
    {
        if (str_contains(mb_strtolower($body), 'bunga papan')
            || str_contains(mb_strtolower((string) ($contextData['preferred_category'] ?? '')), 'bunga papan')) {
            return true;
        }

        if (!empty($contextData['selected_product_id'])) {
            return Product::query()
                ->whereKey($contextData['selected_product_id'])
                ->whereHas('category', fn (Builder $query) => $query->whereRaw('LOWER(name) LIKE ?', ['%bunga papan%']))
                ->exists();
        }

        return false;
    }

    private function sendCompleteFlowerBoardCatalog(
        WhatsAppWebhookEvent $event,
        Customer $customer,
        Conversation $conversation,
        string $occasion,
        WhatsAppCloudApiService $cloudApi
    ): void {
        $category = $this->findFlowerBoardCategoryForOccasion(
            $occasion,
            $conversation->context_data ?? []
        );
        if (!$category) {
            Log::warning('No flower-board category was found for a catalog request.', [
                'event_id' => $event->id,
                'occasion' => $occasion,
            ]);
            return;
        }

        $catalogImages = $category->catalogImages()
            ->where('disk', 'public')
            ->get()
            ->filter(fn ($image): bool => Storage::disk('public')->exists($image->image_path))
            ->values();

        if ($catalogImages->isNotEmpty()) {
            $this->sendCategoryCatalogImages(
                $event,
                $customer,
                $conversation,
                $category,
                $catalogImages,
                $cloudApi
            );
            return;
        }

        $offers = PartnerProduct::query()
            ->published()
            ->with(['product', 'showcaseImage'])
            ->whereHas('product', fn (Builder $query) => $query->where('category_id', $category->id))
            ->orderBy('id')
            ->get()
            ->filter(fn (PartnerProduct $offer): bool =>
                $offer->showcaseImage !== null
                && $offer->showcaseImage->disk === 'public'
                && Storage::disk('public')->exists($offer->showcaseImage->image_path)
            )
            ->values();

        foreach ($offers as $index => $offer) {
            $image = $offer->showcaseImage;
            $message = Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('metadata->complete_catalog_event_id', $event->id)
                ->where('metadata->partner_product_id', $offer->id)
                ->first();

            if (!$message) {
                $message = Message::create([
                    'conversation_id' => $conversation->id,
                    'sender_type' => 'ai',
                    'content' => sprintf(
                        '%s - %s (%d/%d)',
                        $offer->product->name,
                        $offer->design_name,
                        $index + 1,
                        $offers->count()
                    ),
                    'message_type' => 'image',
                    'media_url' => Storage::disk('public')->url($image->image_path),
                    'delivery_status' => 'failed',
                    'metadata' => [
                        'catalog_showcase' => true,
                        'complete_catalog_event_id' => $event->id,
                        'category_id' => $category->id,
                        'partner_product_id' => $offer->id,
                    ],
                ]);
            }

            if ($index === 0 && !$event->showcase_message_id) {
                $event->forceFill(['showcase_message_id' => $message->id])->save();
            }

            if ($message->whatsapp_message_id) {
                continue;
            }

            $wamid = $cloudApi->sendImage(
                $customer->whatsapp_number,
                (string) $message->media_url,
                (string) $message->content
            );
            $message->forceFill([
                'whatsapp_message_id' => $wamid,
                'delivery_status' => 'sent',
            ])->save();
        }
    }

    private function findFlowerBoardCategoryForOccasion(string $occasion, array $contextData): ?Category
    {
        $terms = match (mb_strtolower($occasion)) {
            'pernikahan' => ['wedding', 'pernikahan'],
            'duka cita' => ['duka cita', 'belasungkawa', 'duka'],
            'ulang tahun' => ['ulang tahun', 'birthday'],
            'wisuda' => ['wisuda', 'graduation'],
            'grand opening' => ['grand opening', 'congratulations', 'opening'],
            default => [$occasion],
        };

        $categories = Category::query()
            ->active()
            ->whereRaw('LOWER(name) LIKE ?', ['%bunga papan%'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($terms as $term) {
            $matched = $categories->first(
                fn (Category $category): bool => str_contains(mb_strtolower($category->name), mb_strtolower($term))
            );
            if ($matched) {
                return $matched;
            }
        }

        $preferred = mb_strtolower((string) ($contextData['preferred_category'] ?? ''));
        if ($preferred !== '') {
            $matched = $categories->first(
                fn (Category $category): bool => str_contains(mb_strtolower($category->name), $preferred)
                    || str_contains($preferred, mb_strtolower($category->name))
            );
            if ($matched) {
                return $matched;
            }
        }

        return $categories->first();
    }

    private function findCategoryForCatalogRequest(array $entities, array $contextData): ?Category
    {
        $categoryNames = [];
        foreach (($entities['categories'] ?? []) as $categoryName) {
            if (is_string($categoryName) && trim($categoryName) !== '') {
                $categoryNames[] = $categoryName;
            }
        }
        if (!empty($contextData['preferred_category'])) {
            $categoryNames[] = (string) $contextData['preferred_category'];
        }

        foreach ($categoryNames as $categoryName) {
            $category = Category::query()
                ->active()
                ->where(function (Builder $query) use ($categoryName): void {
                    $needle = mb_strtolower(trim($categoryName));
                    $query->whereRaw('LOWER(name) LIKE ?', ['%'.$needle.'%'])
                        ->orWhereRaw('LOWER(slug) LIKE ?', ['%'.$needle.'%']);
                })
                ->first();
            if ($category) {
                return $category;
            }
        }

        $occasion = (string) ($contextData['customer_occasion'] ?? '');
        if ($occasion !== '') {
            $category = Category::query()
                ->active()
                ->where(function (Builder $query) use ($occasion): void {
                    $needles = match (mb_strtolower($occasion)) {
                        'pernikahan' => ['wedding', 'pernikahan'],
                        'duka cita' => ['duka', 'belasungkawa'],
                        'ulang tahun' => ['ulang tahun', 'birthday'],
                        'wisuda' => ['wisuda', 'graduation'],
                        'grand opening' => ['grand opening', 'opening'],
                        default => [$occasion],
                    };
                    foreach ($needles as $needle) {
                        $query->orWhereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($needle).'%']);
                    }
                })
                ->first();
            if ($category) {
                return $category;
            }
        }

        return null;
    }

    private function findProductFromMessage(string $body): ?Product
    {
        $message = mb_strtolower($body);
        $products = Product::query()
            ->active()
            ->with('category')
            ->get();

        $codeMatch = $products->first(
            fn (Product $product): bool => str_contains($message, mb_strtolower($product->code))
        );
        if ($codeMatch) {
            return $codeMatch;
        }

        $nameMatches = $products->filter(
            fn (Product $product): bool => str_contains($message, mb_strtolower($product->name))
        )->values();
        if ($nameMatches->count() === 1) {
            return $nameMatches->first();
        }

        $keywordMatches = $products->filter(function (Product $product) use ($message): bool {
            foreach (is_array($product->keywords) ? $product->keywords : [] as $keyword) {
                if (is_string($keyword) && $keyword !== '' && str_contains($message, mb_strtolower($keyword))) {
                    return true;
                }
            }

            return false;
        })->values();

        return $keywordMatches->count() === 1 ? $keywordMatches->first() : null;
    }

    private function findDeliveryArea(string $body): ?string
    {
        $message = mb_strtolower($body);
        $areas = collect();

        Partner::query()
            ->where('status', 'active')
            ->get()
            ->each(function (Partner $partner) use ($areas): void {
                foreach ($partner->service_areas ?? [] as $area) {
                    if (is_string($area) && trim($area) !== '') {
                        $areas->push(trim($area));
                    }
                }
            });

        PartnerProduct::query()
            ->published()
            ->with('partner')
            ->get()
            ->each(function (PartnerProduct $offer) use ($areas): void {
                foreach ($offer->service_areas ?? [] as $area) {
                    if (is_string($area) && trim($area) !== '') {
                        $areas->push(trim($area));
                    }
                }
            });

        return $areas
            ->filter(fn (string $area): bool => str_contains($message, mb_strtolower($area)))
            ->sortByDesc(fn (string $area): int => mb_strlen($area))
            ->first();
    }

    private function processCustomerImage(
        WhatsAppWebhookEvent $event,
        array $payload,
        Customer $customer,
        Conversation $conversation,
        WhatsAppCloudApiService $cloudApi,
        GeminiVisionComparisonService $vision,
        WhatsAppPhoneNumber $phoneNumbers
    ): void {
        $mediaId = $payload['message']['image']['id'] ?? null;
        if (!is_string($mediaId) || $mediaId === '') {
            throw new \UnexpectedValueException('Incoming image message did not include a WhatsApp media ID.');
        }

        $media = $cloudApi->downloadMedia($mediaId);
        $match = $event->visual_match_data;
        if ($match === null) {
            try {
                $match = $vision->compare($media['contents'], $media['mime_type']);
            } catch (Throwable $exception) {
                Log::warning('Gemini Vision comparison failed; forwarding image for manual review.', [
                    'event_id' => $event->id,
                    'exception' => $exception::class,
                ]);
                $match = [
                    'score' => null,
                    'requires_manual_review' => true,
                    'reason' => 'vision_unavailable',
                ];
            }

            $event->forceFill([
                'visual_match_data' => $match,
                'matched_partner_product_id' => $match['partner_product_id'] ?? null,
            ])->save();
        }

        $score = $match['score'] ?? null;
        $offer = null;
        if (
            is_int($score)
            && $score >= 75
            && empty($match['requires_manual_review'])
            && !empty($match['partner_product_id'])
        ) {
            $offer = PartnerProduct::query()
                ->published()
                ->with(['product', 'showcaseImage'])
                ->find($match['partner_product_id']);
        }

        if ($offer !== null) {
            $this->sendVisualReviewToOfficialNumber(
                $event,
                $customer,
                $conversation,
                $media['contents'],
                $media['mime_type'],
                $match,
                $phoneNumbers,
                $cloudApi
            );
            $response = $this->createAiReply(
                $event,
                $conversation,
                'Gambar Anda sudah kami terima dan akan diperiksa oleh admin Floragate. Jika ada contoh pada halaman showroom atau katalog kami yang mirip, Anda boleh kirimkan foto/screenshot contoh tersebut; saya juga bisa membantu memilih berdasarkan kebutuhan acara.'
            );
            $this->sendTextReply($event, $response, $customer->whatsapp_number, $cloudApi);
        } else {
            $this->sendVisualReviewToOfficialNumber(
                $event,
                $customer,
                $conversation,
                $media['contents'],
                $media['mime_type'],
                $match,
                $phoneNumbers,
                $cloudApi
            );

            $response = $this->createAiReply(
                $event,
                $conversation,
                'Gambar Anda sudah saya teruskan ke admin Floragate untuk diperiksa. Untuk membantu pencarian, apakah ada contoh pada katalog atau halaman showcase Floragate yang ingin Anda jadikan acuan? Anda dapat mengirimkan foto/screenshot contoh tersebut tanpa perlu menyebut nama produk atau kode.'
            );
            $this->sendTextReply($event, $response, $customer->whatsapp_number, $cloudApi);
        }

        $storedPayload = $event->payload ?? [];
        $storedPayload['message'] = ['id' => $event->wamid, 'type' => 'image'];
        $event->forceFill([
            'payload' => $storedPayload,
            'status' => 'processed',
            'processed_at' => now(),
        ])->save();
    }

    private function createAiReply(
        WhatsAppWebhookEvent $event,
        Conversation $conversation,
        string $content
    ): Message {
        $message = $event->response_message_id
            ? Message::find($event->response_message_id)
            : null;

        if ($message) {
            $message->forceFill(['content' => $content])->save();
            return $message;
        }

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'ai',
            'content' => $content,
            'message_type' => 'text',
            'delivery_status' => 'failed',
            'metadata' => [
                'visual_match' => true,
            ],
        ]);
        $event->forceFill(['response_message_id' => $message->id])->save();

        return $message;
    }

    private function visualMatchCustomerReply(array $match, PartnerProduct $offer): string
    {
        $components = $match['components'] ?? [];
        $score = (int) $match['score'];
        $price = $offer->floragate_price === null
            ? 'belum tersedia'
            : 'Rp '.number_format((float) $offer->floragate_price, 0, ',', '.');

        return sprintf(
            "Desain katalog yang paling mendekati adalah %s (%s), desain %s. Perkiraan kemiripan visual: %d%% — warna %d%%, ukuran %d%%, bentuk bunga %d%%, tata letak %d%%. Harga katalog: %s; harga final tetap dikonfirmasi admin. Skor ini adalah perkiraan visual, bukan jaminan hasil identik. Apakah Anda ingin melanjutkan?",
            $offer->product->name,
            $offer->product->code,
            $offer->design_name,
            $score,
            $components['color'] ?? 0,
            $components['size'] ?? 0,
            $components['flower_shape'] ?? 0,
            $components['layout'] ?? 0,
            $price
        );
    }

    private function sendVisualReviewToOfficialNumber(
        WhatsAppWebhookEvent $event,
        Customer $customer,
        Conversation $conversation,
        string $imageContents,
        string $mimeType,
        array $match,
        WhatsAppPhoneNumber $phoneNumbers,
        WhatsAppCloudApiService $cloudApi
    ): void {
        $reviewNumber = (string) config('services.whatsapp.review_number');
        if ($reviewNumber === '') {
            throw new \RuntimeException('WHATSAPP_REVIEW_NUMBER must be configured for manual visual review.');
        }
        if ($this->findPartnerByPhone($reviewNumber, $phoneNumbers) !== null) {
            throw new \RuntimeException('WHATSAPP_REVIEW_NUMBER must not be a registered partner number.');
        }

        $message = $event->review_message_id
            ? Message::find($event->review_message_id)
            : null;
        $score = is_int($match['score'] ?? null) ? $match['score'].'%' : 'belum tersedia';
        $bestCode = is_string($match['product_code'] ?? null) ? $match['product_code'] : 'tidak ada kandidat';
        $caption = "Tinjauan desain pelanggan\nNomor pelanggan: {$customer->whatsapp_number}\nSkor kemiripan: {$score}\nKatalog terdekat: {$bestCode}\nKode event: {$event->wamid}";
        if (is_array($match['components'] ?? null)) {
            $components = $match['components'];
            $caption .= sprintf(
                "\nWarna %d%%, ukuran %d%%, bentuk bunga %d%%, tata letak %d%%",
                $components['color'] ?? 0,
                $components['size'] ?? 0,
                $components['flower_shape'] ?? 0,
                $components['layout'] ?? 0
            );
        }

        if (!$message) {
            $message = Message::create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'admin',
                'content' => $caption,
                'message_type' => 'image',
                'delivery_status' => 'failed',
                'metadata' => [
                    'internal_visual_review' => true,
                    'visual_match' => $match,
                ],
            ]);
            $event->forceFill(['review_message_id' => $message->id])->save();
        }

        if (!$message->whatsapp_message_id) {
            $wamid = $cloudApi->sendUploadedImage($reviewNumber, $imageContents, $mimeType, $caption);
            $message->forceFill([
                'whatsapp_message_id' => $wamid,
                'delivery_status' => 'sent',
            ])->save();
        }

        $event->forceFill(['visual_review_sent_at' => now()])->save();
    }

    private function sendOfferShowcase(
        WhatsAppWebhookEvent $event,
        Customer $customer,
        Conversation $conversation,
        PartnerProduct $offer,
        WhatsAppCloudApiService $cloudApi
    ): void {
        $imageMessage = $event->showcase_message_id
            ? Message::find($event->showcase_message_id)
            : null;

        if ($imageMessage?->whatsapp_message_id) {
            return;
        }

        if (!$imageMessage) {
            $image = $offer->showcaseImage;
            if (!$image || $image->disk !== 'public') {
                throw new \RuntimeException('Matched published offer is missing its public showcase image.');
            }

            $imageMessage = Message::create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'ai',
                'content' => $offer->product->name.' - '.$offer->design_name,
                'message_type' => 'image',
                'media_url' => Storage::disk('public')->url($image->image_path),
                'delivery_status' => 'failed',
                'metadata' => [
                    'catalog_showcase' => true,
                    'partner_product_id' => $offer->id,
                    'visual_match_event_id' => $event->id,
                ],
            ]);
            $event->forceFill(['showcase_message_id' => $imageMessage->id])->save();
        }

        $wamid = $cloudApi->sendImage(
            $customer->whatsapp_number,
            (string) $imageMessage->media_url,
            (string) $imageMessage->content
        );
        $imageMessage->forceFill([
            'whatsapp_message_id' => $wamid,
            'delivery_status' => 'sent',
        ])->save();
    }

    private function sendTextReply(
        WhatsAppWebhookEvent $event,
        Message $message,
        string $recipient,
        WhatsAppCloudApiService $cloudApi
    ): void {
        if ($message->whatsapp_message_id) {
            return;
        }

        $message->forceFill(['delivery_status' => 'failed'])->save();
        $wamid = $cloudApi->sendText($recipient, (string) $message->content);
        $message->forceFill([
            'whatsapp_message_id' => $wamid,
            'delivery_status' => 'sent',
        ])->save();
        $event->refresh();
    }

    private function sendCatalogShowcase(
        WhatsAppWebhookEvent $event,
        Customer $customer,
        Conversation $conversation,
        string $query,
        AIServiceInterface $aiService,
        ProductSearchService $productSearch,
        WhatsAppCloudApiService $cloudApi
    ): void {
        $entities = $aiService->extractEntities($query);
        $category = $this->findCategoryForCatalogRequest(
            $entities,
            $conversation->context_data ?? []
        );
        $categoryImages = $category?->catalogImages()
            ->where('disk', 'public')
            ->get()
            ->filter(fn ($image): bool => Storage::disk('public')->exists($image->image_path))
            ->values();

        if ($category && $categoryImages?->isNotEmpty()) {
            $this->sendCategoryCatalogImages(
                $event,
                $customer,
                $conversation,
                $category,
                $categoryImages,
                $cloudApi
            );
            return;
        }

        if ($event->showcase_message_id) {
            $imageMessage = Message::find($event->showcase_message_id);
            if ($imageMessage?->whatsapp_message_id) {
                return;
            }
        } else {
            $criteria = ['limit' => 5];
            if (!empty($entities['product_codes'])) {
                $criteria['product_code'] = $entities['product_codes'][0];
            } elseif (!empty($entities['categories'])) {
                $criteria['category'] = $entities['categories'][0];
            } elseif (!empty($conversation->context_data['customer_occasion'])) {
                $criteria['search_text'] = match ($conversation->context_data['customer_occasion']) {
                    'pernikahan' => 'wedding pernikahan',
                    'duka cita' => 'duka cita berduka belasungkawa',
                    'ulang tahun' => 'ulang tahun birthday',
                    'wisuda' => 'wisuda kelulusan graduation',
                    'grand opening' => 'grand opening pembukaan',
                    'anniversary' => 'anniversary hari jadi',
                    default => $conversation->context_data['customer_occasion'],
                };
            } elseif (!empty($conversation->context_data['preferred_category'])) {
                $criteria['category'] = $conversation->context_data['preferred_category'];
            }

            $products = $productSearch->searchForAI($criteria);
            if (empty($products) && !empty($conversation->context_data['preferred_category'])) {
                $fallbackCriteria = [
                    'limit' => 5,
                    'category' => $conversation->context_data['preferred_category'],
                ];
                $products = $productSearch->searchForAI($fallbackCriteria);
            }
            $image = $this->firstPublicShowcase($products);
            if ($image === null) {
                return;
            }

            $imageMessage = Message::create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'ai',
                'content' => $image['caption'],
                'message_type' => 'image',
                'media_url' => $image['url'],
                'delivery_status' => 'failed',
                'metadata' => [
                    'catalog_showcase' => true,
                    'partner_product_id' => $image['partner_product_id'],
                ],
            ]);

            $event->forceFill(['showcase_message_id' => $imageMessage->id])->save();
        }

        $wamid = $cloudApi->sendImage(
            $customer->whatsapp_number,
            (string) $imageMessage->media_url,
            (string) $imageMessage->content
        );
        $imageMessage->forceFill([
            'whatsapp_message_id' => $wamid,
            'delivery_status' => 'sent',
        ])->save();
    }

    private function firstPublicShowcase(array $products): ?array
    {
        foreach ($products as $productData) {
            $offer = PartnerProduct::query()
                ->published()
                ->with('showcaseImage')
                ->where('product_id', $productData['id'])
                ->orderBy('id')
                ->first();

            $image = $offer?->showcaseImage;
            if (!$image || $image->disk !== 'public') {
                continue;
            }

            return [
                'partner_product_id' => $offer->id,
                'url' => Storage::disk('public')->url($image->image_path),
                'caption' => trim($productData['name'].' - '.$offer->design_name),
            ];
        }

        return null;
    }

    private function sendStockRequests(
        WhatsAppWebhookEvent $event,
        Customer $customer,
        Conversation $conversation,
        string $body,
        AIServiceInterface $aiService,
        ProductSearchService $productSearch,
        WhatsAppCloudApiService $cloudApi,
        WhatsAppPhoneNumber $phoneNumbers
    ): string {
        $entities = $aiService->extractEntities($body);
        $location = $entities['locations'][0] ?? null;

        if (!$location) {
            Log::info('WhatsApp stock request was not sent because no destination area was detected.', [
                'event_id' => $event->id,
            ]);
            return 'missing_area';
        }

        $criteria = ['limit' => 5];
        if (!empty($entities['product_codes'])) {
            $criteria['product_code'] = $entities['product_codes'][0];
        } else {
            $searchText = preg_replace(
                '/\b(berapa|harga|produk|tolong|saya|mau|ingin|ada|apakah|tersedia|stok|kode|nama|cari|untuk|yang|di|dari|dong)\b/iu',
                ' ',
                $body
            );
            $searchText = preg_replace('/\b(malang|surabaya|sidoarjo|jakarta|bandung|yogyakarta|semarang)\b/iu', ' ', $searchText);
            $criteria['search_text'] = trim(preg_replace('/\s+/', ' ', (string) $searchText));

            if (!empty($entities['categories'])) {
                $criteria['category'] = $entities['categories'][0];
            }
        }

        $products = $productSearch->searchForAI($criteria);
        if (count($products) !== 1) {
            return 'product_not_unique';
        }

        $product = Product::with('category')->find($products[0]['id']);
        if (!$product) {
            return 'product_not_found';
        }

        $offers = PartnerProduct::query()
            ->published()
            ->with('partner')
            ->where('product_id', $product->id)
            ->get()
            ->filter(function (PartnerProduct $offer) use ($location): bool {
                if (!$offer->partner?->communication_consent) {
                    return false;
                }

                foreach ($offer->service_areas ?? [] as $area) {
                    if (mb_strtolower((string) $area) === mb_strtolower($location)) {
                        return true;
                    }
                }

                return false;
            })
            ->groupBy('partner_id');

        $hasSentRequest = StockRequest::where('whatsapp_webhook_event_id', $event->id)
            ->where('product_id', $product->id)
            ->where('status', StockRequestStatus::SentToPartner->value)
            ->exists();

        if ($offers->isEmpty()) {
            if (!$hasSentRequest) {
                Log::warning('WhatsApp stock request was not sent because no eligible partner serves the destination.', [
                    'event_id' => $event->id,
                    'product_id' => $product->id,
                    'service_area' => $location,
                ]);
            }

            return $hasSentRequest ? 'requested' : 'no_partner';
        }

        foreach ($offers as $partnerOffers) {
            /** @var PartnerProduct $firstOffer */
            $firstOffer = $partnerOffers->first();
            $partner = $firstOffer->partner;
            $request = StockRequest::firstOrCreate(
                [
                    'whatsapp_webhook_event_id' => $event->id,
                    'partner_id' => $partner->id,
                    'product_id' => $product->id,
                ],
                [
                    'customer_id' => $customer->id,
                    'conversation_id' => $conversation->id,
                    'status' => StockRequestStatus::Pending->value,
                    'requested_info' => [
                        'reference_code' => 'FGSR-'.$event->id.'-'.$partner->id,
                        'partner_product_ids' => $partnerOffers->pluck('id')->values()->all(),
                        'location' => $location,
                    ],
                    'expires_at' => now()->addDay(),
                ]
            );

            if ($request->status === StockRequestStatus::SentToPartner) {
                $hasSentRequest = true;
                continue;
            }

            $referenceCode = 'FGSR-'.$request->id;
            $message = $aiService->generateStockInquiryMessage(
                [
                    'code' => $product->code,
                    'name' => $product->name,
                    'category' => $product->category?->name ?? 'Tidak ditentukan',
                ],
                ['name' => $partner->business_name],
                ['location' => $location]
            )."\n\nKode referensi: {$referenceCode}. Mohon sertakan kode ini dalam balasan.";

            $cloudApi->sendText($partner->whatsapp_number, $message);

            $request->forceFill([
                'status' => StockRequestStatus::SentToPartner,
                'sent_to_partner_at' => now(),
                'requested_info' => array_merge($request->requested_info ?? [], [
                    'reference_code' => $referenceCode,
                ]),
            ])->save();
            $hasSentRequest = true;
        }

        return $hasSentRequest ? 'requested' : 'no_partner';
    }

    private function processPartnerReply(
        WhatsAppWebhookEvent $event,
        array $payload,
        Partner $partner,
        AIServiceInterface $aiService,
        WhatsAppPhoneNumber $phoneNumbers,
        WhatsAppCloudApiService $cloudApi
    ): void {
        $body = trim((string) ($payload['body'] ?? ''));
        if (preg_match('/\bFGDQ-(\d+)\b/i', $body, $deliveryMatches)) {
            $this->processDeliveryQuoteReply(
                $event,
                $payload,
                $partner,
                (int) $deliveryMatches[1],
                $body,
                $phoneNumbers,
                $cloudApi
            );
            return;
        }

        $referenceId = null;
        if (preg_match('/\bFGSR-(\d+)\b/i', $body, $matches)) {
            $referenceId = (int) $matches[1];
        }

        $requests = StockRequest::query()
            ->where('partner_id', $partner->id)
            ->whereIn('status', [
                StockRequestStatus::Pending->value,
                StockRequestStatus::SentToPartner->value,
            ])
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->with(['conversation', 'customer', 'product'])
            ->get();

        $stockRequest = $referenceId !== null
            ? $requests->first(fn (StockRequest $candidate): bool => $candidate->id === $referenceId)
            : ($requests->count() === 1 ? $requests->first() : null);

        if (!$stockRequest || !$stockRequest->conversation) {
            Log::warning('WhatsApp partner reply could not be matched to one pending stock request.', [
                'partner_id' => $partner->id,
                'event_id' => $event->id,
                'request_count' => $requests->count(),
                'has_reference' => $referenceId !== null,
            ]);
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        $messageData = $payload['message'] ?? [];
        $partnerMessage = Message::firstOrCreate(
            ['whatsapp_message_id' => $event->wamid],
            [
                'conversation_id' => $stockRequest->conversation_id,
                'sender_type' => 'partner',
                'content' => $body !== '' ? $body : null,
                'message_type' => $this->databaseMessageType($payload['message_type'] ?? 'text'),
                'delivery_status' => 'sent',
                'metadata' => [
                    'partner_id' => $partner->id,
                    'stock_request_id' => $stockRequest->id,
                ],
            ]
        );
        $stockRequest->conversation?->forceFill(['last_message_at' => $partnerMessage->created_at])->save();

        $parsed = $aiService->parsePartnerResponse($body);
        $availability = match ($parsed['availability'] ?? null) {
            Availability::Available->value => Availability::Available->value,
            Availability::NotAvailable->value => Availability::NotAvailable->value,
            Availability::PreOrder->value => Availability::PreOrder->value,
            default => null,
        };

        if ($availability !== null) {
            $stockResponse = StockResponse::firstOrCreate(
                ['whatsapp_webhook_event_id' => $event->id],
                [
                    'stock_request_id' => $stockRequest->id,
                    'partner_id' => $partner->id,
                    'availability' => $availability,
                    'confirmed_price' => $parsed['price'] ?? null,
                    'production_estimate_hours' => $parsed['production_hours'] ?? null,
                    'original_partner_response' => $body,
                    'parsed_data' => $parsed,
                    'confirmation_at' => now(),
                ]
            );

            $stockRequest->forceFill(['status' => StockRequestStatus::PartnerResponded])->save();
            $event->forceFill(['stock_response_id' => $stockResponse->id])->save();
        }

        if (!$stockRequest->customer) {
            Log::warning('WhatsApp partner reply could not be relayed because the customer record is missing.', [
                'stock_request_id' => $stockRequest->id,
                'event_id' => $event->id,
            ]);
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        $reply = $this->formatStockPartnerReply($stockRequest, $availability, $parsed);
        $responseMessage = $event->response_message_id
            ? Message::find($event->response_message_id)
            : null;
        if (!$responseMessage) {
            $responseMessage = Message::create([
                'conversation_id' => $stockRequest->conversation_id,
                'sender_type' => 'ai',
                'content' => $reply,
                'message_type' => 'text',
                'delivery_status' => 'failed',
                'metadata' => [
                    'stock_request_id' => $stockRequest->id,
                    'stock_response_id' => $event->stock_response_id,
                ],
            ]);
            $event->forceFill(['response_message_id' => $responseMessage->id])->save();
        }

        $this->sendTextReply($event, $responseMessage, $stockRequest->customer->whatsapp_number, $cloudApi);
        $stockRequest->conversation?->forceFill(['last_message_at' => now()])->save();
        $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
    }

    private function formatStockPartnerReply(
        StockRequest $stockRequest,
        ?string $availability,
        array $parsed
    ): string {
        $productName = $stockRequest->product?->name ?? 'produk yang ditanyakan';
        $productCode = $stockRequest->product?->code;
        $product = $productCode ? "{$productName} ({$productCode})" : $productName;

        $status = match ($availability) {
            Availability::Available->value => 'tersedia',
            Availability::NotAvailable->value => 'tidak tersedia saat ini',
            Availability::PreOrder->value => 'dapat dipesan melalui sistem pre-order',
            default => null,
        };

        if ($status === null) {
            return "Terima kasih sudah menunggu. Mitra telah memberikan tanggapan mengenai {$product}, tetapi informasinya belum cukup untuk memastikan ketersediaan. Kami akan meminta klarifikasi agar dapat menyampaikan informasi yang akurat.";
        }

        $reply = "Terima kasih sudah menunggu. Mitra mengonfirmasi bahwa {$product} {$status}.";
        if (isset($parsed['price']) && is_numeric($parsed['price']) && (float) $parsed['price'] > 0) {
            $reply .= ' Harga yang diinformasikan: Rp '.number_format((float) $parsed['price'], 0, ',', '.').'.';
        }

        if (
            isset($parsed['production_hours'])
            && is_numeric($parsed['production_hours'])
            && (int) $parsed['production_hours'] > 0
        ) {
            $hours = (int) $parsed['production_hours'];
            $estimate = $hours % 24 === 0
                ? (int) ($hours / 24).' hari'
                : ($hours < 24 ? "{$hours} jam" : (int) floor($hours / 24).' hari '.($hours % 24).' jam');
            $reply .= " Estimasi pengerjaan: {$estimate}.";
        }

        return $reply.' Silakan beri tahu jika Anda ingin kami membantu melanjutkan pesanan.';
    }

    private function processDeliveryQuoteReply(
        WhatsAppWebhookEvent $event,
        array $payload,
        Partner $partner,
        int $quoteId,
        string $body,
        WhatsAppPhoneNumber $phoneNumbers,
        WhatsAppCloudApiService $cloudApi
    ): void {
        $quote = DeliveryQuote::with([
            'partnerProduct.product',
            'partnerProduct.partner',
            'customer',
            'conversation',
        ])->find($quoteId);

        if (
            $quote
            && in_array($quote->status, ['requested', 'needs_clarification'], true)
            && $quote->expires_at?->isPast()
        ) {
            $quote->forceFill(['status' => 'expired'])->save();
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        if (
            !$quote
            || $quote->partnerProduct?->partner_id !== $partner->id
            || !in_array($quote->status, ['requested', 'needs_clarification'], true)
            || !$quote->customer
            || !$quote->conversation
        ) {
            Log::warning('WhatsApp delivery quote reply could not be matched to an active request.', [
                'event_id' => $event->id,
                'partner_id' => $partner->id,
                'delivery_quote_id' => $quoteId,
            ]);
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        Message::firstOrCreate(
            ['whatsapp_message_id' => $event->wamid],
            [
                'conversation_id' => $quote->conversation_id,
                'sender_type' => 'partner',
                'content' => $body !== '' ? $body : null,
                'message_type' => $this->databaseMessageType($payload['message_type'] ?? 'text'),
                'delivery_status' => 'sent',
                'metadata' => [
                    'partner_id' => $partner->id,
                    'delivery_quote_id' => $quote->id,
                ],
            ]
        );

        $fee = $this->parseDeliveryFee($body);
        $quote->forceFill([
            'partner_response' => $body,
            'partner_response_event_id' => $event->id,
        ])->save();

        if ($fee === null) {
            $quote->forceFill(['status' => 'needs_clarification'])->save();
            $cloudApi->sendText(
                $partner->whatsapp_number,
                "Terima kasih. Mohon kirim ulang estimasi dengan format: FGDQ-{$quote->id} ONGKIR: [nominal rupiah], misalnya FGDQ-{$quote->id} ONGKIR: 25000."
            );
            $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
            return;
        }

        $quote->forceFill([
            'status' => 'responded',
            'quoted_fee' => $fee,
            'responded_at' => now(),
        ])->save();

        $reply = sprintf(
            'Estimasi ongkos kirim ke %s adalah Rp %s berdasarkan informasi mitra. Ini merupakan estimasi dan belum menjadi konfirmasi pesanan. Kami akan membantu memeriksa detail pesanan sebelum melanjutkannya.',
            $quote->service_area,
            number_format($fee, 0, ',', '.')
        );

        $responseMessage = $event->response_message_id
            ? Message::find($event->response_message_id)
            : null;
        if (!$responseMessage) {
            $responseMessage = Message::create([
                'conversation_id' => $quote->conversation_id,
                'sender_type' => 'ai',
                'content' => $reply,
                'message_type' => 'text',
                'delivery_status' => 'failed',
                'metadata' => ['delivery_quote_id' => $quote->id],
            ]);
            $event->forceFill(['response_message_id' => $responseMessage->id])->save();
        }

        $this->sendTextReply($event, $responseMessage, $quote->customer->whatsapp_number, $cloudApi);
        $quote->conversation->forceFill(['last_message_at' => now()])->save();
        $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();
    }

    private function parseDeliveryFee(string $body): ?int
    {
        if (
            preg_match('/\d[\d.,]*\s*-\s*\d[\d.,]*/', $body)
            || preg_match('/\b(?:rb|ribu|k)\b/i', $body)
        ) {
            return null;
        }

        if (!preg_match(
            '/\b(?:ongkir|ongkos\s+kirim|biaya\s+(?:kirim|pengiriman))\s*[:=]\s*(?:rp\s*)?([\d][\d.,]*)\b/iu',
            $body,
            $matches
        )) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $matches[1]);
        if (!is_string($digits) || $digits === '') {
            return null;
        }

        $fee = (int) $digits;

        return $fee > 0 && $fee <= 50000000 ? $fee : null;
    }

    private function storeConversationMessage(
        WhatsAppWebhookEvent $event,
        array $payload,
        string $senderType,
        WhatsAppPhoneNumber $phoneNumbers
    ): array {
        return DB::transaction(function () use ($event, $payload, $senderType, $phoneNumbers): array {
            $phone = $phoneNumbers->normalize((string) ($payload['phone'] ?? ''));
            if ($phone === null) {
                throw new \UnexpectedValueException('Webhook event does not contain a valid phone number.');
            }

            $phoneVariants = [$phone, substr($phone, 1)];
            if (str_starts_with($phone, '+62')) {
                $phoneVariants[] = '0'.substr($phone, 3);
            }
            $customer = Customer::withTrashed()
                ->whereIn('whatsapp_number', array_unique($phoneVariants))
                ->first();
            if (!$customer) {
                $customer = Customer::create([
                    'name' => $payload['contact_name'] ?? 'Pelanggan WhatsApp',
                    'whatsapp_number' => $phone,
                    'is_active' => true,
                ]);
            } elseif ($customer->trashed()) {
                $customer->restore();
            }

            $conversation = $customer->conversations()->latest('id')->first();
            $conversationStatus = $conversation?->status?->value ?? $conversation?->status;
            if (!$conversation || $conversationStatus === 'completed') {
                $conversation = $customer->conversations()->create([
                    'status' => 'active',
                    'ai_enabled' => true,
                    'last_message_at' => now(),
                ]);
            }

            $body = trim((string) ($payload['body'] ?? ''));
            $message = Message::firstOrCreate(
                ['whatsapp_message_id' => $event->wamid],
                [
                    'conversation_id' => $conversation->id,
                    'sender_type' => $senderType,
                    'content' => $body !== '' ? $body : null,
                    'message_type' => $this->databaseMessageType($payload['message_type'] ?? 'text'),
                    'delivery_status' => 'sent',
                    'metadata' => [
                        'webhook_event_id' => $event->id,
                        'whatsapp_echo' => $senderType === 'admin',
                    ],
                ]
            );

            return [$customer, $conversation, $message];
        });
    }

    private function findPartnerByPhone(string $phone, WhatsAppPhoneNumber $phoneNumbers): ?Partner
    {
        $normalized = $phoneNumbers->normalize($phone);
        if ($normalized === null) {
            return null;
        }

        return Partner::withTrashed()->get()->first(
            fn (Partner $partner): bool => $phoneNumbers->normalize($partner->whatsapp_number) === $normalized
        );
    }

    private function databaseMessageType(string $messageType): string
    {
        return in_array($messageType, ['text', 'image', 'document', 'audio', 'video'], true)
            ? $messageType
            : 'text';
    }
}
