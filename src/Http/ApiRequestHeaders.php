<?php

declare(strict_types=1);

namespace WcMs\Http;

final class ApiRequestHeaders
{
    /** @return list<string> */
    public static function moySklad(string $token, bool $hasJsonBody): array
    {
        $headers = [
            'Authorization: Bearer ' . $token,
            'Accept-Encoding: gzip',
            'Accept-Language: ru',
        ];

        if ($hasJsonBody) {
            $headers[] = 'Content-Type: application/json';
        }

        return $headers;
    }

    /** @return list<string> */
    public static function wooCommerce(bool $hasJsonBody): array
    {
        $headers = ['Accept: application/json'];
        if ($hasJsonBody) {
            $headers[] = 'Content-Type: application/json';
        }

        return $headers;
    }
}
