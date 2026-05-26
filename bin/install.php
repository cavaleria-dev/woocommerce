<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$schemaFile = $root . '/database/schema.sql';
$dryRun = in_array('--dry-run', $argv, true);

if (!is_file($schemaFile)) {
    fwrite(STDERR, "Schema file not found: {$schemaFile}\n");
    exit(1);
}

$schema = file_get_contents($schemaFile);
$statements = array_values(array_filter(array_map('trim', explode(";\n", (string) $schema))));

if ($dryRun) {
    echo 'Dry run OK. SQL statements: ' . count($statements) . "\n";
    exit(0);
}

$app = require $root . '/bootstrap/app.php';
$pdoFactory = $app['pdo'];
$pdo = $pdoFactory();

foreach ($statements as $statement) {
    if ($statement === '') {
        continue;
    }
    $pdo->exec($statement);
}

(new \WcMs\Database\SchemaMigrator($pdo))->migrate();

echo "Install OK\n";
