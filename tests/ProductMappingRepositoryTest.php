<?php

declare(strict_types=1);

namespace WcMs\Tests;

use PDO;
use WcMs\Repositories\ProductMappingRepository;

final class ProductMappingRepositoryTest extends TestCase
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
            )'
        );
    }

    public function testSaveManualCreatesMappingAvailableForOrders(): void
    {
        $repository = new ProductMappingRepository($this->pdo);

        $repository->saveManual(2, [
            'wc_product_id' => '50',
            'wc_variation_id' => '',
            'wc_name' => 'Boots',
            'wc_sku' => 'SKU-50',
            'ms_name' => 'Ботинки',
            'ms_article' => 'ART-50',
            'ms_assortment_href' => 'https://product/50',
            'ms_assortment_type' => 'product',
        ]);

        $rows = $repository->allMatchedForSite(2);
        $this->assertCount(1, $rows);
        $this->assertSame('manual_matched', $rows[0]['match_status']);
        $this->assertSame('https://product/50', $rows[0]['ms_assortment_href']);
        $this->assertSame(50, (int) $rows[0]['wc_product_id']);
    }
}
