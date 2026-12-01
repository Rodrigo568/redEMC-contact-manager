<?php

declare(strict_types=1);

namespace App\Http;

use LogicException;
use Psr\Http\Message\ServerRequestInterface;

final class RequestContext
{
    private const array RECOGNIZED_METHODS = [
        'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'CONNECT', 'TRACE',
    ];

    public readonly string $id;
    public ?string $route = null;
    public ?ErrorCode $errorCode = null;
    private ?string $method = null;
    private readonly int|float|false $startedAt;

    public function __construct()
    {
        $this->startedAt = hrtime(true);
        $this->id = bin2hex(random_bytes(16));
    }

    public static function fromRequest(ServerRequestInterface $request): self
    {
        $context = $request->getAttribute(self::class);
        if (!$context instanceof self) {
            throw new LogicException('Missing HTTP request context.');
        }

        return $context;
    }

    public function recordMethod(string $method): void
    {
        $this->method = in_array($method, self::RECOGNIZED_METHODS, true) ? $method : null;
    }

    public function method(): ?string
    {
        return $this->method;
    }

    public function durationMilliseconds(): float
    {
        $now = hrtime(true);
        if ($this->startedAt === false || $now === false) {
            return 0.0;
        }

        return round(($now - $this->startedAt) / 1_000_000, 3);
    }
}
