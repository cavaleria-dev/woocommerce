<?php

declare(strict_types=1);

namespace WcMs\Repositories;

use PDO;

final class OrderLinkRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $siteId, int $wcOrderId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM order_links WHERE site_id = :site_id AND wc_order_id = :wc_order_id LIMIT 1');
        $stmt->execute(['site_id' => $siteId, 'wc_order_id' => $wcOrderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** @param array<string, mixed> $msOrder */
    public function saveSynced(int $siteId, array $wooOrder, array $msOrder): void
    {
        $now = date('Y-m-d H:i:s');
        $existing = $this->find($siteId, (int) $wooOrder['id']);
        $values = [
            'site_id' => $siteId,
            'wc_order_id' => (int) $wooOrder['id'],
            'wc_order_number' => (string) ($wooOrder['number'] ?? $wooOrder['id']),
            'ms_customer_order_id' => (string) ($msOrder['id'] ?? ''),
            'ms_customer_order_href' => (string) ($msOrder['meta']['href'] ?? ''),
            'last_wc_status' => (string) ($wooOrder['status'] ?? ''),
            'last_ms_status_id' => '',
            'sync_status' => 'synced',
            'last_synced_at' => $now,
            'updated_at' => $now,
        ];

        if ($existing) {
            $stmt = $this->pdo->prepare(
                'UPDATE order_links SET wc_order_number = :wc_order_number, ms_customer_order_id = :ms_customer_order_id,
                ms_customer_order_href = :ms_customer_order_href, last_wc_status = :last_wc_status, sync_status = :sync_status,
                last_synced_at = :last_synced_at, updated_at = :updated_at
                WHERE site_id = :site_id AND wc_order_id = :wc_order_id'
            );
            $stmt->execute([
                'wc_order_number' => $values['wc_order_number'],
                'ms_customer_order_id' => $values['ms_customer_order_id'],
                'ms_customer_order_href' => $values['ms_customer_order_href'],
                'last_wc_status' => $values['last_wc_status'],
                'sync_status' => $values['sync_status'],
                'last_synced_at' => $values['last_synced_at'],
                'updated_at' => $values['updated_at'],
                'site_id' => $values['site_id'],
                'wc_order_id' => $values['wc_order_id'],
            ]);
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO order_links
            (site_id, wc_order_id, wc_order_number, ms_customer_order_id, ms_customer_order_href, last_wc_status, last_ms_status_id, sync_status, last_synced_at, created_at, updated_at)
            VALUES
            (:site_id, :wc_order_id, :wc_order_number, :ms_customer_order_id, :ms_customer_order_href, :last_wc_status, :last_ms_status_id, :sync_status, :last_synced_at, :created_at, :updated_at)'
        );
        $stmt->execute(array_merge($values, ['created_at' => $now]));
    }
}
