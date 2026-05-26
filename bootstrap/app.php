<?php

declare(strict_types=1);

use WcMs\Config;
use WcMs\Database;

require_once __DIR__ . '/../vendor/autoload.php';

$projectRoot = dirname(__DIR__);
$config = Config::fromProjectRoot($projectRoot);

date_default_timezone_set($config->get('APP_TIMEZONE', 'Europe/Moscow'));

return [
    'root' => $projectRoot,
    'config' => $config,
    'pdo' => static fn () => Database::connect($config),
];
