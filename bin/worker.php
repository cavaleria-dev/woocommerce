<?php

declare(strict_types=1);

use WcMs\Logging\SyncLogger;
use WcMs\Queue\JobRepository;
use WcMs\Queue\Worker;

$root = dirname(__DIR__);
$app = require $root . '/bootstrap/app.php';

$pdoFactory = $app['pdo'];
$pdo = $pdoFactory();
$worker = new Worker(
    new JobRepository($pdo),
    new SyncLogger($pdo),
    $pdo
);

$result = $worker->runOnce();
echo $result['message'] . "\n";
exit($result['ok'] ? 0 : 1);
