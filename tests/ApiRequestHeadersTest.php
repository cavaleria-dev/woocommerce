<?php

declare(strict_types=1);

namespace WcMs\Tests;

use WcMs\Http\ApiRequestHeaders;

final class ApiRequestHeadersTest extends TestCase
{
    public function testMoySkladGetHeadersUseRequiredGzipWithoutContentType(): void
    {
        $headers = ApiRequestHeaders::moySklad('token-123', false);

        $this->assertTrue(in_array('Authorization: Bearer token-123', $headers, true));
        $this->assertFalse(in_array('Accept: application/json', $headers, true));
        $this->assertTrue(in_array('Accept-Encoding: gzip', $headers, true));
        $this->assertTrue(in_array('Accept-Language: ru', $headers, true));
        $this->assertFalse(in_array('Content-Type: application/json;charset=utf-8', $headers, true));
        $this->assertFalse(in_array('Content-Type: application/json; charset=utf-8', $headers, true));
    }

    public function testMoySkladJsonHeadersUsePlainApplicationJson(): void
    {
        $headers = ApiRequestHeaders::moySklad('token-123', true);

        $this->assertTrue(in_array('Content-Type: application/json', $headers, true));
        $this->assertFalse(in_array('Content-Type: application/json;charset=utf-8', $headers, true));
        $this->assertFalse(in_array('Content-Type: application/json; charset=utf-8', $headers, true));
    }

    public function testWooCommerceGetHeadersDoNotSendContentTypeWithoutBody(): void
    {
        $headers = ApiRequestHeaders::wooCommerce(false);

        $this->assertSame(['Accept: application/json'], $headers);
    }

    public function testWooCommerceJsonHeadersUsePlainApplicationJson(): void
    {
        $headers = ApiRequestHeaders::wooCommerce(true);

        $this->assertSame(['Accept: application/json', 'Content-Type: application/json'], $headers);
    }
}
