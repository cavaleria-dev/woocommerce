<?php

declare(strict_types=1);

namespace WcMs\Tests;

abstract class TestCase
{
    private int $assertions = 0;

    public function setUp(): void
    {
        $this->assertions = 0;
    }

    public function tearDown(): void
    {
    }

    public function assertionCount(): int
    {
        return $this->assertions;
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new \RuntimeException($message ?: 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    protected function assertTrue(bool $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($actual !== true) {
            throw new \RuntimeException($message ?: 'Expected true, got false');
        }
    }

    protected function assertFalse(bool $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($actual !== false) {
            throw new \RuntimeException($message ?: 'Expected false, got true');
        }
    }

    protected function assertNotEmpty(mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if (empty($actual)) {
            throw new \RuntimeException($message ?: 'Expected non-empty value');
        }
    }

    protected function assertNull(mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new \RuntimeException($message ?: 'Expected null, got ' . var_export($actual, true));
        }
    }

    protected function assertCount(int $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if (!is_countable($actual) || count($actual) !== $expected) {
            throw new \RuntimeException($message ?: 'Expected count ' . $expected . ', got ' . (is_countable($actual) ? count($actual) : 'not countable'));
        }
    }
}
