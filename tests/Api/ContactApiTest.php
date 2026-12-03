<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\IntegrationDatabase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContactApiTest extends TestCase
{
    private const string PATH = '/api/contacts';
    private const string ONLINE = 'http://api-app:8080';
    private const string OFFLINE = 'http://api-app-offline:8080';
    private const string ALLOWED_ORIGIN = 'Origin: https://contacts.example.invalid';
    private const string JSON = 'Content-Type: application/json';
    private const string CLIENT_ID = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const array FIXTURE = ['name' => 'Contacto de prueba', 'email' => 'fixture@example.invalid'];

    private PDO $connection;
    /** @var array<string, true> */
    private array $requestIds = [];

    protected function setUp(): void
    {
        $this->connection = IntegrationDatabase::reset();
    }

    public function testCreatesNormalizedContactAndReturnsTheCommittedRowInUtc(): void
    {
        $contact = $this->post([
            'name' => " Mari\u{0301}a  Nu\u{0301}n\u{0303}ez ",
            'email' => 'Demo.Test+Alta@EXAMPLE.INVALID',
            'phone' => '091234567',
            'id' => 843,
        ], [
            self::ALLOWED_ORIGIN,
            'Content-Type: Application/JSON; charset="UTF-8"',
        ])['body'];

        $row = $this->connection->query('SELECT id, name, email, phone, created_at FROM contacts')->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($row);
        self::assertSame([
            'id' => (int) $row['id'],
            'name' => 'María  Núñez',
            'email' => 'demo.test+alta@example.invalid',
            'phone' => '091234567',
            'created_at' => str_replace(' ', 'T', $row['created_at']) . '+00:00',
        ], $contact);
        self::assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00\z/', $contact['created_at']);
        self::assertNotSame(843, $contact['id']);
        self::assertSame([$contact], $this->request(200)['body']['data']);
        self::assertSame(1, $this->contactCount());
    }

    public function testPersistsOmittedNullAndEmptyPhonesAsSqlNull(): void
    {
        foreach (['omitted' => [], 'null' => ['phone' => null], 'empty' => ['phone' => '']] as $fixture => $phone) {
            $contact = $this->post(['email' => "$fixture@example.invalid"] + self::FIXTURE + $phone)['body'];
            self::assertArrayHasKey('phone', $contact);
            self::assertNull($contact['phone']);
        }

        self::assertSame(3, $this->contactCount());
        $phones = $this->connection->query('SELECT phone FROM contacts')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame([null, null, null], $phones);
    }

    public function testReportsBothUniqueConstraintsWithoutChangingTheStoredContacts(): void
    {
        $this->post(self::FIXTURE + ['phone' => '091234567']);
        $before = $this->connection->query('SELECT * FROM contacts')->fetchAll();

        $email = $this->post(['email' => 'FIXTURE@EXAMPLE.INVALID'] + self::FIXTURE, status: 409);
        self::assertSame(['email' => 'El email ya está registrado.'], $email['body']['errors']);

        $phone = $this->post([
            'email' => 'different@example.invalid', 'phone' => '091234567',
        ] + self::FIXTURE, status: 409);
        self::assertSame(['phone' => 'El teléfono ya está registrado.'], $phone['body']['errors']);
        self::assertSame($before, $this->connection->query('SELECT * FROM contacts')->fetchAll());
    }

    public function testAcceptsExactlyEightKibibytes(): void
    {
        $body = json_encode(self::FIXTURE, JSON_THROW_ON_ERROR);
        $response = $this->request(201, 'POST', body: str_pad($body, 8192), headers: [self::JSON]);

        self::assertSame(self::FIXTURE['email'], $response['body']['email']);
        self::assertSame(1, $this->contactCount());
    }

    #[DataProvider('rejectedPosts')]
    public function testRejectsInvalidPostsWithAndWithoutDatabaseConnectivity(
        int $status,
        string $body,
        array $headers,
        ?array $errors = null,
    ): void {
        $online = $this->request($status, 'POST', body: $body, headers: $headers);
        $offline = $this->request($status, 'POST', body: $body, headers: $headers, host: self::OFFLINE);

        self::assertSame($online['body']['message'], $offline['body']['message']);
        if ($errors === null) {
            self::assertArrayNotHasKey('errors', $online['body']);
            self::assertArrayNotHasKey('errors', $offline['body']);
        } else {
            self::assertSame($errors, $online['body']['errors']);
            self::assertSame($errors, $offline['body']['errors']);
        }
        self::assertSame(0, $this->contactCount());
    }

    /** @return iterable<string, array{int, string, list<string>, 3?: array<string, string>}> */
    public static function rejectedPosts(): iterable
    {
        yield 'empty body' => [400, '', [self::JSON]];
        yield 'malformed JSON' => [400, '{', [self::JSON]];
        yield 'array instead of object' => [400, '[]', [self::JSON]];
        yield 'invalid UTF-8' => [400, "{\"name\":\"\xff\"}", [self::JSON]];
        yield 'missing media type' => [415, '{}', ['Content-Type:']];
        yield 'form media type' => [415, '{}', ['Content-Type: application/x-www-form-urlencoded']];
        yield 'incompatible charset' => [415, '{}', ['Content-Type: application/json; charset=iso-8859-1']];
        yield 'foreign origin matching untrusted authority headers' => [403, '{}', [
            self::JSON, 'Origin: https://other.example.invalid', 'Host: other.example.invalid',
            'X-Forwarded-Host: other.example.invalid', 'X-Forwarded-Proto: https',
        ]];
        yield 'opaque origin' => [403, '{}', [self::JSON, 'Origin: null']];
        yield 'multiple origins' => [403, '{}', [self::JSON, self::ALLOWED_ORIGIN, self::ALLOWED_ORIGIN]];
        $oversized = str_pad(json_encode(self::FIXTURE, JSON_THROW_ON_ERROR), 8193);
        yield 'oversize with content length' => [413, $oversized, [self::JSON]];
        yield 'oversize streamed in chunks' => [413, $oversized, [
            self::JSON, 'Transfer-Encoding: chunked', 'Content-Length:',
        ]];
        yield 'missing fields' => [
            422, '{}', [self::JSON], ['name' => 'El nombre es obligatorio.', 'email' => 'El email es obligatorio.'],
        ];
        yield 'invalid name email and phone' => [
            422, '{"name":"Nombre123","email":false,"phone":"+59891234567"}', [self::JSON], [
                'name' => 'El nombre solo puede contener letras y espacios.',
                'email' => 'El email debe ser texto.',
                'phone' => 'El teléfono debe comenzar con 09 y contener nueve dígitos del 0 al 9.',
            ],
        ];
    }

    public function testPaginatesByDateThenDescendingIdAcrossPageBoundaries(): void
    {
        self::assertSame(['data' => [], 'pagination' => [
            'page' => 1, 'pageSize' => 8, 'total' => 0, 'totalPages' => 0,
        ]], $this->request(200)['body']);

        $insert = $this->connection->prepare('INSERT INTO contacts (name, email, created_at) VALUES (?, ?, ?)');
        for ($id = 1; $id <= 11; $id++) {
            $date = match ($id) {
                1 => '2025-03-03 00:00:00',
                11 => '2025-03-01 00:00:00',
                default => '2025-03-02 00:00:00',
            };
            $insert->execute(['Contacto de prueba', "page$id@example.invalid", $date]);
        }

        $this->assertPage(1, [1, 10, 9, 8, 7, 6, 5, 4], total: 11);
        $this->assertPage(2, [3, 2, 11], total: 11);
        $this->assertPage(3, [], total: 11);
        $this->assertPage(PHP_INT_MAX, [], total: 11);
    }

    public function testFiltersTheEntireDirectoryBeforePaginatingAndCountsOnlyMatches(): void
    {
        $insert = $this->connection->prepare('INSERT INTO contacts (name, email, created_at) VALUES (?, ?, ?)');
        for ($id = 1; $id <= 12; $id++) {
            $date = match ($id) {
                1 => '2025-03-03 00:00:00',
                12 => '2025-03-01 00:00:00',
                default => '2025-03-02 00:00:00',
            };
            $name = in_array($id, [2, 5], true) ? 'Sin coincidencia' : 'Contacto Peña';
            $insert->execute([$name, "page$id@example.invalid", $date]);
        }

        $this->assertPage(1, [1, 11, 10, 9, 8, 7, 6, 4], total: 10, search: 'PENA');
        $this->assertPage(2, [3, 12], total: 10, search: 'PENA');
        $this->assertPage(3, [], total: 10, search: 'PENA');
        $this->assertPage(PHP_INT_MAX, [], total: 10, search: 'PENA');
        $this->assertPage(1, [], total: 0, search: 'Ningún resultado');
    }

    public function testSearchAcceptsNfcEquivalentsAndLiteralDataWithoutChangingContacts(): void
    {
        $matching = $this->post([
            'name' => 'María  Peña',
            'email' => 'test%_!+tag@example.invalid',
            'phone' => '091234567',
        ])['body'];
        $this->post(['name' => 'María Peña', 'email' => 'testa@example.invalid']);

        foreach ([" MARI\u{0301}A  PEN\u{0303}A ", 'T%_!+TAG', '12345'] as $search) {
            $this->assertPage(1, [$matching['id']], total: 1, search: $search);
        }
        $this->assertPage(1, [], total: 0, search: "<b>' %_</b>");
        $this->assertPage(1, [], total: 0, search: str_repeat('é', 254));
        self::assertSame(2, $this->contactCount());
    }

    public function testReturnsTheOriginalListingForAnEmptySearch(): void
    {
        $this->post(self::FIXTURE);
        $unfiltered = $this->request(200)['body'];

        foreach (['?search=', '?search=%20++', '?ignored=x'] as $query) {
            self::assertSame($unfiltered, $this->request(200, path: self::PATH . $query)['body']);
        }
    }

    #[DataProvider('invalidSearches')]
    public function testRejectsInvalidSearchesWithoutOpeningTheConnection(string $query): void
    {
        foreach ([self::ONLINE, self::OFFLINE] as $host) {
            $response = $this->request(400, path: self::PATH . $query, host: $host);
            self::assertSame('Parámetro de búsqueda inválido.', $response['body']['message']);
            self::assertSame(['search'], array_keys($response['body']['errors']));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSearches(): iterable
    {
        yield 'array' => ['?search%5B%5D=Ana'];
        yield 'repeated scalar and encoded key' => ['?search=Ana&%73earch=Bea'];
        yield 'array replaced with scalar' => ['?search%5B%5D=Ana&search=Bea'];
        yield 'invalid URL encoding' => ['?search=Ana%QQ'];
        yield 'invalid UTF-8' => ['?search=%C3%28'];
        yield 'line break' => ['?search=Ana%0A'];
        yield 'over limit after NFC' => ['?search=' . str_repeat('e%CC%81', 255)];
    }

    #[DataProvider('invalidPages')]
    public function testRejectsInvalidPagesBeforeOpeningTheConnection(string $query): void
    {
        foreach ([self::ONLINE, self::OFFLINE] as $host) {
            $page = $this->request(400, path: self::PATH . $query, host: $host);
            self::assertSame(['page'], array_keys($page['body']['errors']));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidPages(): iterable
    {
        yield 'empty' => ['?page='];
        yield 'zero' => ['?page=0'];
        yield 'negative' => ['?page=-1'];
        yield 'initial zero' => ['?page=01'];
        yield 'plus sign' => ['?page=%2B1'];
        yield 'decimal' => ['?page=1.5'];
        yield 'array' => ['?page%5B%5D=1'];
        yield 'integer overflow' => ['?page=' . PHP_INT_MAX . '0'];
        yield 'page error precedes search error' => ['?page=0&search%5B%5D=Ana'];
    }

    public function testReturnsAllowForAnUnregisteredMethod(): void
    {
        $response = $this->request(405, 'DELETE', host: self::OFFLINE);

        self::assertSame(['GET, POST'], $response['headers']['allow']);
    }

    public function testCorrelatesResponsesWithoutLoggingContactOrRequestData(): void
    {
        $health = $this->request(503, path: '/health', host: self::OFFLINE);
        self::assertSame(['status' => 'unavailable', 'database' => 'unavailable'], $health['body']);

        $fixture = ['name' => 'Persona Ficticia', 'email' => 'logs+fixture@example.invalid', 'phone' => '099543210'];
        $created = $this->post($fixture);
        $term = 'private-query+fixture';
        $query = '?search=' . rawurlencode($term);
        $listed = $this->request(200, path: self::PATH . $query, headers: [
            'Authorization: Bearer fixture-private-credential',
        ]);
        $invalid = $this->request(400, path: self::PATH . $query . '&search=another-private-term');
        self::assertStringNotContainsString($term, $invalid['body']['errors']['search']);
        $duplicate = $this->post($fixture, status: 409);
        $offlineGet = $this->request(500, host: self::OFFLINE);
        $offlineSearch = $this->request(500, path: self::PATH . $query, host: self::OFFLINE);
        $offlinePost = $this->post($fixture, status: 500, host: self::OFFLINE);
        foreach ([$offlineGet, $offlineSearch, $offlinePost] as $response) {
            self::assertSame([
                'message' => 'Ocurrió un error interno.',
                'request_id' => $response['id'],
            ], $response['body']);
        }
        self::assertSame(1, $this->contactCount());

        $secrets = [
            ...array_values($fixture), $term, rawurlencode($term), 'another-private-term',
            'fixture-private-credential', self::CLIENT_ID, 'SQLSTATE',
        ];
        $this->assertLogs('online', [
            $created['id'] => ['POST', 201, null],
            $listed['id'] => ['GET', 200, null],
            $invalid['id'] => ['GET', 400, 'invalid_search'],
            $duplicate['id'] => ['POST', 409, 'duplicate_contact'],
        ], $secrets);
        $this->assertLogs('offline', [
            $offlineGet['id'] => ['GET', 500, 'internal_error'],
            $offlineSearch['id'] => ['GET', 500, 'internal_error'],
            $offlinePost['id'] => ['POST', 500, 'internal_error'],
        ], $secrets);
    }

    /** @param list<int> $ids */
    private function assertPage(int $page, array $ids, int $total, ?string $search = null): void
    {
        $query = http_build_query(['page' => $page, 'search' => $search], encoding_type: PHP_QUERY_RFC3986);
        $body = $this->request(200, path: self::PATH . '?' . $query)['body'];

        self::assertSame($ids, array_column($body['data'], 'id'));
        self::assertSame([
            'page' => $page, 'pageSize' => 8, 'total' => $total, 'totalPages' => (int) ceil($total / 8),
        ], $body['pagination']);
    }

    private function contactCount(): int
    {
        return (int) $this->connection->query('SELECT COUNT(*) FROM contacts')->fetchColumn();
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string> $headers
     * @return array{id: string, body: array<string, mixed>, headers: array<string, list<string>>}
     */
    private function post(
        array $fields,
        array $headers = [self::JSON],
        int $status = 201,
        string $host = self::ONLINE,
    ): array {
        $body = json_encode($fields, JSON_THROW_ON_ERROR);

        return $this->request($status, 'POST', body: $body, headers: $headers, host: $host);
    }

    /**
     * @param list<string> $headers
     * @return array{id: string, body: array<string, mixed>, headers: array<string, list<string>>}
     */
    private function request(
        int $status,
        string $method = 'GET',
        string $path = self::PATH,
        ?string $body = null,
        array $headers = [],
        string $host = self::ONLINE,
    ): array {
        $curl = curl_init($host . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => ['X-Request-ID: ' . self::CLIENT_ID, 'Expect:', ...$headers],
            CURLOPT_PROXY => '',
            CURLOPT_TIMEOUT => 10,
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($curl);
        self::assertIsString($response, curl_error($curl));
        $headerSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        self::assertSame($status, curl_getinfo($curl, CURLINFO_RESPONSE_CODE), "$method $path");

        $lines = explode("\r\n", trim(substr($response, 0, $headerSize)));
        $received = [];
        foreach (array_slice($lines, 1) as $line) {
            [$name, $value] = explode(':', $line, 2);
            $received[strtolower($name)][] = trim($value);
        }
        foreach ([
            'content-type' => 'application/json; charset=utf-8',
            'cache-control' => 'no-store',
            'x-content-type-options' => 'nosniff',
            'referrer-policy' => 'no-referrer',
            'x-frame-options' => 'DENY',
            'content-security-policy' => "default-src 'self'; base-uri 'none'; object-src 'none'; "
                . "frame-ancestors 'none'; form-action 'self'",
        ] as $name => $value) {
            self::assertSame([$value], $received[$name] ?? [], "$method $path ($name)");
        }
        self::assertArrayNotHasKey('access-control-allow-origin', $received);
        $ids = $received['x-request-id'] ?? [];
        self::assertCount(1, $ids);
        $id = $ids[0];
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $id);
        self::assertNotSame(self::CLIENT_ID, $id);
        self::assertArrayNotHasKey($id, $this->requestIds);
        $this->requestIds[$id] = true;

        $payload = json_decode(substr($response, $headerSize), associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        if (str_starts_with($path, self::PATH) && $status >= 400) {
            self::assertSame($id, $payload['request_id'] ?? null);
            self::assertIsString($payload['message'] ?? null);
            self::assertNotSame('', $payload['message']);
        }

        return ['id' => $id, 'body' => $payload, 'headers' => $received];
    }

    /**
     * @param array<string, array{string, int, ?string}> $expected
     * @param list<string> $secrets
     */
    private function assertLogs(string $instance, array $expected, array $secrets): void
    {
        $path = "/api-test-logs/$instance.log";
        $records = [];
        // tee can write the captured stdio a little after PHP emits the response.
        for ($attempt = 0; $attempt < 40; $attempt++) {
            $text = file_get_contents($path);
            if ($text === false) {
                self::fail("Could not read captured logs for $instance.");
            }
            $records = [];
            foreach (explode("\n", $text) as $line) {
                if (!str_starts_with($line, '{')) {
                    continue;
                }
                $record = json_decode($line, associative: true);
                $id = $record['context']['request_id'] ?? '';
                if (isset($expected[$id])) {
                    $records[$id][] = $record;
                }
            }
            if (count($records) === count($expected)) {
                break;
            }
            usleep(25_000);
        }

        foreach ($secrets as $secret) {
            self::assertStringNotContainsString($secret, $text);
        }
        foreach ($expected as $id => [$method, $status, $code]) {
            self::assertCount(1, $records[$id] ?? [], "Expected one structured event for $id");
            $record = $records[$id][0];
            self::assertSame('HTTP request completed.', $record['message']);
            $context = $record['context'];
            self::assertIsNumeric($context['duration_ms']);
            unset($context['duration_ms']);
            $fields = ['request_id' => $id, 'method' => $method, 'route' => self::PATH, 'status' => $status];
            if ($code !== null) {
                $fields['error_code'] = $code;
            }
            self::assertSame($fields, $context);
        }
    }
}
