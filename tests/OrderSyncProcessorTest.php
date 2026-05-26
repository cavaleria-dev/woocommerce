<?php

declare(strict_types=1);

namespace WcMs\Tests;

use PDO;
use WcMs\Logging\SyncLogger;
use WcMs\MoySklad\MoySkladGateway;
use WcMs\Services\OrderSyncProcessor;

final class OrderSyncProcessorTest extends TestCase
{
    private PDO $pdo;

    public function setUp(): void
    {
        parent::setUp();
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, value TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE TABLE woocommerce_sites (id INTEGER PRIMARY KEY AUTOINCREMENT, site_key TEXT NOT NULL UNIQUE, name TEXT NOT NULL, url TEXT NOT NULL, consumer_key TEXT NOT NULL, consumer_secret TEXT NOT NULL, webhook_secret TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1, last_success_at TEXT NULL, last_error_at TEXT NULL, last_error TEXT NULL, admin_note TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE TABLE site_settings (id INTEGER PRIMARY KEY AUTOINCREMENT, site_id INTEGER NOT NULL UNIQUE, product_match_ms_field TEXT NOT NULL, product_match_wc_field TEXT NOT NULL, price_source TEXT NOT NULL, order_price_mode TEXT NOT NULL, counterparty_match_mode TEXT NOT NULL, default_organization_href TEXT NULL, default_store_href TEXT NULL, delivery_mode TEXT NOT NULL, delivery_service_href TEXT NULL, discount_mode TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE TABLE status_mappings (id INTEGER PRIMARY KEY AUTOINCREMENT, site_id INTEGER NOT NULL, wc_status TEXT NOT NULL, ms_state_href TEXT NOT NULL, ms_state_name TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE TABLE field_mappings (id INTEGER PRIMARY KEY AUTOINCREMENT, site_id INTEGER NOT NULL, source_system TEXT NOT NULL, source_field TEXT NOT NULL, target_system TEXT NOT NULL, target_field TEXT NOT NULL, transform_rule TEXT NULL, enabled INTEGER NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE TABLE product_mappings (id INTEGER PRIMARY KEY AUTOINCREMENT, site_id INTEGER NOT NULL, ms_product_id TEXT NULL, ms_variant_id TEXT NULL, ms_name TEXT NULL, ms_article TEXT NULL, ms_code TEXT NULL, ms_external_code TEXT NULL, ms_assortment_href TEXT NULL, ms_assortment_type TEXT NULL, wc_product_id INTEGER NULL, wc_variation_id INTEGER NULL, wc_name TEXT NULL, wc_sku TEXT NULL, match_key TEXT NULL, match_status TEXT NOT NULL DEFAULT "not_found", last_exported_stock REAL NULL, last_stock_synced_at TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE TABLE order_links (id INTEGER PRIMARY KEY AUTOINCREMENT, site_id INTEGER NOT NULL, wc_order_id INTEGER NOT NULL, wc_order_number TEXT NULL, ms_customer_order_id TEXT NULL, ms_customer_order_href TEXT NULL, last_wc_status TEXT NULL, last_ms_status_id TEXT NULL, sync_status TEXT NOT NULL DEFAULT "new", last_synced_at TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE TABLE webhook_events (id INTEGER PRIMARY KEY AUTOINCREMENT, site_id INTEGER NULL, topic TEXT NOT NULL, wc_order_id INTEGER NULL, payload TEXT NOT NULL, headers TEXT NOT NULL, status TEXT NOT NULL, error_message TEXT NULL, processed_at TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);
            CREATE TABLE sync_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, site_id INTEGER NULL, direction TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NULL, operation TEXT NOT NULL, status TEXT NOT NULL, message TEXT NOT NULL, request_payload TEXT NULL, response_payload TEXT NULL, error_message TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL);'
        );
        $now = date('Y-m-d H:i:s');
        $this->pdo->exec("INSERT INTO settings (name, value, created_at, updated_at) VALUES ('moysklad_base_url', 'https://api.moysklad.ru/api/remap/1.2', '$now', '$now'), ('moysklad_token', 'token', '$now', '$now')");
        $this->pdo->exec("INSERT INTO woocommerce_sites (id, site_key, name, url, consumer_key, consumer_secret, webhook_secret, is_active, created_at, updated_at) VALUES (1, 'site', 'Site', 'https://woo.test', 'ck', 'cs', 'wh', 1, '$now', '$now')");
        $this->pdo->exec("INSERT INTO site_settings (site_id, product_match_ms_field, product_match_wc_field, price_source, order_price_mode, counterparty_match_mode, default_organization_href, default_store_href, delivery_mode, delivery_service_href, discount_mode, created_at, updated_at) VALUES (1, 'article', 'sku', 'woo_line_total', 'line_total', 'phone', 'https://organization/1', '', 'comment_only', '', 'line_total', '$now', '$now')");
        $this->pdo->exec("INSERT INTO status_mappings (site_id, wc_status, ms_state_href, ms_state_name, created_at, updated_at) VALUES (1, 'processing', 'https://state/processing', 'В обработке', '$now', '$now')");
        $this->pdo->exec("INSERT INTO field_mappings (site_id, source_system, source_field, target_system, target_field, transform_rule, enabled, created_at, updated_at) VALUES (1, 'woocommerce', 'billing.email', 'moysklad', 'https://attr/email', 'string', 1, '$now', '$now')");
        $this->pdo->exec("INSERT INTO product_mappings (site_id, ms_assortment_href, ms_assortment_type, wc_product_id, wc_variation_id, match_status, created_at, updated_at) VALUES (1, 'https://product/1', 'product', 50, NULL, 'manual_matched', '$now', '$now')");
        $payload = json_encode([
            'id' => 77,
            'number' => '77',
            'status' => 'processing',
            'billing' => ['first_name' => 'Ivan', 'last_name' => 'Petrov', 'phone' => '+7 999 123-45-67', 'email' => 'ivan@example.ru'],
            'line_items' => [['product_id' => 50, 'variation_id' => 0, 'quantity' => 1, 'total' => '1200.00']],
        ], JSON_UNESCAPED_UNICODE);
        $stmt = $this->pdo->prepare('INSERT INTO webhook_events (id, site_id, topic, wc_order_id, payload, headers, status, created_at, updated_at) VALUES (10, 1, "order.created", 77, :payload, "{}", "accepted", :created_at, :updated_at)');
        $stmt->execute(['payload' => $payload, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function testProcessesWooWebhookIntoMoySkladCustomerOrderWithoutDuplicateLink(): void
    {
        $gateway = new RecordingMoySkladGateway();
        $processor = new OrderSyncProcessor($this->pdo, new SyncLogger($this->pdo), 20, $gateway);

        $processor->processWebhookEvent(10);
        $processor->processWebhookEvent(10);

        $links = $this->pdo->query('SELECT * FROM order_links')->fetchAll(PDO::FETCH_ASSOC);
        $eventStatus = $this->pdo->query('SELECT status FROM webhook_events WHERE id = 10')->fetchColumn();

        $this->assertCount(1, $links);
        $this->assertSame('synced', $links[0]['sync_status']);
        $this->assertSame('processed', $eventStatus);
        $this->assertSame(1, $gateway->createdOrders);
        $this->assertSame(1, $gateway->updatedOrders);
        $this->assertSame('https://agent/1', $gateway->lastPayload['agent']['meta']['href']);
        $this->assertSame('https://state/processing', $gateway->lastPayload['state']['meta']['href']);
        $this->assertSame('ivan@example.ru', $gateway->lastPayload['attributes'][0]['value']);
    }
}

final class RecordingMoySkladGateway implements MoySkladGateway
{
    public int $createdOrders = 0;
    public int $updatedOrders = 0;

    /** @var array<string, mixed> */
    public array $lastPayload = [];

    public function findCounterpartiesByPhone(string $phone): array
    {
        return [['id' => 'agent-1', 'phone' => '+7 999 123-45-67', 'meta' => ['href' => 'https://agent/1', 'type' => 'counterparty']]];
    }

    public function createCounterparty(array $payload): array
    {
        return ['id' => 'agent-new', 'phone' => $payload['phone'], 'meta' => ['href' => 'https://agent/new', 'type' => 'counterparty']];
    }

    public function createCustomerOrder(array $payload): array
    {
        $this->createdOrders++;
        $this->lastPayload = $payload;

        return ['id' => 'ms-order-1', 'meta' => ['href' => 'https://order/1']];
    }

    public function updateCustomerOrder(string $href, array $payload): array
    {
        $this->updatedOrders++;
        $this->lastPayload = $payload;

        return ['id' => 'ms-order-1', 'meta' => ['href' => $href]];
    }
}
