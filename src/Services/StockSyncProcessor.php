<?php

declare(strict_types=1);

namespace WcMs\Services;

use WcMs\MoySklad\MoySkladCatalogGateway;
use WcMs\Repositories\ProductMappingRepository;
use WcMs\Repositories\SiteStockWarehouseRepository;
use WcMs\Repositories\StockSyncLogRepository;
use WcMs\Woo\WooCatalogGateway;

final class StockSyncProcessor
{
    public function __construct(
        private ProductMappingRepository $mappings,
        private SiteStockWarehouseRepository $warehouses,
        private StockSyncLogRepository $stockLogs,
        private MoySkladCatalogGateway $moySklad,
        private WooCatalogGateway $woo
    ) {
    }

    /** @param array<string, mixed> $siteSettings @return array<string, int> */
    public function sync(int $siteId, array $siteSettings): array
    {
        $filter = ProductFilter::fromSiteSettings($siteSettings)->toGatewayFilter();
        $storeHrefs = $this->warehouses->hrefsForSite($siteId);
        if ($storeHrefs === []) {
            throw new \RuntimeException('Выберите хотя бы один склад МойСклад для остатков');
        }

        $stockRows = $this->moySklad->listStockByProductFilterAndStores($filter, $storeHrefs);
        $stockByHref = $this->stockByHref($stockRows);
        $buffer = max(0, (int) ($siteSettings['stock_safety_buffer'] ?? 0));
        $summary = ['updated' => 0, 'skipped' => 0, 'errors' => 0];

        foreach ($this->mappings->allMatchedForSite($siteId) as $mapping) {
            $href = (string) ($mapping['ms_assortment_href'] ?? '');
            if ($href === '' || !array_key_exists($href, $stockByHref)) {
                $summary['skipped']++;
                continue;
            }

            $quantity = max(0, (int) floor($stockByHref[$href] - $buffer));
            try {
                $this->woo->updateStock((int) $mapping['wc_product_id'], $this->nullableInt($mapping['wc_variation_id'] ?? null), $quantity);
                $this->mappings->markStockExported((int) $mapping['id'], $quantity);
                $this->stockLogs->log([
                    'site_id' => $siteId,
                    'ms_product_id' => $mapping['ms_product_id'] ?? null,
                    'ms_variant_id' => $mapping['ms_variant_id'] ?? null,
                    'wc_product_id' => $mapping['wc_product_id'] ?? null,
                    'wc_variation_id' => $mapping['wc_variation_id'] ?? null,
                    'previous_quantity' => $mapping['last_exported_stock'] ?? null,
                    'new_quantity' => $quantity,
                    'status' => 'success',
                ]);
                $summary['updated']++;
            } catch (\Throwable $exception) {
                $this->stockLogs->log([
                    'site_id' => $siteId,
                    'ms_product_id' => $mapping['ms_product_id'] ?? null,
                    'ms_variant_id' => $mapping['ms_variant_id'] ?? null,
                    'wc_product_id' => $mapping['wc_product_id'] ?? null,
                    'wc_variation_id' => $mapping['wc_variation_id'] ?? null,
                    'previous_quantity' => $mapping['last_exported_stock'] ?? null,
                    'new_quantity' => $quantity,
                    'status' => 'error',
                    'error_message' => $exception->getMessage(),
                ]);
                $summary['errors']++;
            }
        }

        return $summary;
    }

    /** @param list<array<string, mixed>> $rows @return array<string, float> */
    private function stockByHref(array $rows): array
    {
        $stock = [];
        foreach ($rows as $row) {
            $href = (string) ($row['meta']['href'] ?? '');
            if ($href === '') {
                continue;
            }
            $stock[$href] = ($stock[$href] ?? 0.0) + (float) ($row['quantity'] ?? 0);
        }

        return $stock;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || (int) $value <= 0) {
            return null;
        }

        return (int) $value;
    }
}
