<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

function database(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = appEnv('DB_HOST', '127.0.0.1');
    $port = appEnv('DB_PORT', '3306');
    $name = appEnv('DB_NAME', 'campus_clinic');
    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    $connection = new PDO($dsn, appEnv('DB_USER', 'root'), appEnv('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}
