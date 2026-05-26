<?php

declare(strict_types=1);

namespace WcMs\Repositories;

use PDO;

final class SiteStockWarehouseRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function allForSite(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM site_stock_warehouses WHERE site_id = :site_id ORDER BY sort_order ASC, id ASC');
        $stmt->execute(['site_id' => $siteId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<string> */
    public function hrefsForSite(int $siteId): array
    {
        return array_values(array_map(
            static fn (array $row): string => (string) $row['ms_store_href'],
            $this->allForSite($siteId)
        ));
    }

    /** @param list<array<string, mixed>> $rows */
    public function replaceForSite(int $siteId, array $rows): void
    {
        $this->pdo->beginTransaction();
        try {
            $delete = $this->pdo->prepare('DELETE FROM site_stock_warehouses WHERE site_id = :site_id');
            $delete->execute(['site_id' => $siteId]);

            $insert = $this->pdo->prepare(
                'INSERT INTO site_stock_warehouses
                (site_id, ms_store_href, ms_store_name, sort_order, created_at, updated_at)
                VALUES (:site_id, :ms_store_href, :ms_store_name, :sort_order, :created_at, :updated_at)'
            );

            $now = date('Y-m-d H:i:s');
            $sort = 0;
            foreach ($rows as $row) {
                $href = trim((string) ($row['ms_store_href'] ?? ''));
                if ($href === '') {
                    continue;
                }
                $insert->execute([
                    'site_id' => $siteId,
                    'ms_store_href' => $href,
                    'ms_store_name' => trim((string) ($row['ms_store_name'] ?? '')),
                    'sort_order' => $sort++,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
