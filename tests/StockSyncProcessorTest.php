<?php

declare(strict_types=1);

namespace WcMs\Tests;

use PDO;
use WcMs\MoySklad\MoySkladCatalogGateway;
use WcMs\Repositories\ProductMappingRepository;
use WcMs\Repositories\SiteStockWarehouseRepository;
use WcMs\Repositories\StockSyncLogRepository;
use WcMs\Services\StockSyncProcessor;
use WcMs\Woo\WooCatalogGateway;

final class StockSyncProcessorTest extends TestCase
{
    private PDO $pdo;

    public function setUp(): void
    {
        parent::setUp();
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE product_mappings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                ms_product_id TEXT NULL,
                ms_variant_id TEXT NULL,
                ms_name TEXT NULL,
                ms_article TEXT NULL,
                ms_code TEXT NULL,
                ms_external_code TEXT NULL,
                ms_assortment_href TEXT NULL,
                ms_assortment_type TEXT NULL,
                wc_product_id INTEGER NULL,
                wc_variation_id INTEGER NULL,
                wc_name TEXT NULL,
                wc_sku TEXT NULL,
                match_key TEXT NULL,
                match_status TEXT NOT NULL DEFAULT "not_found",
                last_exported_stock REAL NULL,
                last_stock_synced_at TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            );
            CREATE TABLE site_stock_warehouses (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                ms_store_href TEXT NOT NULL,
                ms_store_name TEXT NULL,
                sort_order INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            );
            CREATE TABLE stock_sync_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                ms_product_id TEXT NULL,
                ms_variant_id TEXT NULL,
                wc_product_id INTEGER NULL,
                wc_variation_id INTEGER NULL,
                previous_quantity REAL NULL,
                new_quantity REAL NULL,
                status TEXT NOT NULL,
                error_message TEXT NULL,
                synced_at TEXT NULL,
                created_at TEXT NOT NULL
            )'
        );
    }

    public function testExportsRoundedStockFromSelectedWarehousesOnly(): void
    {
        $mappings = new ProductMappingRepository($this->pdo);
        $mappings->saveAutoMatch(3, [
            'meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/product/ms-1', 'type' => 'product'],
            'name' => 'Boots',
            'article' => 'SKU-1',
        ], ['product_id' => 50, 'variation_id' => null, 'name' => 'Boots', 'sku' => 'SKU-1'], 'auto_matched', 'sku-1');

        $warehouses = new SiteStockWarehouseRepository($this->pdo);
        $warehouses->replaceForSite(3, [
            ['ms_store_href' => 'https://store/1', 'ms_store_name' => 'Main'],
            ['ms_store_href' => 'https://store/2', 'ms_store_name' => 'Outlet'],
        ]);

        $moySklad = new FakeMoySkladCatalog([
            [
                'meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/product/ms-1', 'type' => 'product'],
                'quantity' => 4.9,
            ],
        ]);
        $woo = new FakeWooCatalog([]);

        $summary = (new StockSyncProcessor(
            $mappings,
            $warehouses,
            new StockSyncLogRepository($this->pdo),
            $moySklad,
            $woo
        ))->sync(3, [
            'product_filter_attribute_href' => 'https://attr/site',
            'product_filter_flag_value' => 'true',
            'stock_safety_buffer' => '1',
        ]);

        $this->assertSame(1, $summary['updated']);
        $this->assertSame(['https://store/1', 'https://store/2'], $moySklad->lastStoreHrefs);
        $this->assertSame(3, $woo->stockUpdates[0]['quantity']);
        $this->assertSame(50, $woo->stockUpdates[0]['product_id']);
    }

    public function testRequiresWarehouseSelection(): void
    {
        try {
            (new StockSyncProcessor(
                new ProductMappingRepository($this->pdo),
                new SiteStockWarehouseRepository($this->pdo),
                new StockSyncLogRepository($this->pdo),
                new FakeMoySkladCatalog([]),
                new FakeWooCatalog([])
            ))->sync(3, [
                'product_filter_attribute_href' => 'https://attr/site',
                'product_filter_flag_value' => 'true',
            ]);
        } catch (\RuntimeException $exception) {
            $this->assertSame('Выберите хотя бы один склад МойСклад для остатков', $exception->getMessage());
            return;
        }

        throw new \RuntimeException('Expected stock sync to require warehouses');
    }
}
