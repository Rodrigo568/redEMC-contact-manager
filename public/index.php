<?php

declare(strict_types=1);

use App\Config\ContactManagement;
use App\Database\Connection;
use App\Http\HttpApplicationFactory;
use App\Repository\PdoContactRepository;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\Diactoros\ServerRequestFilter\DoNotFilter;
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Psr\Http\Message\ServerRequestInterface;

require dirname(__DIR__) . '/vendor/autoload.php';

$logOutput = new StreamHandler('php://stderr');
$logOutput->setFormatter(new JsonFormatter());

$databaseReady = static function (): bool {
    try {
        return (int) Connection::fromEnvironment()->query('SELECT 1')->fetchColumn() === 1;
    } catch (Throwable) {
        return false;
    }
};

$allowedOrigins = array_map(trim(...), explode(',', (string) getenv('APP_ALLOWED_ORIGINS')));
$application = HttpApplicationFactory::create(
    new Logger('http', [$logOutput]),
    $databaseReady,
    new PdoContactRepository(Connection::fromEnvironment(...)),
    $allowedOrigins,
    contactManagementEnabled: ContactManagement::isEnabled(getenv('APP_ENV'), getenv('APP_CONTACT_MANAGEMENT_ENABLED')),
);
$response = $application->handle(
    static fn (): ServerRequestInterface => ServerRequestFactory::fromGlobals(requestFilter: new DoNotFilter()),
);
(new SapiEmitter())->emit($response);
