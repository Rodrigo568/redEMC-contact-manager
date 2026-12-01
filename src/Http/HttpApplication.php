<?php

declare(strict_types=1);

namespace App\Http;

use App\Http\Middleware\RequestLoggingMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Closure;
use Laminas\Diactoros\Exception\InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

final readonly class HttpApplication
{
    public function __construct(
        private RequestHandlerInterface $handler,
        private ErrorResponder $errors,
        private SecurityHeadersMiddleware $headers,
        private RequestLoggingMiddleware $logging,
    ) {
    }

    /** @param Closure(): ServerRequestInterface $createRequest */
    public function handle(Closure $createRequest): ResponseInterface
    {
        $context = new RequestContext();

        try {
            try {
                $request = $createRequest();
            } catch (InvalidArgumentException) {
                return $this->failure($context, ErrorCode::InvalidRequest);
            }

            $context->recordMethod($request->getMethod());

            return $this->handler->handle(
                $request->withoutHeader('X-Request-ID')->withAttribute(RequestContext::class, $context),
            );
        } catch (Throwable) {
            return $this->failure($context, ErrorCode::InternalError);
        }
    }

    private function failure(RequestContext $context, ErrorCode $code): ResponseInterface
    {
        $response = $this->headers->apply($context, $this->errors->respond($context, $code));
        $this->logging->record($context, $response);

        return $response;
    }
}
