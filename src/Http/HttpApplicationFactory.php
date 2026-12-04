<?php

declare(strict_types=1);

namespace App\Http;

use App\Controller\ContactController;
use App\Controller\ContactItemController;
use App\Controller\HealthController;
use App\Controller\StaticFileController;
use App\Http\Middleware\RequestLoggingMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Repository\ContactRepository;
use App\Service\ContactService;
use App\Validator\ContactSearchValidator;
use App\Validator\ContactValidator;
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
    /**
     * @param Closure(): bool $databaseReady
     * @param list<string> $allowedOrigins
     */
    public static function create(
        LoggerInterface $logger,
        Closure $databaseReady,
        ContactRepository $contactRepository,
        array $allowedOrigins = [],
    ): HttpApplication {
        $responses = new ResponseFactory();
        $streams = new StreamFactory();
        $json = new JsonResponder($responses, $streams);
        $errors = new ErrorResponder($json);
        $logging = new RequestLoggingMiddleware($logger);
        $headers = new SecurityHeadersMiddleware();
        $contactService = new ContactService($contactRepository, new ContactValidator());
        $contactWriteRequest = new ContactWriteRequest($allowedOrigins, $errors);
        $contacts = new ContactController(
            $contactService,
            new ContactSearchValidator(),
            $json,
            $errors,
            $contactWriteRequest,
        );
        $item = new ContactItemController($contactService, $contactWriteRequest, $json, $errors, $responses);
        $views = dirname(__DIR__) . '/View';
        $html = 'text/html; charset=utf-8';
        $router = new Router([
            '/' => ['GET' => new StaticFileController($responses, $streams, $views . '/contacts.html', $html)],
            '/docs' => ['GET' => new StaticFileController($responses, $streams, $views . '/api-docs.html', $html)],
            '/docs/openapi.yaml' => [
                'GET' => new StaticFileController(
                    $responses,
                    $streams,
                    dirname(__DIR__, 2) . '/docs/openapi.yaml',
                    'application/yaml; charset=utf-8',
                ),
            ],
            '/health' => ['GET' => new HealthController($databaseReady, $json)],
            '/api/contacts' => ['GET' => $contacts, 'POST' => $contacts],
        ], $errors, [
            '/api/contacts' => [
                'parameter' => 'id',
                'methods' => ['GET' => $item, 'PUT' => $item, 'DELETE' => $item],
            ],
        ]);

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
