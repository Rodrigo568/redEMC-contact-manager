<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;

final readonly class ErrorResponder
{
    public function __construct(private JsonResponder $json)
    {
    }

    /** @param array<string, string>|null $errors Mensajes públicos por campo. */
    public function respond(RequestContext $context, ErrorCode $code, ?array $errors = null): ResponseInterface
    {
        [$status, $message] = match ($code) {
            ErrorCode::InvalidRequest => [400, 'Solicitud inválida.'],
            ErrorCode::RouteNotFound => [404, 'Recurso no encontrado.'],
            ErrorCode::MethodNotAllowed => [405, 'Método no permitido.'],
            ErrorCode::InternalError => [500, 'Ocurrió un error interno.'],
            ErrorCode::DatabaseUnavailable => [503, 'El servicio no está disponible temporalmente.'],
        };

        $context->errorCode = $code;
        $payload = ['message' => $message, 'request_id' => $context->id];
        if ($errors !== null) {
            $payload['errors'] = (object) $errors;
        }

        return $this->json->respond($status, $payload);
    }
}
