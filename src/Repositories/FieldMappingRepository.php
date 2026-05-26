<?php

declare(strict_types=1);

namespace WcMs\Repositories;

use PDO;

final class FieldMappingRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @param list<array<string, mixed>> $rows */
    public function replaceForSite(int $siteId, array $rows): void
    {
        $this->pdo->prepare('DELETE FROM field_mappings WHERE site_id = :site_id')->execute(['site_id' => $siteId]);
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO field_mappings
            (site_id, source_system, source_field, target_system, target_field, transform_rule, enabled, created_at, updated_at)
            VALUES
            (:site_id, :source_system, :source_field, :target_system, :target_field, :transform_rule, :enabled, :created_at, :updated_at)'
        );

        foreach ($rows as $row) {
            $sourceField = trim((string) ($row['source_field'] ?? ''));
            $targetField = trim((string) ($row['target_field'] ?? ''));
            if ($sourceField === '' || $targetField === '') {
                continue;
            }
            $stmt->execute([
                'site_id' => $siteId,
                'source_system' => trim((string) ($row['source_system'] ?? 'woocommerce')),
                'source_field' => $sourceField,
                'target_system' => trim((string) ($row['target_system'] ?? 'moysklad')),
                'target_field' => $targetField,
                'transform_rule' => trim((string) ($row['transform_rule'] ?? 'string')),
                'enabled' => !empty($row['enabled']) ? 1 : 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function enabledForSite(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM field_mappings WHERE site_id = :site_id AND enabled = 1 ORDER BY id');
        $stmt->execute(['site_id' => $siteId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return list<array<string, mixed>> */
    public function allForSite(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM field_mappings WHERE site_id = :site_id ORDER BY id');
        $stmt->execute(['site_id' => $siteId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
