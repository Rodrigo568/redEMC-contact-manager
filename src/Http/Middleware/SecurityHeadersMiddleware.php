<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\RequestContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    private const string CSP = "default-src 'self'; base-uri 'none'; object-src 'none'; "
        . "frame-ancestors 'none'; form-action 'self'";

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $context = RequestContext::fromRequest($request);

        return $this->apply($context, $handler->handle($request));
    }

    public function apply(RequestContext $context, ResponseInterface $response): ResponseInterface
    {
        $csp = self::CSP;
        if ($context->route === '/docs' && $response->getStatusCode() === 200) {
            $csp .= "; img-src 'self' data:";
        }

        return $response
            ->withHeader('X-Request-ID', $context->id)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Content-Security-Policy', $csp)
            ->withHeader('Cache-Control', 'no-store');
    }
}
