<?php

declare(strict_types=1);

namespace WcMs\Woo;

interface WooCatalogGateway
{
    /** @return list<array<string, mixed>> */
    public function listCatalogItems(): array;

    /** @return array<string, mixed> */
    public function updateStock(int $productId, ?int $variationId, int $quantity): array;
}
