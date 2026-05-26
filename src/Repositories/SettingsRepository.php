<?php

declare(strict_types=1);

namespace WcMs\Repositories;

use PDO;

final class SettingsRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string, string> */
    public function all(): array
    {
        $rows = $this->pdo->query('SELECT name, value FROM settings ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);

        return $rows ?: [];
    }

    public function get(string $name, ?string $default = null): ?string
    {
        $stmt = $this->pdo->prepare('SELECT value FROM settings WHERE name = :name LIMIT 1');
        $stmt->execute(['name' => $name]);
        $value = $stmt->fetchColumn();

        return $value === false ? $default : (string) $value;
    }

    /** @param array<string, string> $values */
    public function setMany(array $values): void
    {
        foreach ($values as $name => $value) {
            $this->set($name, $value);
        }
    }

    public function set(string $name, string $value): void
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO settings (name, value, created_at, updated_at)
            VALUES (:name, :value, :created_at, :updated_at)
            ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)'
        );
        $stmt->execute(['name' => $name, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
    }
}
