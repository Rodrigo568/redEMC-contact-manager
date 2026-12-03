<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class Router implements RequestHandlerInterface
{
    /**
     * @param array<string, array<string, RequestHandlerInterface>> $routes Rutas exactas por método HTTP.
     * @param array<string, array{parameter: string, methods: array<string, RequestHandlerInterface>}> $itemRoutes
     *     Rutas con un único segmento final variable, indexadas por el prefijo exacto.
     */
    public function __construct(
        private array $routes,
        private ErrorResponder $errors,
        private array $itemRoutes = [],
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $context = RequestContext::fromRequest($request);
        $path = $request->getUri()->getPath();
        $route = $path;
        $handlers = $this->routes[$path] ?? null;
        if ($handlers === null && preg_match('~\A(.*)/([^/]+)\z~s', $path, $segments) === 1) {
            $item = $this->itemRoutes[$segments[1]] ?? null;
            if ($item !== null) {
                $parameter = $item['parameter'];
                $route = $segments[1] . '/{' . $parameter . '}';
                $handlers = $item['methods'];
                $request = $request->withAttribute($parameter, $segments[2]);
            }
        }
        if ($handlers === null) {
            return $this->errors->respond($context, ErrorCode::RouteNotFound);
        }

        $context->route = $route;
        $handler = $handlers[$request->getMethod()] ?? null;
        if ($handler === null) {
            return $this->errors->respond($context, ErrorCode::MethodNotAllowed)
                ->withHeader('Allow', implode(', ', array_keys($handlers)));
        }

        return $handler->handle($request);
    }
}
