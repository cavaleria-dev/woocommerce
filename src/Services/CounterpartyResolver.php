<?php

declare(strict_types=1);

namespace WcMs\Services;

use WcMs\MoySklad\MoySkladGateway;
use WcMs\Support\PhoneNormalizer;

final class CounterpartyResolver
{
    public function __construct(private MoySkladGateway $moySklad)
    {
    }

    /** @param array<string, mixed> $order @return array<string, mixed> */
    public function resolve(array $order): array
    {
        $billing = is_array($order['billing'] ?? null) ? $order['billing'] : [];
        $phone = PhoneNormalizer::normalize((string) ($billing['phone'] ?? ''));

        if ($phone !== '') {
            foreach ($this->moySklad->findCounterpartiesByPhone($phone) as $candidate) {
                if ($this->candidateMatchesPhone($candidate, $phone)) {
                    return $candidate;
                }
            }
        }

        return $this->moySklad->createCounterparty([
            'name' => $this->buildName($billing, $phone),
            'phone' => $phone,
            'email' => trim((string) ($billing['email'] ?? '')),
            'description' => 'Создано автоматически из заказа WooCommerce',
        ]);
    }

    /** @param array<string, mixed> $candidate */
    private function candidateMatchesPhone(array $candidate, string $phone): bool
    {
        foreach (['phone', 'fax'] as $field) {
            if (PhoneNormalizer::normalize((string) ($candidate[$field] ?? '')) === $phone) {
                return true;
            }
        }

        foreach (($candidate['contactpersons']['rows'] ?? []) as $contact) {
            if (is_array($contact) && PhoneNormalizer::normalize((string) ($contact['phone'] ?? '')) === $phone) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $billing */
    private function buildName(array $billing, string $phone): string
    {
        $company = trim((string) ($billing['company'] ?? ''));
        if ($company !== '') {
            return $company;
        }

        $name = trim(trim((string) ($billing['first_name'] ?? '')) . ' ' . trim((string) ($billing['last_name'] ?? '')));
        if ($name !== '') {
            return $name;
        }

        $email = trim((string) ($billing['email'] ?? ''));

        return 'WooCommerce клиент ' . ($phone !== '' ? $phone : ($email !== '' ? $email : date('Y-m-d H:i:s')));
    }
}
