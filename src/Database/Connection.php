<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

final class Connection
{
    public static function fromEnvironment(): PDO
    {
        $host = self::required('DB_HOST');
        $port = self::required('DB_PORT');
        $database = self::required('DB_DATABASE');
        $user = self::required('DB_USERNAME');
        $password = self::required('DB_PASSWORD');

        $pdo = new PDO(
            "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
            $user,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 3,
            ]
        );
        $pdo->exec("SET time_zone = '+00:00'");

        return $pdo;
    }

    private static function required(string $key): string
    {
        $value = getenv($key);
        if ($value === false || $value === '') {
            throw new RuntimeException('Missing database configuration');
        }

        return $value;
    }
}
