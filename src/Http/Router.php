<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class Router implements RequestHandlerInterface
{
    /** @param array<string, array<string, RequestHandlerInterface>> $routes Rutas exactas, agrupadas por método HTTP. */
    public function __construct(
        private array $routes,
        private ErrorResponder $errors,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $context = RequestContext::fromRequest($request);
        $path = $request->getUri()->getPath();
        $handlers = $this->routes[$path] ?? null;
        if ($handlers === null) {
            return $this->errors->respond($context, ErrorCode::RouteNotFound);
        }

        $context->route = $path;
        $handler = $handlers[$request->getMethod()] ?? null;
        if ($handler === null) {
            return $this->errors->respond($context, ErrorCode::MethodNotAllowed)
                ->withHeader('Allow', implode(', ', array_keys($handlers)));
        }

        return $handler->handle($request);
    }
}
