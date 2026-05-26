<?php

declare(strict_types=1);

namespace WcMs\Tests;

use PDO;
use WcMs\Repositories\OrderLinkRepository;

final class OrderLinkRepositoryTest extends TestCase
{
    private PDO $pdo;

    public function setUp(): void
    {
        parent::setUp();
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE order_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                site_id INTEGER NOT NULL,
                wc_order_id INTEGER NOT NULL,
                wc_order_number TEXT NULL,
                ms_customer_order_id TEXT NULL,
                ms_customer_order_href TEXT NULL,
                last_wc_status TEXT NULL,
                last_ms_status_id TEXT NULL,
                sync_status TEXT NOT NULL DEFAULT "new",
                last_synced_at TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
    }

    public function testSaveSyncedCreatesAndUpdatesOrderLinkIdempotently(): void
    {
        $repository = new OrderLinkRepository($this->pdo);
        $wooOrder = ['id' => 77, 'number' => 'WC-77', 'status' => 'processing'];

        $repository->saveSynced(3, $wooOrder, ['id' => 'ms-1', 'meta' => ['href' => 'https://order/1']]);
        $repository->saveSynced(3, ['id' => 77, 'number' => 'WC-77', 'status' => 'completed'], ['id' => 'ms-1', 'meta' => ['href' => 'https://order/1']]);

        $rows = $this->pdo->query('SELECT * FROM order_links')->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(1, $rows);
        $this->assertSame('completed', $rows[0]['last_wc_status']);
        $this->assertSame('https://order/1', $rows[0]['ms_customer_order_href']);
        $this->assertSame('synced', $rows[0]['sync_status']);
    }
}
