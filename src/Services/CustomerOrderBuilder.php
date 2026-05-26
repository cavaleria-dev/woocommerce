<?php

declare(strict_types=1);

namespace WcMs\Services;

final class CustomerOrderBuilder
{
    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $siteSettings
     * @param array<string, mixed> $agent
     * @param list<array<string, mixed>> $productMappings
     * @param list<array<string, mixed>> $fieldMappings
     * @return array<string, mixed>
     */
    public function build(array $order, array $siteSettings, array $agent, array $productMappings, ?string $statusHref, array $fieldMappings): array
    {
        $payload = [
            'name' => 'WC #' . (string) ($order['number'] ?? $order['id'] ?? ''),
            'description' => $this->description($order),
            'agent' => $this->metaFromHref((string) ($agent['meta']['href'] ?? ''), 'counterparty'),
            'positions' => $this->positions($order, $siteSettings, $productMappings),
        ];

        if (!empty($siteSettings['default_organization_href'])) {
            $payload['organization'] = $this->metaFromHref((string) $siteSettings['default_organization_href'], 'organization');
        }

        if (!empty($siteSettings['default_store_href'])) {
            $payload['store'] = $this->metaFromHref((string) $siteSettings['default_store_href'], 'store');
        }

        if ($statusHref !== null && $statusHref !== '') {
            $payload['state'] = $this->metaFromHref($statusHref, 'state');
        }

        $attributes = $this->attributes($order, $fieldMappings);
        if ($attributes !== []) {
            $payload['attributes'] = $attributes;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $siteSettings
     * @param list<array<string, mixed>> $productMappings
     * @return list<array<string, mixed>>
     */
    private function positions(array $order, array $siteSettings, array $productMappings): array
    {
        $positions = [];
        foreach (($order['line_items'] ?? []) as $line) {
            if (!is_array($line)) {
                continue;
            }
            $mapping = $this->findMapping($line, $productMappings);
            if ($mapping === null) {
                throw new \RuntimeException('Нет сопоставления товара WooCommerce product_id=' . ($line['product_id'] ?? '') . ', variation_id=' . ($line['variation_id'] ?? ''));
            }

            $quantity = max(1.0, (float) ($line['quantity'] ?? 1));
            $positions[] = [
                'quantity' => $quantity,
                'price' => $this->lineUnitPrice($line, (string) ($siteSettings['price_source'] ?? 'woo_line_total'), $quantity),
                'assortment' => $this->metaFromHref((string) $mapping['ms_assortment_href'], (string) ($mapping['ms_assortment_type'] ?? 'product')),
            ];
        }

        $deliveryMode = (string) ($siteSettings['delivery_mode'] ?? 'comment_only');
        $deliveryHref = (string) ($siteSettings['delivery_service_href'] ?? '');
        $deliveryTotal = $this->shippingTotal($order);
        if ($deliveryMode === 'service_position' && $deliveryHref !== '' && $deliveryTotal > 0) {
            $positions[] = [
                'quantity' => 1,
                'price' => $this->moneyToMinor($deliveryTotal),
                'assortment' => $this->metaFromHref($deliveryHref, 'service'),
            ];
        }

        return $positions;
    }

    /** @param array<string, mixed> $line @param list<array<string, mixed>> $productMappings */
    private function findMapping(array $line, array $productMappings): ?array
    {
        $productId = (int) ($line['product_id'] ?? 0);
        $variationId = (int) ($line['variation_id'] ?? 0);
        foreach ($productMappings as $mapping) {
            if ((int) ($mapping['wc_product_id'] ?? 0) !== $productId) {
                continue;
            }
            $mappedVariation = (int) ($mapping['wc_variation_id'] ?? 0);
            if ($variationId > 0 && $mappedVariation === $variationId) {
                return $mapping;
            }
            if ($variationId === 0 && $mappedVariation === 0) {
                return $mapping;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $line */
    private function lineUnitPrice(array $line, string $priceSource, float $quantity): int
    {
        $field = $priceSource === 'woo_subtotal' ? 'subtotal' : 'total';
        $total = (float) str_replace(',', '.', (string) ($line[$field] ?? $line['total'] ?? '0'));

        return $this->moneyToMinor($total / $quantity);
    }

    private function moneyToMinor(float $value): int
    {
        return (int) round($value * 100);
    }

    /** @param array<string, mixed> $order */
    private function shippingTotal(array $order): float
    {
        $total = 0.0;
        foreach (($order['shipping_lines'] ?? []) as $line) {
            if (is_array($line)) {
                $total += (float) str_replace(',', '.', (string) ($line['total'] ?? '0'));
            }
        }

        return $total;
    }

    /** @param array<string, mixed> $order @param list<array<string, mixed>> $fieldMappings @return list<array<string, mixed>> */
    private function attributes(array $order, array $fieldMappings): array
    {
        $attributes = [];
        foreach ($fieldMappings as $mapping) {
            $value = $this->getPath($order, (string) $mapping['source_field']);
            if ($value === null || $value === '') {
                continue;
            }
            $attributes[] = [
                'meta' => [
                    'href' => (string) $mapping['target_field'],
                    'type' => 'attributemetadata',
                    'mediaType' => 'application/json',
                ],
                'value' => (string) $value,
            ];
        }

        return $attributes;
    }

    /** @param array<string, mixed> $data */
    private function getPath(array $data, string $path): mixed
    {
        $current = $data;
        foreach (explode('.', $path) as $part) {
            if (!is_array($current) || !array_key_exists($part, $current)) {
                return null;
            }
            $current = $current[$part];
        }

        return is_scalar($current) ? $current : null;
    }

    /** @return array{meta: array{href: string, type: string, mediaType: string}} */
    private function metaFromHref(string $href, string $type): array
    {
        if ($href === '') {
            throw new \RuntimeException('Пустая ссылка МойСклад для типа ' . $type);
        }

        return ['meta' => ['href' => $href, 'type' => $type, 'mediaType' => 'application/json']];
    }

    /** @param array<string, mixed> $order */
    private function description(array $order): string
    {
        $parts = ['WooCommerce order #' . (string) ($order['number'] ?? $order['id'] ?? '')];
        $note = trim((string) ($order['customer_note'] ?? ''));
        if ($note !== '') {
            $parts[] = $note;
        }

        return implode("\n", $parts);
    }
}
