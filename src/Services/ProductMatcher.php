<?php

declare(strict_types=1);

namespace WcMs\Services;

use WcMs\MoySklad\MoySkladCatalogGateway;
use WcMs\Repositories\ProductMappingRepository;
use WcMs\Woo\WooCatalogGateway;

final class ProductMatcher
{
    public function __construct(
        private ProductMappingRepository $mappings,
        private MoySkladCatalogGateway $moySklad,
        private WooCatalogGateway $woo
    ) {
    }

    /** @param array<string, mixed> $siteSettings @return array<string, int> */
    public function sync(int $siteId, array $siteSettings): array
    {
        $filter = ProductFilter::fromSiteSettings($siteSettings)->toGatewayFilter();
        $msItems = $this->moySklad->listAssortmentsByProductFilter($filter);
        $wooItems = $this->woo->listCatalogItems();

        $wcField = (string) ($siteSettings['product_match_wc_field'] ?? 'sku');
        $msField = (string) ($siteSettings['product_match_ms_field'] ?? 'article');
        $wcMetaKey = trim((string) ($siteSettings['product_match_wc_meta_key'] ?? ''));
        $msAttributeHref = trim((string) ($siteSettings['product_match_ms_attribute_href'] ?? ''));

        $wooIndex = $this->buildWooIndex($wooItems, $wcField, $wcMetaKey);
        $this->mappings->deleteAutoForSite($siteId);

        $summary = ['total_ms' => count($msItems), 'matched' => 0, 'conflicts' => 0, 'not_found' => 0, 'skipped' => 0];
        foreach ($msItems as $msItem) {
            $key = $this->normalize($this->msValue($msItem, $msField, $msAttributeHref));
            if ($key === '') {
                $this->mappings->saveAutoMatch($siteId, $msItem, null, 'not_found', '');
                $summary['not_found']++;
                continue;
            }

            $matches = $wooIndex[$key] ?? [];
            if (count($matches) === 1) {
                $this->mappings->saveAutoMatch($siteId, $msItem, $matches[0], 'auto_matched', $key);
                $summary['matched']++;
                continue;
            }

            if (count($matches) > 1) {
                $this->mappings->saveAutoMatch($siteId, $msItem, null, 'conflict', $key);
                $summary['conflicts']++;
                continue;
            }

            $this->mappings->saveAutoMatch($siteId, $msItem, null, 'not_found', $key);
            $summary['not_found']++;
        }

        return $summary;
    }

    /**
     * @param list<array<string, mixed>> $wooItems
     * @return array<string, list<array<string, mixed>>>
     */
    private function buildWooIndex(array $wooItems, string $field, string $metaKey): array
    {
        $index = [];
        foreach ($wooItems as $item) {
            $key = $this->normalize($this->wooValue($item, $field, $metaKey));
            if ($key === '') {
                continue;
            }
            $index[$key] ??= [];
            $index[$key][] = $item;
        }

        return $index;
    }

    /** @param array<string, mixed> $item */
    private function msValue(array $item, string $field, string $attributeHref): string
    {
        if ($field === 'external_code') {
            return (string) ($item['externalCode'] ?? $item['external_code'] ?? '');
        }
        if ($field === 'attribute') {
            return $this->attributeValue($item, $attributeHref);
        }

        return (string) ($item[$field] ?? '');
    }

    /** @param array<string, mixed> $item */
    private function wooValue(array $item, string $field, string $metaKey): string
    {
        if ($field === 'meta') {
            foreach (($item['meta_data'] ?? []) as $meta) {
                if (is_array($meta) && (string) ($meta['key'] ?? '') === $metaKey) {
                    return is_scalar($meta['value'] ?? null) ? (string) $meta['value'] : '';
                }
            }

            return '';
        }

        return (string) ($item[$field] ?? '');
    }

    /** @param array<string, mixed> $item */
    private function attributeValue(array $item, string $attributeHref): string
    {
        if ($attributeHref === '') {
            return '';
        }

        foreach (($item['attributes'] ?? []) as $attribute) {
            if (!is_array($attribute)) {
                continue;
            }
            if ((string) ($attribute['meta']['href'] ?? '') === $attributeHref) {
                return is_scalar($attribute['value'] ?? null) ? (string) $attribute['value'] : '';
            }
        }

        return '';
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
