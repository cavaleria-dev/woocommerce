<?php

declare(strict_types=1);

namespace WcMs;

use PDO;

final class Database
{
    public static function connect(Config $config): PDO
    {
        $host = $config->require('DB_HOST');
        $port = $config->get('DB_PORT', '3306');
        $database = $config->require('DB_DATABASE');
        $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";

        $pdo = new PDO($dsn, $config->require('DB_USERNAME'), $config->get('DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+03:00'");

        return $pdo;
    }
}
