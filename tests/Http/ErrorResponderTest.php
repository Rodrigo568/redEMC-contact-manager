<?php

declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\ErrorCode;
use App\Http\ErrorResponder;
use App\Http\JsonResponder;
use App\Http\RequestContext;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\StreamFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ErrorResponderTest extends TestCase
{
    /** @param array<string, string> $fieldErrors */
    #[DataProvider('fieldErrors')]
    public function testEncodesFieldErrorsAsAJsonObject(array $fieldErrors): void
    {
        $responder = new ErrorResponder(new JsonResponder(new ResponseFactory(), new StreamFactory()));
        $context = new RequestContext();
        $response = $responder->respond($context, ErrorCode::InvalidRequest, $fieldErrors);
        $payload = json_decode((string) $response->getBody(), flags: JSON_THROW_ON_ERROR);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertInstanceOf(stdClass::class, $payload);
        self::assertSame('Solicitud inválida.', $payload->message);
        self::assertSame($context->id, $payload->request_id);
        self::assertInstanceOf(stdClass::class, $payload->errors);
        self::assertSame($fieldErrors, get_object_vars($payload->errors));
        self::assertSame(ErrorCode::InvalidRequest, $context->errorCode);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function fieldErrors(): iterable
    {
        yield 'errors by field' => [['name' => 'Indica un nombre.', 'email' => 'Indica un correo válido.']];
        yield 'empty object' => [[]];
    }
}
