<?php

declare(strict_types=1);

namespace App\Http;

use App\Controller\HealthController;
use App\Controller\HomeController;
use App\Http\Middleware\RequestLoggingMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Closure;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\StreamFactory;
use Laminas\Stratigility\Middleware\ErrorHandler;
use Laminas\Stratigility\Middleware\RequestHandlerMiddleware;
use Laminas\Stratigility\MiddlewarePipe;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;

final class HttpApplicationFactory
{
    /** @param Closure(): bool $databaseReady */
    public static function create(LoggerInterface $logger, Closure $databaseReady): HttpApplication
    {
        $responses = new ResponseFactory();
        $streams = new StreamFactory();
        $json = new JsonResponder($responses, $streams);
        $errors = new ErrorResponder($json);
        $logging = new RequestLoggingMiddleware($logger);
        $headers = new SecurityHeadersMiddleware();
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

        return new HttpApplication($pipeline, $errors, $headers, $logging);
    }
}
