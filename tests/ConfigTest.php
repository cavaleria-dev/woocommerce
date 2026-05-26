<?php

declare(strict_types=1);

namespace WcMs\Tests;

use WcMs\Config;

final class ConfigTest extends TestCase
{
    private string $envFile;

    public function setUp(): void
    {
        parent::setUp();
        $this->envFile = sys_get_temp_dir() . '/wc-ms-env-' . bin2hex(random_bytes(4));
        file_put_contents($this->envFile, implode("\n", [
            'APP_ENV=testing',
            'APP_DEBUG=false',
            'DB_HOST=127.0.0.1',
            'DB_PORT=3306',
            'DB_DATABASE=wc_moysklad',
            'ADMIN_PASSWORD_HASH="$2y$10$example"',
            'QUOTED_VALUE="hello world"',
            'EMPTY_VALUE=',
        ]));
    }

    public function tearDown(): void
    {
        if (is_file($this->envFile)) {
            unlink($this->envFile);
        }
        parent::tearDown();
    }

    public function testLoadsEnvValuesAndDefaults(): void
    {
        $config = Config::fromFile($this->envFile);

        $this->assertSame('testing', $config->get('APP_ENV'));
        $this->assertSame('false', $config->get('APP_DEBUG'));
        $this->assertSame('hello world', $config->get('QUOTED_VALUE'));
        $this->assertSame('', $config->get('EMPTY_VALUE'));
        $this->assertSame('fallback', $config->get('MISSING', 'fallback'));
    }

    public function testRequiresKnownKeys(): void
    {
        $config = Config::fromFile($this->envFile);

        $this->assertSame('wc_moysklad', $config->require('DB_DATABASE'));
    }
}
