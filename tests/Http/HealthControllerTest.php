<?php

declare(strict_types=1);

namespace App\Tests\Http;

use App\Controller\HealthController;
use App\Http\ErrorCode;
use App\Http\JsonResponder;
use App\Http\RequestContext;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\Diactoros\StreamFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HealthControllerTest extends TestCase
{
    #[DataProvider('databaseStates')]
    public function testReturnsTheExactReadinessResponse(
        bool $ready,
        int $status,
        string $body,
        ?ErrorCode $diagnostic,
    ): void {
        $probeCalls = 0;
        $probe = static function () use ($ready, &$probeCalls): bool {
            $probeCalls++;

            return $ready;
        };
        $controller = new HealthController($probe, new JsonResponder(new ResponseFactory(), new StreamFactory()));
        self::assertSame(0, $probeCalls);

        $context = new RequestContext();
        $request = (new ServerRequestFactory())->createServerRequest('GET', 'http://example.invalid/health')
            ->withAttribute(RequestContext::class, $context);
        $response = $controller->handle($request);

        self::assertSame(1, $probeCalls);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame($body, (string) $response->getBody());
        self::assertSame($diagnostic, $context->errorCode);
    }

    /** @return iterable<string, array{bool, int, string, ?ErrorCode}> */
    public static function databaseStates(): iterable
    {
        yield 'database available' => [true, 200, '{"status":"healthy","database":"connected"}', null];
        yield 'database unavailable' => [
            false,
            503,
            '{"status":"unavailable","database":"unavailable"}',
            ErrorCode::DatabaseUnavailable,
        ];
    }
}
