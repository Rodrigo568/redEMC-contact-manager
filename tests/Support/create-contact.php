<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
use App\Repository\PdoContactRepository;
use App\Tests\Support\IntegrationDatabase;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$connection = Connection::fromEnvironment();
$connection->exec('SET SESSION innodb_lock_wait_timeout = 15');
$repository = new PdoContactRepository($connection);
echo IntegrationDatabase::query($connection, 'SELECT PS_CURRENT_THREAD_ID()')->fetchColumn(), PHP_EOL;

try {
    $repository->create('Concurrent contact', $argv[1], $argv[2] ?? null);
    echo 'created', PHP_EOL;
} catch (DuplicateEmailException | DuplicatePhoneException $exception) {
    echo $exception::class, PHP_EOL;
}
