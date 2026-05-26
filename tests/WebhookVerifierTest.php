<?php

declare(strict_types=1);

namespace WcMs\Tests;

use WcMs\Woo\WebhookVerifier;

final class WebhookVerifierTest extends TestCase
{
    public function testValidatesWooCommerceSha256Signature(): void
    {
        $payload = '{"id":123,"status":"processing"}';
        $secret = 'secret-value';
        $signature = base64_encode(hash_hmac('sha256', $payload, $secret, true));

        $this->assertTrue(WebhookVerifier::isValid($payload, $secret, $signature));
    }

    public function testRejectsWrongSignature(): void
    {
        $payload = '{"id":123,"status":"processing"}';

        $this->assertFalse(WebhookVerifier::isValid($payload, 'secret-value', 'wrong-signature'));
    }

    public function testRejectsMissingSecret(): void
    {
        $payload = '{"id":123,"status":"processing"}';
        $signature = base64_encode(hash_hmac('sha256', $payload, 'secret-value', true));

        $this->assertFalse(WebhookVerifier::isValid($payload, '', $signature));
    }
}
