<?php

declare(strict_types=1);

use WcMs\Http\JsonResponse;

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$pdoFactory = $app['pdo'];

$database = ['ok' => false];
try {
    $pdo = $pdoFactory();
    $pdo->query('SELECT 1');
    $database = ['ok' => true];
} catch (Throwable $exception) {
    $database = ['ok' => false, 'error' => $exception->getMessage()];
}

JsonResponse::send([
    'ok' => $database['ok'],
    'service' => 'wc-moysklad',
    'php_version' => PHP_VERSION,
    'database' => $database,
    'time' => date(DATE_ATOM),
], $database['ok'] ? 200 : 500);
