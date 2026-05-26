<?php

declare(strict_types=1);

namespace WcMs\Repositories;

use PDO;

final class WooCommerceSiteRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM woocommerce_sites ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM woocommerce_sites WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findActiveByKey(string $siteKey): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM woocommerce_sites WHERE site_key = :site_key AND is_active = 1 LIMIT 1');
        $stmt->execute(['site_key' => $siteKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** @param array<string, string> $data */
    public function create(array $data): int
    {
        $siteKey = preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim($data['site_key'] ?? '')) ?: '';
        $required = ['name', 'url', 'consumer_key', 'consumer_secret', 'webhook_secret'];
        foreach ($required as $field) {
            if (trim($data[$field] ?? '') === '') {
                throw new \RuntimeException('Не заполнено поле: ' . $field);
            }
        }
        if ($siteKey === '') {
            throw new \RuntimeException('Не заполнен ключ сайта');
        }

        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO woocommerce_sites
            (site_key, name, url, consumer_key, consumer_secret, webhook_secret, is_active, admin_note, created_at, updated_at)
            VALUES
            (:site_key, :name, :url, :consumer_key, :consumer_secret, :webhook_secret, 1, :admin_note, :created_at, :updated_at)'
        );
        $stmt->execute([
            'site_key' => $siteKey,
            'name' => trim($data['name']),
            'url' => rtrim(trim($data['url']), '/'),
            'consumer_key' => trim($data['consumer_key']),
            'consumer_secret' => trim($data['consumer_secret']),
            'webhook_secret' => trim($data['webhook_secret']),
            'admin_note' => trim($data['admin_note'] ?? ''),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function markCheckResult(int $id, bool $success, string $message): void
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'UPDATE woocommerce_sites
            SET last_success_at = :last_success_at, last_error_at = :last_error_at, last_error = :last_error, updated_at = :updated_at
            WHERE id = :id'
        );
        $stmt->execute([
            'last_success_at' => $success ? $now : null,
            'last_error_at' => $success ? null : $now,
            'last_error' => $success ? null : $message,
            'updated_at' => $now,
            'id' => $id,
        ]);
    }

    /** @param array<string, string|int> $data */
    public function updateConnection(int $id, array $data): void
    {
        $site = $this->findById($id);
        if ($site === null) {
            throw new \RuntimeException('Сайт не найден');
        }

        $values = [
            'name' => trim((string) ($data['name'] ?? $site['name'])),
            'url' => rtrim(trim((string) ($data['url'] ?? $site['url'])), '/'),
            'consumer_key' => trim((string) ($data['consumer_key'] ?? '')) !== '' ? trim((string) $data['consumer_key']) : $site['consumer_key'],
            'consumer_secret' => trim((string) ($data['consumer_secret'] ?? '')) !== '' ? trim((string) $data['consumer_secret']) : $site['consumer_secret'],
            'webhook_secret' => trim((string) ($data['webhook_secret'] ?? '')) !== '' ? trim((string) $data['webhook_secret']) : $site['webhook_secret'],
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'admin_note' => trim((string) ($data['admin_note'] ?? $site['admin_note'] ?? '')),
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $id,
        ];

        $stmt = $this->pdo->prepare(
            'UPDATE woocommerce_sites
             SET name = :name, url = :url, consumer_key = :consumer_key, consumer_secret = :consumer_secret,
                 webhook_secret = :webhook_secret, is_active = :is_active, admin_note = :admin_note, updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute($values);
    }
}
