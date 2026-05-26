<?php

declare(strict_types=1);

namespace WcMs\Queue;

use PDO;

final class JobRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @param array<string, mixed> $payload */
    public function enqueue(string $type, array $payload, int $maxAttempts = 3, ?string $availableAt = null): int
    {
        $now = $this->now();
        $stmt = $this->pdo->prepare(
            'INSERT INTO jobs (type, status, payload, attempts, max_attempts, available_at, created_at, updated_at)
            VALUES (:type, "queued", :payload, 0, :max_attempts, :available_at, :created_at, :updated_at)'
        );
        $stmt->execute([
            'type' => $type,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'max_attempts' => $maxAttempts,
            'available_at' => $availableAt ?? $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function claimNext(): ?array
    {
        $now = $this->now();
        $this->pdo->beginTransaction();
        try {
            $forUpdate = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $select = $this->pdo->prepare(
                'SELECT * FROM jobs WHERE status = "queued" AND available_at <= :now ORDER BY id ASC LIMIT 1' . $forUpdate
            );
            $select->execute(['now' => $now]);
            $job = $select->fetch(PDO::FETCH_ASSOC);

            if (!$job) {
                $this->pdo->commit();
                return null;
            }

            $stmt = $this->pdo->prepare(
                'UPDATE jobs SET status = "processing", attempts = attempts + 1, reserved_at = :reserved_at, updated_at = :updated_at WHERE id = :id'
            );
            $stmt->execute(['reserved_at' => $now, 'updated_at' => $now, 'id' => $job['id']]);

            $this->pdo->commit();
            $job['status'] = 'processing';
            $job['attempts'] = (int) $job['attempts'] + 1;
            $job['reserved_at'] = $now;

            return $job;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function markSucceeded(int $id): void
    {
        $now = $this->now();
        $stmt = $this->pdo->prepare('UPDATE jobs SET status = "succeeded", processed_at = :processed_at, updated_at = :updated_at WHERE id = :id');
        $stmt->execute(['processed_at' => $now, 'updated_at' => $now, 'id' => $id]);
    }

    public function markFailed(int $id, string $error, int $delaySeconds = 0): void
    {
        $stmt = $this->pdo->prepare('SELECT attempts, max_attempts FROM jobs WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$job) {
            throw new \RuntimeException('Job not found: ' . $id);
        }

        $now = time();
        $status = (int) $job['attempts'] >= (int) $job['max_attempts'] ? 'failed' : 'queued';
        $availableAt = date('Y-m-d H:i:s', $now + $delaySeconds);
        $updatedAt = date('Y-m-d H:i:s', $now);

        $update = $this->pdo->prepare(
            'UPDATE jobs SET status = :status, available_at = :available_at, reserved_at = NULL, last_error = :last_error, updated_at = :updated_at WHERE id = :id'
        );
        $update->execute([
            'status' => $status,
            'available_at' => $availableAt,
            'last_error' => mb_substr($error, 0, 2000),
            'updated_at' => $updatedAt,
            'id' => $id,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM jobs ORDER BY id DESC LIMIT :limit');
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
