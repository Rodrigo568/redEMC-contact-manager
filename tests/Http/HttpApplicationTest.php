<?php

declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\ErrorResponder;
use App\Http\HttpApplication;
use App\Http\HttpApplicationFactory;
use App\Http\JsonResponder;
use App\Http\RequestContext;
use App\Http\Router;
use App\Repository\ContactRepository;
use Closure;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\Diactoros\ServerRequestFilter\DoNotFilter;
use Laminas\Diactoros\StreamFactory;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class HttpApplicationTest extends TestCase
{
    /** @var resource */
    private $logStream;
    private Logger $logger;
    private ServerRequestFactory $requests;

    protected function setUp(): void
    {
        $stream = fopen('php://memory', 'w+');
        if ($stream === false) {
            throw new RuntimeException('Could not open the test log stream.');
        }
        $this->logStream = $stream;
        $handler = new StreamHandler($stream);
        $handler->setFormatter(new JsonFormatter());
        $this->logger = new Logger('http', [$handler]);
        $this->requests = new ServerRequestFactory();
    }

    protected function tearDown(): void
    {
        unset($this->logger);
        if (is_resource($this->logStream)) {
            fclose($this->logStream);
        }
    }

    public function testServesTheHomeRouteWithSecurityHeadersWithoutProbingMysql(): void
    {
        $probeCalls = 0;
        $application = $this->application(static function () use (&$probeCalls): bool {
            $probeCalls++;

            return false;
        });

        $response = $application->handle(fn () => $this->request('GET', '/'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(0, $probeCalls);
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $html = (string) $response->getBody();
        self::assertStringContainsString('<h1>Contactos</h1>', $html);
        self::assertStringContainsString('id="contact-name" name="name" type="text" required', $html);
        self::assertStringContainsString('id="contact-email" name="email" type="text" required', $html);
        self::assertStringContainsString('inputmode="email" autocomplete="email"', $html);
        self::assertStringContainsString('id="contact-form" method="post" action="/api/contacts" novalidate', $html);
        self::assertStringContainsString('/assets/js/contacts.js', $html);
        self::assertStringContainsString('/assets/js/theme.js', $html);
        self::assertStringContainsString('id="contact-row-template"', $html);
        self::assertStringContainsString('data-contact-management-enabled="false"', $html);
        self::assertStringNotContainsString('/assets/js/preview.js', $html);
        self::assertStringNotContainsString('data-preview-', $html);
        self::assertStringNotContainsString('example.invalid', $html);
        self::assertSecurityHeaders($response);
        $records = $this->logRecords();
        self::assertCount(1, $records);
        self::assertLogMatches($records[0], $response, 'GET', '/');
    }

    public function testDisabledItemRoutesNeverCallTheRepository(): void
    {
        $repository = $this->createMock(ContactRepository::class);
        foreach (['find', 'update', 'delete'] as $method) {
            $repository->expects(self::never())->method($method);
        }
        $app = HttpApplicationFactory::create($this->logger, static fn (): bool => false, $repository);
        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $response = $app->handle(fn () => $this->request($method, '/api/contacts/39279431'));
            self::assertPublicError($response, 404, 'Recurso no encontrado.');
        }
        self::assertStringNotContainsString('39279431', (string) stream_get_contents($this->logStream, offset: 0));
    }

    public function testReportsTheEnabledCapabilityOnTheHomePageWithoutConnectingToMysql(): void
    {
        $app = HttpApplicationFactory::create(
            $this->logger,
            static fn (): bool => throw new RuntimeException('Unexpected database probe.'),
            $this->createStub(ContactRepository::class),
            contactManagementEnabled: true,
        );
        $response = $app->handle(fn () => $this->request('GET', '/'));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('data-contact-management-enabled="true"', (string) $response->getBody());
    }

    public function testExactRoutesTakePrecedenceOverAnItemRouteEvenWhenTheyRejectTheMethod(): void
    {
        $factory = new ResponseFactory();
        $exact = $this->createMock(RequestHandlerInterface::class);
        $exact->expects(self::never())->method('handle');
        $item = $this->createMock(RequestHandlerInterface::class);
        $item->expects(self::never())->method('handle');
        $router = new Router(
            ['/api/contacts/current' => ['GET' => $exact]],
            new ErrorResponder(new JsonResponder($factory, new StreamFactory())),
            ['/api/contacts' => ['parameter' => 'id', 'methods' => ['PUT' => $item]]],
        );
        $context = new RequestContext();
        $request = $this->request('PUT', '/api/contacts/current')->withAttribute(RequestContext::class, $context);
        $response = $router->handle($request);

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET', $response->getHeaderLine('Allow'));
        self::assertSame('/api/contacts/current', $context->route);
    }

    #[DataProvider('routingErrors')]
    public function testReturnsRoutingErrorsWithSecurityHeadersAndSafeRouteMetadata(
        string $method,
        string $path,
        int $status,
        string $message,
        ?string $loggedMethod,
        ?string $registeredRoute,
        string $errorCode,
    ): void {
        $application = $this->application(
            static fn (): bool => throw new RuntimeException('Unexpected database probe.'),
        );
        $response = $application->handle(fn () => $this->request($method, $path));

        self::assertPublicError($response, $status, $message);
        self::assertSame($status === 405 ? ['GET'] : [], $response->getHeader('Allow'));
        $records = $this->logRecords();
        self::assertCount(1, $records);
        self::assertLogMatches($records[0], $response, $loggedMethod, $registeredRoute, $errorCode);
    }

    public function testGeneratesDistinctServerIdsAndCorrelatesEachResponseWithItsJsonLog(): void
    {
        $application = $this->application();
        $clientId = str_repeat('a', 32);
        $request = $this->request('GET', '/health')->withHeader('x-request-id', $clientId);
        $first = $application->handle(static fn () => $request);
        $second = $application->handle(static fn () => $request);

        self::assertSame(200, $first->getStatusCode());
        self::assertSame(200, $second->getStatusCode());
        $firstId = self::assertSecurityHeaders($first);
        $secondId = self::assertSecurityHeaders($second);
        self::assertNotSame($firstId, $secondId);
        self::assertNotSame($clientId, $firstId);
        self::assertNotSame($clientId, $secondId);
        self::assertStringNotContainsString($clientId, $this->logText());

        $records = $this->logRecords();
        self::assertCount(2, $records);
        self::assertLogMatches($records[0], $first, 'GET', '/health');
        self::assertLogMatches($records[1], $second, 'GET', '/health');
    }

    public function testDecoratesTheHealthFailureWithoutChangingItsReadinessPayload(): void
    {
        $response = $this->application(static fn (): bool => false)
            ->handle(fn () => $this->request('GET', '/health'));

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('{"status":"unavailable","database":"unavailable"}', (string) $response->getBody());
        self::assertSecurityHeaders($response);
        $records = $this->logRecords();
        self::assertCount(1, $records);
        self::assertLogMatches($records[0], $response, 'GET', '/health', 'database_unavailable');
    }

    public function testKeepsSensitiveRequestValuesAndExceptionMessagesOutOfPublicErrorsAndLogs(): void
    {
        $name = 'Fixture Private Name';
        $email = 'fixture-private@example.invalid';
        $phone = '000000742';
        $credential = 'fixture-credential-secret';
        $internalMessage = 'Internal database exception fixture';
        $previousMessage = 'Previous connection diagnostic fixture';
        $encodedEmail = rawurlencode($email);
        $application = $this->application(
            static fn (): bool => throw new RuntimeException(
                $internalMessage . ' ' . $credential,
                previous: new RuntimeException($previousMessage),
            ),
        );

        $contactData = ['name' => $name, 'email' => $email, 'phone' => $phone];
        $body = (new StreamFactory())->createStream(json_encode($contactData, JSON_THROW_ON_ERROR));
        $request = $this->request('GET', '/health?search=' . $encodedEmail)
            ->withHeader('Authorization', 'Bearer ' . $credential)
            ->withHeader('Cookie', 'session=' . $credential)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($body)
            ->withParsedBody($contactData);
        $unknown = $application->handle(fn () => $this->request('GET', '/missing/' . $encodedEmail));
        $failure = $application->handle(static fn () => $request);

        self::assertPublicError($unknown, 404, 'Recurso no encontrado.');
        self::assertPublicError($failure, 500, 'Ocurrió un error interno.');
        $publicData = json_encode([$unknown->getHeaders(), $failure->getHeaders()], JSON_THROW_ON_ERROR)
            . (string) $unknown->getBody() . (string) $failure->getBody();
        $logs = $this->logText();
        foreach ([$name, $email, $encodedEmail, $phone, $credential, $internalMessage, $previousMessage] as $value) {
            self::assertStringNotContainsString($value, $publicData);
            self::assertStringNotContainsString($value, $logs);
        }

        $records = $this->logRecords();
        self::assertCount(2, $records);
        self::assertLogMatches($records[0], $unknown, 'GET', null, 'route_not_found');
        self::assertLogMatches($records[1], $failure, 'GET', '/health', 'internal_error');
    }

    public function testDecoratesAndLogsAnInvalidRequestBeforeRouting(): void
    {
        $response = $this->application()->handle(self::invalidRequest(...));

        self::assertPublicError($response, 400, 'Solicitud inválida.');
        $records = $this->logRecords();
        self::assertCount(1, $records);
        self::assertLogMatches($records[0], $response, null, null, 'invalid_request');
    }

    public function testSanitizesAnUnexpectedRequestFactoryFailureBeforeRouting(): void
    {
        $internalMessage = 'Request setup diagnostic fixture';
        $response = $this->application()->handle(static fn () => throw new RuntimeException($internalMessage));

        self::assertPublicError($response, 500, 'Ocurrió un error interno.');
        self::assertStringNotContainsString($internalMessage, $this->logText());
        $records = $this->logRecords();
        self::assertCount(1, $records);
        self::assertLogMatches($records[0], $response, null, null, 'internal_error');
    }

    public function testDeliversSuccessAndErrorResponsesWhenTheLoggerFails(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(3))->method('log')->willThrowException(new RuntimeException('Log sink failed.'));
        $repository = $this->createStub(ContactRepository::class);
        $healthy = HttpApplicationFactory::create($logger, static fn (): bool => true, $repository);
        $broken = HttpApplicationFactory::create(
            $logger,
            static fn (): bool => throw new RuntimeException('Controller failure fixture.'),
            $repository,
        );

        $success = $healthy->handle(fn () => $this->request('GET', '/health'));
        self::assertSame(200, $success->getStatusCode());
        self::assertSame('{"status":"healthy","database":"connected"}', (string) $success->getBody());
        self::assertSecurityHeaders($success);
        $failure = $broken->handle(fn () => $this->request('GET', '/health'));
        self::assertPublicError($failure, 500, 'Ocurrió un error interno.');
        self::assertPublicError($healthy->handle(self::invalidRequest(...)), 400, 'Solicitud inválida.');
    }

    /** @return iterable<string, array{string, string, int, string, ?string, ?string, string}> */
    public static function routingErrors(): iterable
    {
        yield 'unknown route' => ['GET', '/no-route', 404, 'Recurso no encontrado.', 'GET', null, 'route_not_found'];
        yield 'recognized method on the health route' => [
            'POST', '/health', 405, 'Método no permitido.', 'POST', '/health', 'method_not_allowed',
        ];
        yield 'unrecognized method on the health route' => [
            'FIXTURE-UNKNOWN', '/health', 405, 'Método no permitido.', null, '/health', 'method_not_allowed',
        ];
    }

    /** @param (Closure(): bool)|null $probe */
    private function application(?Closure $probe = null): HttpApplication
    {
        return HttpApplicationFactory::create(
            $this->logger,
            $probe ?? static fn (): bool => true,
            $this->createStub(ContactRepository::class),
        );
    }

    private function request(string $method, string $path): ServerRequestInterface
    {
        return $this->requests->createServerRequest($method, 'http://example.invalid' . $path);
    }

    private static function invalidRequest(): ServerRequestInterface
    {
        return ServerRequestFactory::fromGlobals(
            server: [
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/health',
                'HTTP_HOST' => 'example.invalid:70000',
            ],
            query: [],
            body: [],
            cookies: [],
            files: [],
            requestFilter: new DoNotFilter(),
        );
    }

    private static function assertSecurityHeaders(ResponseInterface $response): string
    {
        $id = $response->getHeaderLine('X-Request-ID');
        self::assertSame([$id], $response->getHeader('X-Request-ID'));
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $id);
        $headers = [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'self'; base-uri 'none'; object-src 'none'; "
                . "frame-ancestors 'none'; form-action 'self'",
        ];
        foreach ($headers as $header => $value) {
            self::assertSame([$value], $response->getHeader($header), $header);
        }

        return $id;
    }

    private static function assertPublicError(ResponseInterface $response, int $status, string $message): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $id = self::assertSecurityHeaders($response);
        self::assertJsonStringEqualsJsonString(
            json_encode(['message' => $message, 'request_id' => $id], JSON_THROW_ON_ERROR),
            (string) $response->getBody(),
        );
    }

    /** @param array<string, mixed> $record */
    private static function assertLogMatches(
        array $record,
        ResponseInterface $response,
        ?string $method,
        ?string $route,
        ?string $errorCode = null,
    ): void {
        self::assertSame('HTTP request completed.', $record['message']);
        self::assertSame($response->getStatusCode() >= 500 ? 'ERROR' : 'INFO', $record['level_name']);
        $context = $record['context'];
        self::assertIsArray($context);
        $duration = $context['duration_ms'];
        self::assertTrue(is_int($duration) || is_float($duration));
        self::assertGreaterThanOrEqual(0, $duration);
        unset($context['duration_ms']);

        $expected = [
            'request_id' => $response->getHeaderLine('X-Request-ID'),
            'method' => $method,
            'route' => $route,
            'status' => $response->getStatusCode(),
        ];
        if ($errorCode !== null) {
            $expected['error_code'] = $errorCode;
        }
        ksort($context);
        ksort($expected);
        self::assertSame($expected, $context);
    }

    /** @return list<array<string, mixed>> */
    private function logRecords(): array
    {
        $log = trim($this->logText());
        if ($log === '') {
            return [];
        }

        return array_map(
            static fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            explode(PHP_EOL, $log),
        );
    }

    private function logText(): string
    {
        rewind($this->logStream);

        return (string) stream_get_contents($this->logStream);
    }
}
