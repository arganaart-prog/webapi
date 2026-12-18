<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WhatsAppCloudApiService
{
    public function sendText(string $recipient, string $text): string
    {
        return $this->send([
            'messaging_product' => 'whatsapp',
            'to' => app(WhatsAppPhoneNumber::class)->graphRecipient($recipient),
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $text,
            ],
        ]);
    }

    /**
     * @param array<int, string> $bodyParameters
     */
    public function sendTemplate(
        string $recipient,
        string $templateName,
        string $language,
        array $bodyParameters
    ): string {
        return $this->sendTemplateMessage($recipient, $templateName, $language, $bodyParameters);
    }

    /**
     * @param array<int, string> $bodyParameters
     */
    public function sendImageTemplate(
        string $recipient,
        string $templateName,
        string $language,
        array $bodyParameters,
        string $headerImageUrl
    ): string {
        if (!$this->isHttpsUrl($headerImageUrl)) {
            throw new \InvalidArgumentException('WhatsApp template header image must use a public HTTPS URL.');
        }

        return $this->sendTemplateMessage(
            $recipient,
            $templateName,
            $language,
            $bodyParameters,
            $headerImageUrl
        );
    }

    /**
     * @param array<int, string> $bodyParameters
     */
    private function sendTemplateMessage(
        string $recipient,
        string $templateName,
        string $language,
        array $bodyParameters,
        ?string $headerImageUrl = null
    ): string {
        if (!preg_match('/^[a-z0-9_]+$/', $templateName) || trim($language) === '' || $bodyParameters === []) {
            throw new \InvalidArgumentException('A valid WhatsApp template name, language, and body parameters are required.');
        }

        $parameters = [];
        foreach (array_values($bodyParameters) as $parameter) {
            if (!is_string($parameter) || trim($parameter) === '') {
                throw new \InvalidArgumentException('WhatsApp template body parameters must be non-empty strings.');
            }

            $parameters[] = [
                'type' => 'text',
                'text' => $parameter,
            ];
        }

        $components = [];
        if ($headerImageUrl !== null) {
            $components[] = [
                'type' => 'header',
                'parameters' => [[
                    'type' => 'image',
                    'image' => ['link' => $headerImageUrl],
                ]],
            ];
        }
        $components[] = [
            'type' => 'body',
            'parameters' => $parameters,
        ];

        return $this->send([
            'messaging_product' => 'whatsapp',
            'to' => app(WhatsAppPhoneNumber::class)->graphRecipient($recipient),
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => ['code' => $language],
                'components' => $components,
            ],
        ]);
    }

    public function sendImage(string $recipient, string $imageUrl, string $caption): string
    {
        return $this->send([
            'messaging_product' => 'whatsapp',
            'to' => app(WhatsAppPhoneNumber::class)->graphRecipient($recipient),
            'type' => 'image',
            'image' => [
                'link' => $imageUrl,
                'caption' => $caption,
            ],
        ]);
    }

    /**
     * @return array{contents: string, mime_type: string}
     */
    public function downloadMedia(string $mediaId): array
    {
        if ($mediaId === '' || strlen($mediaId) > 200) {
            throw new \InvalidArgumentException('A valid WhatsApp media ID is required.');
        }

        $accessToken = $this->accessToken();
        $version = $this->apiVersion();
        $metadataResponse = $this->request($accessToken)->get(
            sprintf('https://graph.facebook.com/%s/%s', $version, rawurlencode($mediaId))
        );
        $metadataResponse->throw();

        $mediaUrl = $metadataResponse->json('url');
        $mimeType = $metadataResponse->json('mime_type');
        if (!is_string($mediaUrl) || !$this->isTrustedMediaUrl($mediaUrl)) {
            throw new RuntimeException('WhatsApp returned an invalid media download URL.');
        }

        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Only JPEG, PNG, and WebP customer images are supported.');
        }

        $mediaResponse = $this->request($accessToken)->get($mediaUrl);
        $mediaResponse->throw();
        $contents = $mediaResponse->body();
        if ($contents === '' || strlen($contents) > 5 * 1024 * 1024) {
            throw new RuntimeException('Customer image is empty or exceeds the 5 MB processing limit.');
        }

        $detectedMimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if ($detectedMimeType !== $mimeType) {
            throw new RuntimeException('WhatsApp image MIME type did not match its file contents.');
        }

        return [
            'contents' => $contents,
            'mime_type' => $mimeType,
        ];
    }

    public function sendUploadedImage(
        string $recipient,
        string $contents,
        string $mimeType,
        string $caption
    ): string {
        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \InvalidArgumentException('Unsupported image MIME type for WhatsApp.');
        }

        $accessToken = $this->accessToken();
        $phoneNumberId = $this->phoneNumberId();
        $filename = match ($mimeType) {
            'image/png' => 'reference.png',
            'image/webp' => 'reference.webp',
            default => 'reference.jpg',
        };
        $mediaResponse = Http::acceptJson()
            ->withToken($accessToken)
            ->timeout(20)
            ->attach('file', $contents, $filename, ['Content-Type' => $mimeType])
            ->post($this->apiUrl($phoneNumberId.'/media'), [
                'messaging_product' => 'whatsapp',
                'type' => $mimeType,
            ]);
        $mediaResponse->throw();

        $mediaId = $mediaResponse->json('id');
        if (!is_string($mediaId) || $mediaId === '') {
            throw new RuntimeException('WhatsApp media upload response did not contain a media ID.');
        }

        return $this->send([
            'messaging_product' => 'whatsapp',
            'to' => app(WhatsAppPhoneNumber::class)->graphRecipient($recipient),
            'type' => 'image',
            'image' => [
                'id' => $mediaId,
                'caption' => $caption,
            ],
        ]);
    }

    private function send(array $payload): string
    {
        $response = $this->request($this->accessToken())
            ->post($this->apiUrl($this->phoneNumberId().'/messages'), $payload);
        $response->throw();

        $messageId = $response->json('messages.0.id');
        if (!is_string($messageId) || $messageId === '') {
            throw new RuntimeException('WhatsApp Cloud API response did not contain a message ID.');
        }

        return $messageId;
    }

    private function request(string $accessToken): PendingRequest
    {
        return Http::acceptJson()
            ->withToken($accessToken)
            ->timeout(20);
    }

    private function accessToken(): string
    {
        $accessToken = (string) config('services.whatsapp.access_token');
        if ($accessToken === '') {
            throw new RuntimeException('WhatsApp Cloud API access token is not configured.');
        }

        return $accessToken;
    }

    private function phoneNumberId(): string
    {
        $phoneNumberId = (string) config('services.whatsapp.phone_number_id');
        if ($phoneNumberId === '') {
            throw new RuntimeException('WhatsApp Cloud API phone number ID is not configured.');
        }

        return $phoneNumberId;
    }

    private function apiVersion(): string
    {
        return trim((string) config('services.whatsapp.api_version', 'v27.0'), '/');
    }

    private function apiUrl(string $path): string
    {
        return sprintf(
            'https://graph.facebook.com/%s/%s',
            $this->apiVersion(),
            $path
        );
    }

    private function isTrustedMediaUrl(string $mediaUrl): bool
    {
        $parts = parse_url($mediaUrl);
        $host = strtolower((string) ($parts['host'] ?? ''));

        return ($parts['scheme'] ?? null) === 'https'
            && isset($parts['host'])
            && (str_ends_with($host, '.fbsbx.com')
                || $host === 'fbsbx.com'
                || str_ends_with($host, '.fbcdn.net')
                || $host === 'fbcdn.net');
    }

    private function isHttpsUrl(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $isPrivateAddress = filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;

        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && isset($parts['host'])
            && $host !== 'localhost'
            && !str_ends_with($host, '.localhost')
            && !str_ends_with($host, '.local')
            && !$isPrivateAddress
            && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}
