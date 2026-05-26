<?php

declare(strict_types=1);

namespace WcMs\Tests;

use PDO;
use WcMs\Repositories\FieldMappingRepository;
use WcMs\Repositories\SiteSettingsRepository;
use WcMs\Repositories\StatusMappingRepository;

final class SiteSettingsRepositoryTest extends TestCase
{
    private PDO $pdo;

    public function setUp(): void
    {
        parent::setUp();
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE site_settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL UNIQUE,
                product_match_ms_field TEXT NOT NULL,
                product_match_wc_field TEXT NOT NULL,
                product_filter_attribute_href TEXT NULL,
                product_filter_operator TEXT NOT NULL DEFAULT "=",
                product_filter_flag_value TEXT NOT NULL DEFAULT "true",
                product_match_ms_attribute_href TEXT NULL,
                product_match_wc_meta_key TEXT NULL,
                stock_safety_buffer TEXT NOT NULL DEFAULT "0",
                price_source TEXT NOT NULL,
                order_price_mode TEXT NOT NULL,
                counterparty_match_mode TEXT NOT NULL,
                default_organization_href TEXT NULL,
                default_store_href TEXT NULL,
                delivery_mode TEXT NOT NULL,
                delivery_service_href TEXT NULL,
                discount_mode TEXT NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            );
            CREATE TABLE status_mappings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                wc_status TEXT NOT NULL,
                ms_state_href TEXT NOT NULL,
                ms_state_name TEXT NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            );
            CREATE TABLE field_mappings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                source_system TEXT NOT NULL,
                source_field TEXT NOT NULL,
                target_system TEXT NOT NULL,
                target_field TEXT NOT NULL,
                transform_rule TEXT NULL,
                enabled INTEGER NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
    }

    public function testSiteSettingsHaveSafeDefaultsAndCanBeSaved(): void
    {
        $repository = new SiteSettingsRepository($this->pdo);

        $defaults = $repository->getForSite(10);
        $this->assertSame('article', $defaults['product_match_ms_field']);
        $this->assertSame('sku', $defaults['product_match_wc_field']);
        $this->assertSame('', $defaults['product_filter_attribute_href']);
        $this->assertSame('true', $defaults['product_filter_flag_value']);
        $this->assertSame('woo_line_total', $defaults['price_source']);
        $this->assertSame('phone', $defaults['counterparty_match_mode']);

        $repository->save(10, [
            'product_match_ms_field' => 'external_code',
            'product_match_wc_field' => 'sku',
            'product_filter_attribute_href' => 'https://api.moysklad.ru/api/remap/1.2/entity/product/metadata/attributes/site',
            'product_filter_operator' => '=',
            'product_filter_flag_value' => '1',
            'product_match_ms_attribute_href' => '',
            'product_match_wc_meta_key' => '',
            'stock_safety_buffer' => '2',
            'price_source' => 'woo_subtotal',
            'order_price_mode' => 'line_total',
            'counterparty_match_mode' => 'phone',
            'default_organization_href' => 'https://api.moysklad.ru/api/remap/1.2/entity/organization/org-1',
            'default_store_href' => 'https://api.moysklad.ru/api/remap/1.2/entity/store/store-1',
            'delivery_mode' => 'service_position',
            'delivery_service_href' => 'https://api.moysklad.ru/api/remap/1.2/entity/service/service-1',
            'discount_mode' => 'line_total',
        ]);

        $saved = $repository->getForSite(10);
        $this->assertSame('external_code', $saved['product_match_ms_field']);
        $this->assertSame('https://api.moysklad.ru/api/remap/1.2/entity/product/metadata/attributes/site', $saved['product_filter_attribute_href']);
        $this->assertSame('true', $saved['product_filter_flag_value']);
        $this->assertSame('2', $saved['stock_safety_buffer']);
        $this->assertSame('woo_subtotal', $saved['price_source']);
        $this->assertSame('https://api.moysklad.ru/api/remap/1.2/entity/store/store-1', $saved['default_store_href']);
    }

    public function testStatusAndFieldMappingsAreReplacedPerSite(): void
    {
        $statuses = new StatusMappingRepository($this->pdo);
        $fields = new FieldMappingRepository($this->pdo);

        $statuses->replaceForSite(5, [
            ['wc_status' => 'processing', 'ms_state_href' => 'https://state/processing', 'ms_state_name' => 'В обработке'],
            ['wc_status' => 'completed', 'ms_state_href' => 'https://state/completed', 'ms_state_name' => 'Выполнен'],
        ]);
        $fields->replaceForSite(5, [
            ['source_system' => 'woocommerce', 'source_field' => 'billing.email', 'target_system' => 'moysklad', 'target_field' => 'https://attr/email', 'transform_rule' => 'string', 'enabled' => 1],
            ['source_system' => 'woocommerce', 'source_field' => 'customer_note', 'target_system' => 'moysklad', 'target_field' => 'https://attr/comment', 'transform_rule' => 'string', 'enabled' => 0],
        ]);

        $this->assertSame('https://state/processing', $statuses->findStateHref(5, 'processing'));
        $this->assertNull($statuses->findStateHref(5, 'cancelled'));
        $this->assertCount(1, $fields->enabledForSite(5));

        $statuses->replaceForSite(5, [
            ['wc_status' => 'cancelled', 'ms_state_href' => 'https://state/cancelled', 'ms_state_name' => 'Отменен'],
        ]);

        $this->assertNull($statuses->findStateHref(5, 'processing'));
        $this->assertSame('https://state/cancelled', $statuses->findStateHref(5, 'cancelled'));
    }
}
