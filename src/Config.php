<?php

declare(strict_types=1);

namespace WcMs;

final class Config
{
    /** @param array<string, string> $values */
    private function __construct(private array $values, private string $projectRoot)
    {
    }

    public static function fromProjectRoot(string $projectRoot): self
    {
        return self::fromFile($projectRoot . '/.env', $projectRoot);
    }

    public static function fromFile(string $file, ?string $projectRoot = null): self
    {
        if (!is_file($file)) {
            throw new \RuntimeException('Missing .env file: ' . $file);
        }

        $values = [];
        $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if ((str_starts_with($value, '"') && str_ends_with($value, '"')) || (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                $value = substr($value, 1, -1);
            }
            $values[$key] = $value;
        }

        return new self($values, $projectRoot ?? dirname($file));
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return array_key_exists($key, $this->values) ? $this->values[$key] : $default;
    }

    public function require(string $key): string
    {
        $value = $this->get($key);
        if ($value === null || $value === '') {
            throw new \RuntimeException('Missing required config key: ' . $key);
        }

        return $value;
    }

    public function projectRoot(): string
    {
        return $this->projectRoot;
    }
}
