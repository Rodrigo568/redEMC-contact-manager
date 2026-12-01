<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ErrorCode;
use App\Http\JsonResponder;
use App\Http\RequestContext;
use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class HealthController implements RequestHandlerInterface
{
    /** @param Closure(): bool $databaseReady Sonda perezosa de disponibilidad de MySQL. */
    public function __construct(
        private Closure $databaseReady,
        private JsonResponder $json,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (($this->databaseReady)()) {
            return $this->json->respond(200, ['status' => 'healthy', 'database' => 'connected']);
        }

        RequestContext::fromRequest($request)->errorCode = ErrorCode::DatabaseUnavailable;

        return $this->json->respond(503, ['status' => 'unavailable', 'database' => 'unavailable']);
    }
}
