<?php

namespace App\Services\WhatsApp;

class WhatsAppPhoneNumber
{
    public function normalize(?string $phoneNumber): ?string
    {
        if ($phoneNumber === null || trim($phoneNumber) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phoneNumber);

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return null;
        }

        return '+'.$digits;
    }

    public function graphRecipient(string $phoneNumber): string
    {
        $normalized = $this->normalize($phoneNumber);

        if ($normalized === null) {
            throw new \InvalidArgumentException('A valid WhatsApp recipient number is required.');
        }

        return substr($normalized, 1);
    }
}
