<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Database\Connection;
use PDO;
use PDOStatement;
use RuntimeException;

final class IntegrationDatabase
{
    public static function reset(): PDO
    {
        if (
            getenv('DB_HOST') !== 'mysql-test'
            || getenv('DB_PORT') !== '3306'
            || getenv('DB_DATABASE') !== 'contacts_test'
            || getenv('DB_USERNAME') !== 'contacts_test'
        ) {
            throw new RuntimeException('Run the integration suites with compose.test.yaml.');
        }

        $connection = Connection::fromEnvironment();
        $connection->exec('TRUNCATE TABLE contacts');

        return $connection;
    }

    public static function query(PDO $connection, string $sql): PDOStatement
    {
        $statement = $connection->query($sql);
        if ($statement === false) {
            throw new RuntimeException('The test database query failed.');
        }

        return $statement;
    }
}
