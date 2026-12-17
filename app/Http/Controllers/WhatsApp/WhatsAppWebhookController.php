<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessIncomingWhatsAppMessage;
use App\Models\Customer;
use App\Models\WhatsAppWebhookEvent;
use App\Services\WhatsApp\WhatsAppPhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $verifyToken = (string) config('services.whatsapp.verify_token');
        if ($verifyToken === '') {
            return response('WhatsApp webhook verification is not configured.', 503);
        }

        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        if ($mode !== 'subscribe' || !is_string($token) || !hash_equals($verifyToken, $token)) {
            return response('Forbidden', 403);
        }

        if (!is_string($challenge) || $challenge === '') {
            return response('Missing webhook challenge.', 400);
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function handle(Request $request, WhatsAppPhoneNumber $phoneNumbers): JsonResponse
    {
        $appSecret = (string) config('services.whatsapp.app_secret');
        if ($appSecret === '') {
            Log::error('WhatsApp webhook rejected because the app secret is not configured.');

            return response()->json(['message' => 'Webhook is not configured.'], 503);
        }

        $signature = (string) $request->header('X-Hub-Signature-256', '');
        $expectedSignature = 'sha256='.hash_hmac('sha256', $request->getContent(), $appSecret);

        if (!hash_equals($expectedSignature, $signature)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $payload = $request->json()->all();
        $this->logOutgoingMessageStatuses($payload);

        try {
            DB::transaction(function () use ($payload, $phoneNumbers): void {
                foreach ($this->messagesFromPayload($payload) as $messageData) {
                    $normalizedPhone = $phoneNumbers->normalize($messageData['phone']);
                    $wamid = $messageData['message']['id'] ?? null;

                    if ($normalizedPhone === null || !is_string($wamid) || $wamid === '') {
                        Log::warning('Skipping malformed WhatsApp webhook message.', [
                            'has_message_id' => is_string($wamid) && $wamid !== '',
                            'has_valid_phone' => $normalizedPhone !== null,
                        ]);
                        continue;
                    }

                    $event = WhatsAppWebhookEvent::firstOrCreate(
                        ['wamid' => $wamid],
                        [
                            'event_type' => $messageData['event_type'],
                            'payload' => [
                                'phone' => $normalizedPhone,
                                'contact_name' => $messageData['contact_name'],
                                'message' => $messageData['message'],
                                'body' => $this->messageBody($messageData['message']),
                                'message_type' => $messageData['message']['type'] ?? 'text',
                            ],
                            'status' => 'queued',
                        ]
                    );

                    if ($event->wasRecentlyCreated) {
                        $job = ProcessIncomingWhatsAppMessage::dispatch($event->id);
                        if ($messageData['event_type'] !== 'smb_message_echoes') {
                            $customerHasPriorMessage = Customer::query()
                                ->where('whatsapp_number', $normalizedPhone)
                                ->whereHas('conversations.messages', function ($query): void {
                                    $query->where('sender_type', 'customer');
                                })
                                ->exists();
                            $delaySeconds = $customerHasPriorMessage
                                ? max(0, (int) config('services.whatsapp.next_bot_response_delay_seconds', 120))
                                : max(0, (int) config('services.whatsapp.first_bot_response_delay_seconds', 90));
                            $job->delay(now()->addSeconds($delaySeconds));
                        }
                        $job->afterCommit();
                    }
                }
            });
        } catch (\Throwable $exception) {
            Log::error('Failed to queue WhatsApp webhook payload.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'Webhook processing could not be queued.'], 500);
        }

        return response()->json(['status' => 'accepted'], 200);
    }

    private function logOutgoingMessageStatuses(array $payload): void
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                foreach ($change['value']['statuses'] ?? [] as $status) {
                    $messageId = $status['id'] ?? null;
                    $deliveryStatus = $status['status'] ?? null;
                    if (!is_string($messageId) || !is_string($deliveryStatus)) {
                        continue;
                    }

                    $errors = [];
                    foreach ($status['errors'] ?? [] as $error) {
                        if (!is_array($error)) {
                            continue;
                        }

                        $errors[] = array_filter([
                            'code' => $error['code'] ?? null,
                            'title' => $error['title'] ?? null,
                        ], static fn (mixed $value): bool => $value !== null);
                    }

                    Log::log(
                        $deliveryStatus === 'failed' ? 'warning' : 'info',
                        'WhatsApp outgoing message status received.',
                        [
                            'whatsapp_message_id' => $messageId,
                            'status' => $deliveryStatus,
                            'errors' => $errors,
                        ]
                    );
                }
            }
        }
    }

    private function messagesFromPayload(array $payload): \Generator
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $field = $change['field'] ?? '';
                if (!in_array($field, ['messages', 'smb_message_echoes'], true)) {
                    continue;
                }

                $value = $change['value'] ?? [];
                $messages = $value['messages'] ?? $value['message_echoes'] ?? [];
                $contactName = $value['contacts'][0]['profile']['name'] ?? null;
                $contactPhone = $value['contacts'][0]['wa_id'] ?? null;

                foreach ($messages as $message) {
                    if (!is_array($message)) {
                        continue;
                    }

                    $phone = $field === 'smb_message_echoes'
                        ? ($message['to'] ?? $message['recipient_id'] ?? $contactPhone)
                        : ($message['from'] ?? $contactPhone);

                    if (!is_string($phone)) {
                        continue;
                    }

                    yield [
                        'event_type' => $field === 'smb_message_echoes' ? 'smb_message_echoes' : 'message',
                        'phone' => $phone,
                        'contact_name' => is_string($contactName) ? $contactName : null,
                        'message' => $message,
                    ];
                }
            }
        }
    }

    private function messageBody(array $message): string
    {
        $type = $message['type'] ?? 'text';
        $text = $message['text'] ?? null;

        if ($type === 'text' && is_array($text) && is_string($text['body'] ?? null)) {
            return trim($text['body']);
        }

        if ($type === 'text' && is_string($text)) {
            return trim($text);
        }

        if ($type === 'button' && is_string($message['button']['text'] ?? null)) {
            return trim($message['button']['text']);
        }

        if ($type === 'interactive') {
            return (string) (
                $message['interactive']['button_reply']['title']
                ?? $message['interactive']['list_reply']['title']
                ?? ''
            );
        }

        return '';
    }
}
