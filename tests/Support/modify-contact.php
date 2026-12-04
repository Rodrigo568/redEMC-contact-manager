<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Exception\ContactNotFoundException;
use App\Exception\ContactVersionMismatchException;
use App\Repository\PdoContactRepository;
use App\Tests\Support\IntegrationDatabase;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$connection = Connection::fromEnvironment();
$connection->exec('SET SESSION innodb_lock_wait_timeout = 15');
$repository = new PdoContactRepository($connection);
echo IntegrationDatabase::query($connection, 'SELECT PS_CURRENT_THREAD_ID()')->fetchColumn(), PHP_EOL;

try {
    $id = (int) $argv[2];
    match ($argv[1]) {
        'update' => $repository->update($id, 'Second writer', 'second-writer@example.invalid', null, $argv[3]),
        'delete' => $repository->delete($id, $argv[3]),
        default => throw new InvalidArgumentException('Expected an update or delete operation.'),
    };
    echo 'mutated', PHP_EOL;
} catch (ContactVersionMismatchException | ContactNotFoundException $exception) {
    echo $exception::class, PHP_EOL;
}
