<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Http\HttpApplicationFactory;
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

$application = HttpApplicationFactory::create(new Logger('http', [$logOutput]), $databaseReady);
$response = $application->handle(
    static fn (): ServerRequestInterface => ServerRequestFactory::fromGlobals(requestFilter: new DoNotFilter()),
);
(new SapiEmitter())->emit($response);
