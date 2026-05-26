<?php

declare(strict_types=1);

namespace WcMs\Support;

final class PhoneNormalizer
{
    public static function normalize(?string $phone): string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return '';
        }

        $phone = preg_replace('/\s*(доб\.?|доб|ext\.?|extension)\s*\d+.*$/iu', '', $phone) ?? $phone;
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 11 && str_starts_with($digits, '8')) {
            return '7' . substr($digits, 1);
        }

        if (strlen($digits) === 10) {
            return '7' . $digits;
        }

        return $digits;
    }
}
