<?php

declare(strict_types=1);

namespace WcMs\Repositories;

use PDO;

final class ProductMappingRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function allMatchedForSite(int $siteId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM product_mappings
            WHERE site_id = :site_id
              AND match_status IN ("auto_matched", "manual_matched")
              AND wc_product_id IS NOT NULL
              AND ms_assortment_href IS NOT NULL
            ORDER BY id'
        );
        $stmt->execute(['site_id' => $siteId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function deleteAutoForSite(int $siteId): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM product_mappings
            WHERE site_id = :site_id
              AND match_status IN ("auto_matched", "not_found", "conflict")'
        );
        $stmt->execute(['site_id' => $siteId]);
    }

    /** @return list<array<string, mixed>> */
    public function recentForSite(int $siteId, int $limit = 20): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_mappings WHERE site_id = :site_id ORDER BY id DESC LIMIT :limit');
        $stmt->bindValue('site_id', $siteId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param array<string, mixed> $data */
    public function saveManual(int $siteId, array $data): int
    {
        $wcProductId = (int) ($data['wc_product_id'] ?? 0);
        if ($wcProductId <= 0) {
            throw new \RuntimeException('Укажите WooCommerce product_id');
        }

        $href = trim((string) ($data['ms_assortment_href'] ?? ''));
        if ($href === '') {
            throw new \RuntimeException('Укажите href товара или модификации МойСклад');
        }

        $type = trim((string) ($data['ms_assortment_type'] ?? 'product'));
        if (!in_array($type, ['product', 'variant', 'service'], true)) {
            $type = 'product';
        }

        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO product_mappings
            (site_id, ms_product_id, ms_variant_id, ms_name, ms_article, ms_code, ms_external_code, ms_assortment_href, ms_assortment_type,
             wc_product_id, wc_variation_id, wc_name, wc_sku, match_key, match_status, created_at, updated_at)
            VALUES
            (:site_id, :ms_product_id, :ms_variant_id, :ms_name, :ms_article, :ms_code, :ms_external_code, :ms_assortment_href, :ms_assortment_type,
             :wc_product_id, :wc_variation_id, :wc_name, :wc_sku, :match_key, "manual_matched", :created_at, :updated_at)'
        );
        $stmt->execute([
            'site_id' => $siteId,
            'ms_product_id' => trim((string) ($data['ms_product_id'] ?? '')),
            'ms_variant_id' => trim((string) ($data['ms_variant_id'] ?? '')),
            'ms_name' => trim((string) ($data['ms_name'] ?? '')),
            'ms_article' => trim((string) ($data['ms_article'] ?? '')),
            'ms_code' => trim((string) ($data['ms_code'] ?? '')),
            'ms_external_code' => trim((string) ($data['ms_external_code'] ?? '')),
            'ms_assortment_href' => $href,
            'ms_assortment_type' => $type,
            'wc_product_id' => $wcProductId,
            'wc_variation_id' => trim((string) ($data['wc_variation_id'] ?? '')) === '' ? null : (int) $data['wc_variation_id'],
            'wc_name' => trim((string) ($data['wc_name'] ?? '')),
            'wc_sku' => trim((string) ($data['wc_sku'] ?? '')),
            'match_key' => trim((string) ($data['match_key'] ?? $data['wc_sku'] ?? '')),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $msItem @param array<string, mixed>|null $wooItem */
    public function saveAutoMatch(int $siteId, array $msItem, ?array $wooItem, string $status, string $matchKey): int
    {
        if (!in_array($status, ['auto_matched', 'not_found', 'conflict'], true)) {
            throw new \RuntimeException('Некорректный статус сопоставления товара');
        }

        $meta = is_array($msItem['meta'] ?? null) ? $msItem['meta'] : [];
        $type = (string) ($meta['type'] ?? 'product');
        if (!in_array($type, ['product', 'variant', 'service'], true)) {
            $type = 'product';
        }
        $href = (string) ($meta['href'] ?? '');
        $id = $this->idFromHref($href);
        $productHref = (string) ($msItem['product']['meta']['href'] ?? '');
        $productId = $type === 'variant' ? $this->idFromHref($productHref) : $id;
        $variantId = $type === 'variant' ? $id : '';

        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO product_mappings
            (site_id, ms_product_id, ms_variant_id, ms_name, ms_article, ms_code, ms_external_code, ms_assortment_href, ms_assortment_type,
             wc_product_id, wc_variation_id, wc_name, wc_sku, match_key, match_status, created_at, updated_at)
            VALUES
            (:site_id, :ms_product_id, :ms_variant_id, :ms_name, :ms_article, :ms_code, :ms_external_code, :ms_assortment_href, :ms_assortment_type,
             :wc_product_id, :wc_variation_id, :wc_name, :wc_sku, :match_key, :match_status, :created_at, :updated_at)'
        );
        $stmt->execute([
            'site_id' => $siteId,
            'ms_product_id' => $productId,
            'ms_variant_id' => $variantId,
            'ms_name' => (string) ($msItem['name'] ?? ''),
            'ms_article' => (string) ($msItem['article'] ?? ''),
            'ms_code' => (string) ($msItem['code'] ?? ''),
            'ms_external_code' => (string) ($msItem['externalCode'] ?? $msItem['external_code'] ?? ''),
            'ms_assortment_href' => $href,
            'ms_assortment_type' => $type,
            'wc_product_id' => $wooItem === null ? null : (int) ($wooItem['product_id'] ?? 0),
            'wc_variation_id' => $wooItem === null || empty($wooItem['variation_id']) ? null : (int) $wooItem['variation_id'],
            'wc_name' => $wooItem === null ? '' : (string) ($wooItem['name'] ?? ''),
            'wc_sku' => $wooItem === null ? '' : (string) ($wooItem['sku'] ?? ''),
            'match_key' => $matchKey,
            'match_status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function markStockExported(int $mappingId, float $quantity): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE product_mappings
            SET last_exported_stock = :last_exported_stock, last_stock_synced_at = :last_stock_synced_at, updated_at = :updated_at
            WHERE id = :id'
        );
        $now = date('Y-m-d H:i:s');
        $stmt->execute([
            'last_exported_stock' => $quantity,
            'last_stock_synced_at' => $now,
            'updated_at' => $now,
            'id' => $mappingId,
        ]);
    }

    private function idFromHref(string $href): string
    {
        $href = trim($href);
        if ($href === '') {
            return '';
        }
        $parts = explode('/', rtrim($href, '/'));

        return (string) end($parts);
    }
}
