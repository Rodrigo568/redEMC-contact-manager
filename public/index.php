<?php

declare(strict_types=1);

use App\Controller\HealthController;
use App\Controller\HomeController;
use App\Database\Connection;
use App\Http\ErrorCode;
use App\Http\ErrorResponder;
use App\Http\HttpApplication;
use App\Http\JsonResponder;
use App\Http\Middleware\RequestLoggingMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\RequestContext;
use App\Http\Router;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\Diactoros\ServerRequestFilter\DoNotFilter;
use Laminas\Diactoros\StreamFactory;
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;
use Laminas\Stratigility\Middleware\ErrorHandler;
use Laminas\Stratigility\Middleware\RequestHandlerMiddleware;
use Laminas\Stratigility\MiddlewarePipe;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

require dirname(__DIR__) . '/vendor/autoload.php';

$responses = new ResponseFactory();
$streams = new StreamFactory();
$json = new JsonResponder($responses, $streams);
$errors = new ErrorResponder($json);

$logOutput = new StreamHandler('php://stderr');
$logOutput->setFormatter(new JsonFormatter());
$logging = new RequestLoggingMiddleware(new Logger('http', [$logOutput]));
$headers = new SecurityHeadersMiddleware();

$databaseReady = static function (): bool {
    try {
        return (int) Connection::fromEnvironment()->query('SELECT 1')->fetchColumn() === 1;
    } catch (Throwable) {
        return false;
    }
};
$router = new Router([
    '/' => ['GET' => new HomeController($responses, $streams)],
    '/health' => ['GET' => new HealthController($databaseReady, $json)],
], $errors);

$pipeline = new MiddlewarePipe();
$pipeline->pipe($logging);
$pipeline->pipe($headers);
$pipeline->pipe(new ErrorHandler(
    $responses,
    static fn (Throwable $exception, ServerRequestInterface $request): ResponseInterface =>
        $errors->respond(RequestContext::fromRequest($request), ErrorCode::InternalError),
));
$pipeline->pipe(new RequestHandlerMiddleware($router));

$application = new HttpApplication($pipeline, $errors, $headers, $logging);
$response = $application->handle(
    static fn (): ServerRequestInterface => ServerRequestFactory::fromGlobals(requestFilter: new DoNotFilter()),
);
(new SapiEmitter())->emit($response);
