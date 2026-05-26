<?php

declare(strict_types=1);

namespace WcMs\Repositories;

use PDO;

final class WebhookEventRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @param array<string, mixed> $headers */
    public function create(?int $siteId, string $topic, ?int $orderId, array $headers, string $payload, string $status, ?string $error = null): int
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO webhook_events (site_id, topic, wc_order_id, payload, headers, status, error_message, created_at, updated_at)
            VALUES (:site_id, :topic, :wc_order_id, :payload, :headers, :status, :error_message, :created_at, :updated_at)'
        );
        $stmt->execute([
            'site_id' => $siteId,
            'topic' => $topic,
            'wc_order_id' => $orderId,
            'payload' => $payload,
            'headers' => json_encode($headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => $status,
            'error_message' => $error,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM webhook_events WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function markProcessed(int $id): void
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare('UPDATE webhook_events SET status = "processed", processed_at = :processed_at, updated_at = :updated_at WHERE id = :id');
        $stmt->execute(['processed_at' => $now, 'updated_at' => $now, 'id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM webhook_events ORDER BY id DESC LIMIT :limit');
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
