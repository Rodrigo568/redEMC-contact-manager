<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\RequestContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Throwable;

final readonly class RequestLoggingMiddleware implements MiddlewareInterface
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $context = RequestContext::fromRequest($request);
        $response = $handler->handle($request);
        $this->record($context, $response);

        return $response;
    }

    public function record(RequestContext $context, ResponseInterface $response): void
    {
        try {
            $status = $response->getStatusCode();
            $fields = [
                'request_id' => $context->id,
                'method' => $context->method(),
                'route' => $context->route,
                'status' => $status,
                'duration_ms' => $context->durationMilliseconds(),
            ];
            if ($context->errorCode !== null) {
                $fields['error_code'] = $context->errorCode->value;
            }

            $level = $status >= 500 ? LogLevel::ERROR : LogLevel::INFO;
            $this->logger->log($level, 'HTTP request completed.', $fields);
        } catch (Throwable) {
            // La entrega de la respuesta tiene prioridad sobre el registro.
        }
    }
}
