<?php

declare(strict_types=1);

namespace App\Http;

use App\Exception\ContactValidationException;
use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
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
            ErrorCode::InvalidJson => [400, 'El cuerpo debe ser un objeto JSON válido en UTF-8.'],
            ErrorCode::InvalidPage => [400, 'Parámetro de paginación inválido.'],
            ErrorCode::InvalidSearch => [400, 'Parámetro de búsqueda inválido.'],
            ErrorCode::InvalidContactId => [400, 'Identificador de contacto inválido.'],
            ErrorCode::InvalidIfMatch => [400, 'La cabecera If-Match debe contener una única etiqueta válida.'],
            ErrorCode::UnexpectedBody => [400, 'La solicitud de eliminación debe enviarse sin cuerpo.'],
            ErrorCode::OriginNotAllowed => [403, 'Origen de la solicitud no permitido.'],
            ErrorCode::RouteNotFound => [404, 'Recurso no encontrado.'],
            ErrorCode::ContactNotFound => [404, 'El contacto no existe.'],
            ErrorCode::MethodNotAllowed => [405, 'Método no permitido.'],
            ErrorCode::DuplicateContact => [409, 'Ya existe un contacto con ese dato.'],
            ErrorCode::ContactVersionMismatch => [412, 'El contacto cambió. Volvé a consultarlo antes de continuar.'],
            ErrorCode::ContentTooLarge => [413, 'El cuerpo de la solicitud supera el límite de 8 KiB.'],
            ErrorCode::UnsupportedMediaType => [415, 'El tipo de contenido debe ser application/json en UTF-8.'],
            ErrorCode::ContactValidationFailed => [422, 'Revisa los campos indicados.'],
            ErrorCode::IfMatchRequired => [428, 'Consultá el contacto y enviá su etiqueta en la cabecera If-Match.'],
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

    public function contactWriteFailure(
        RequestContext $context,
        ContactValidationException|DuplicateEmailException|DuplicatePhoneException $exception,
    ): ResponseInterface {
        return match (true) {
            $exception instanceof ContactValidationException =>
                $this->respond($context, ErrorCode::ContactValidationFailed, $exception->errors),
            $exception instanceof DuplicateEmailException =>
                $this->respond($context, ErrorCode::DuplicateContact, ['email' => 'El email ya está registrado.']),
            $exception instanceof DuplicatePhoneException =>
                $this->respond($context, ErrorCode::DuplicateContact, ['phone' => 'El teléfono ya está registrado.']),
        };
    }
}
