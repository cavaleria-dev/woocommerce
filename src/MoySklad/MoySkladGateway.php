<?php

declare(strict_types=1);

namespace WcMs\MoySklad;

interface MoySkladGateway
{
    /** @return list<array<string, mixed>> */
    public function findCounterpartiesByPhone(string $phone): array;

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function createCounterparty(array $payload): array;

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function createCustomerOrder(array $payload): array;

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function updateCustomerOrder(string $href, array $payload): array;
}
