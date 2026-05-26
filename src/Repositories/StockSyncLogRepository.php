<?php

declare(strict_types=1);

namespace WcMs\Repositories;

use PDO;

final class StockSyncLogRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @param array<string, mixed> $data */
    public function log(array $data): void
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO stock_sync_logs
            (site_id, ms_product_id, ms_variant_id, wc_product_id, wc_variation_id, previous_quantity, new_quantity, status, error_message, synced_at, created_at)
            VALUES
            (:site_id, :ms_product_id, :ms_variant_id, :wc_product_id, :wc_variation_id, :previous_quantity, :new_quantity, :status, :error_message, :synced_at, :created_at)'
        );
        $stmt->execute([
            'site_id' => (int) $data['site_id'],
            'ms_product_id' => $data['ms_product_id'] ?? null,
            'ms_variant_id' => $data['ms_variant_id'] ?? null,
            'wc_product_id' => $data['wc_product_id'] ?? null,
            'wc_variation_id' => $data['wc_variation_id'] ?? null,
            'previous_quantity' => $data['previous_quantity'] ?? null,
            'new_quantity' => $data['new_quantity'] ?? null,
            'status' => (string) ($data['status'] ?? 'success'),
            'error_message' => $data['error_message'] ?? null,
            'synced_at' => $data['synced_at'] ?? $now,
            'created_at' => $now,
        ]);
    }
}
