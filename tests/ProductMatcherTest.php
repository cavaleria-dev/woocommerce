<?php

declare(strict_types=1);

namespace WcMs\Tests;

use PDO;
use WcMs\MoySklad\MoySkladCatalogGateway;
use WcMs\Repositories\ProductMappingRepository;
use WcMs\Services\ProductMatcher;
use WcMs\Woo\WooCatalogGateway;

final class ProductMatcherTest extends TestCase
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

    public function testMatchesOnlyFilteredMoySkladRowsByConfiguredFields(): void
    {
        $moySklad = new FakeMoySkladCatalog([
            [
                'meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/product/ms-1', 'type' => 'product'],
                'name' => 'Boots MS',
                'article' => 'SKU-1',
                'code' => 'CODE-1',
                'externalCode' => 'EXT-1',
            ],
            [
                'meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/product/ms-2', 'type' => 'product'],
                'name' => 'No Woo',
                'article' => 'SKU-404',
            ],
        ]);
        $woo = new FakeWooCatalog([
            ['product_id' => 10, 'variation_id' => null, 'name' => 'Boots Woo', 'sku' => 'sku-1', 'slug' => 'boots'],
            ['product_id' => 11, 'variation_id' => null, 'name' => 'Other', 'sku' => 'OTHER', 'slug' => 'other'],
        ]);

        $summary = (new ProductMatcher(new ProductMappingRepository($this->pdo), $moySklad, $woo))->sync(7, [
            'product_filter_attribute_href' => 'https://attr/site',
            'product_filter_operator' => '=',
            'product_filter_flag_value' => 'true',
            'product_match_ms_field' => 'article',
            'product_match_wc_field' => 'sku',
        ]);

        $this->assertSame(2, $summary['total_ms']);
        $this->assertSame(1, $summary['matched']);
        $this->assertSame(1, $summary['not_found']);
        $this->assertSame('https://attr/site=true', $moySklad->lastFilterTerm);

        $rows = (new ProductMappingRepository($this->pdo))->recentForSite(7, 10);
        $this->assertCount(2, $rows);
        $this->assertSame('not_found', $rows[0]['match_status']);
        $this->assertSame('auto_matched', $rows[1]['match_status']);
        $this->assertSame(10, (int) $rows[1]['wc_product_id']);
    }

    public function testMarksDuplicateWooKeysAsConflict(): void
    {
        $moySklad = new FakeMoySkladCatalog([
            [
                'meta' => ['href' => 'https://api.moysklad.ru/api/remap/1.2/entity/product/ms-1', 'type' => 'product'],
                'name' => 'Boots MS',
                'article' => 'DUP',
            ],
        ]);
        $woo = new FakeWooCatalog([
            ['product_id' => 10, 'variation_id' => null, 'name' => 'Boots A', 'sku' => 'DUP', 'slug' => 'boots-a'],
            ['product_id' => 11, 'variation_id' => null, 'name' => 'Boots B', 'sku' => 'dup', 'slug' => 'boots-b'],
        ]);

        $summary = (new ProductMatcher(new ProductMappingRepository($this->pdo), $moySklad, $woo))->sync(7, [
            'product_filter_attribute_href' => 'https://attr/site',
            'product_filter_flag_value' => 'true',
            'product_match_ms_field' => 'article',
            'product_match_wc_field' => 'sku',
        ]);

        $this->assertSame(1, $summary['conflicts']);
        $row = (new ProductMappingRepository($this->pdo))->recentForSite(7, 1)[0];
        $this->assertSame('conflict', $row['match_status']);
        $this->assertSame('dup', $row['match_key']);
    }
}

final class FakeMoySkladCatalog implements MoySkladCatalogGateway
{
    public string $lastFilterTerm = '';

    /** @var list<string> */
    public array $lastStoreHrefs = [];

    /** @param list<array<string, mixed>> $rows */
    public function __construct(private array $rows)
    {
    }

    /** @param array<string, string> $filter @return list<array<string, mixed>> */
    public function listAssortmentsByProductFilter(array $filter): array
    {
        $this->lastFilterTerm = $filter['term'];
        return $this->rows;
    }

    /** @param array<string, string> $filter @param list<string> $storeHrefs @return list<array<string, mixed>> */
    public function listStockByProductFilterAndStores(array $filter, array $storeHrefs): array
    {
        $this->lastFilterTerm = $filter['term'];
        $this->lastStoreHrefs = $storeHrefs;
        return $this->rows;
    }
}

final class FakeWooCatalog implements WooCatalogGateway
{
    /** @var list<array<string, mixed>> */
    public array $stockUpdates = [];

    /** @param list<array<string, mixed>> $items */
    public function __construct(private array $items)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listCatalogItems(): array
    {
        return $this->items;
    }

    /** @return array<string, mixed> */
    public function updateStock(int $productId, ?int $variationId, int $quantity): array
    {
        $this->stockUpdates[] = ['product_id' => $productId, 'variation_id' => $variationId, 'quantity' => $quantity];
        return ['id' => $variationId ?: $productId, 'stock_quantity' => $quantity];
    }
}
