<?php

declare(strict_types=1);

namespace WcMs\Woo;

final class WebhookVerifier
{
    public static function isValid(string $payload, string $secret, string $signature): bool
    {
        if ($secret === '' || $signature === '') {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $payload, $secret, true));

        return hash_equals($expected, trim($signature));
    }
}
