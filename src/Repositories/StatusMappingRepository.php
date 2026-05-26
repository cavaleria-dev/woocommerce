<?php

declare(strict_types=1);

namespace WcMs\Repositories;

use PDO;

final class StatusMappingRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @param list<array<string, mixed>> $rows */
    public function replaceForSite(int $siteId, array $rows): void
    {
        $this->pdo->prepare('DELETE FROM status_mappings WHERE site_id = :site_id')->execute(['site_id' => $siteId]);
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO status_mappings (site_id, wc_status, ms_state_href, ms_state_name, created_at, updated_at)
            VALUES (:site_id, :wc_status, :ms_state_href, :ms_state_name, :created_at, :updated_at)'
        );

        foreach ($rows as $row) {
            $wcStatus = trim((string) ($row['wc_status'] ?? ''));
            $href = trim((string) ($row['ms_state_href'] ?? ''));
            if ($wcStatus === '' || $href === '') {
                continue;
            }
            $stmt->execute([
                'site_id' => $siteId,
                'wc_status' => $wcStatus,
                'ms_state_href' => $href,
                'ms_state_name' => trim((string) ($row['ms_state_name'] ?? $wcStatus)),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function findStateHref(int $siteId, string $wcStatus): ?string
    {
        $stmt = $this->pdo->prepare('SELECT ms_state_href FROM status_mappings WHERE site_id = :site_id AND wc_status = :wc_status LIMIT 1');
        $stmt->execute(['site_id' => $siteId, 'wc_status' => $wcStatus]);
        $value = $stmt->fetchColumn();

        return $value === false ? null : (string) $value;
    }

    /** @return list<array<string, mixed>> */
    public function allForSite(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM status_mappings WHERE site_id = :site_id ORDER BY wc_status');
        $stmt->execute(['site_id' => $siteId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
