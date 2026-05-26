<?php

declare(strict_types=1);

namespace WcMs\Logging;

use PDO;

final class SyncLogger
{
    public function __construct(private PDO $pdo)
    {
    }

    public function log(
        ?int $siteId,
        string $direction,
        string $entityType,
        ?string $entityId,
        string $operation,
        string $status,
        string $message,
        mixed $requestPayload = null,
        mixed $responsePayload = null,
        ?string $errorMessage = null
    ): void {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO sync_logs
            (site_id, direction, entity_type, entity_id, operation, status, message, request_payload, response_payload, error_message, created_at, updated_at)
            VALUES
            (:site_id, :direction, :entity_type, :entity_id, :operation, :status, :message, :request_payload, :response_payload, :error_message, :created_at, :updated_at)'
        );
        $stmt->execute([
            'site_id' => $siteId,
            'direction' => $direction,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'operation' => $operation,
            'status' => $status,
            'message' => $message,
            'request_payload' => $requestPayload === null ? null : json_encode($requestPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'response_payload' => $responsePayload === null ? null : json_encode($responsePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'error_message' => $errorMessage,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sync_logs ORDER BY id DESC LIMIT :limit');
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
