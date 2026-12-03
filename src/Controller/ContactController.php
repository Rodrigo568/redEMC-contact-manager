<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\ContactValidationException;
use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
use App\Exception\InvalidContactSearchException;
use App\Http\ErrorCode;
use App\Http\ErrorResponder;
use App\Http\JsonResponder;
use App\Http\RequestContext;
use App\Model\Contact;
use App\Service\ContactService;
use App\Validator\ContactSearchValidator;
use DateTimeZone;
use JsonException;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use stdClass;

final readonly class ContactController implements RequestHandlerInterface
{
    private const int MAX_BODY_BYTES = 8192;
    private const string JSON_CONTENT_TYPE = '~\A[ \t]*application/json[ \t]*'
        . '(?:;[ \t]*charset[ \t]*=[ \t]*(?:utf-8|"utf-8")[ \t]*)?\z~i';

    /** @param list<string> $allowedOrigins Serialized HTTP(S) origins, as sent by browsers. */
    public function __construct(
        private ContactService $contacts,
        private ContactSearchValidator $searchValidator,
        private JsonResponder $json,
        private ErrorResponder $errors,
        private array $allowedOrigins,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return match ($request->getMethod()) {
            'GET' => $this->listContacts($request),
            'POST' => $this->createContact($request),
            default => throw new LogicException('The contact handler received an unregistered method.'),
        };
    }

    private function listContacts(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $value = array_key_exists('page', $query) ? $query['page'] : '1';
        if (
            !is_string($value)
            || preg_match('/\A[1-9][0-9]*\z/', $value) !== 1
            || ($page = filter_var($value, FILTER_VALIDATE_INT)) === false
        ) {
            return $this->errors->respond(RequestContext::fromRequest($request), ErrorCode::InvalidPage, [
                'page' => 'La página debe ser un entero positivo dentro del rango admitido, sin ceros iniciales.',
            ]);
        }

        // La query original conserva repeticiones y secuencias que el parser de PHP puede normalizar.
        $rawQuery = $request->getServerParams()['QUERY_STRING'] ?? $request->getUri()->getQuery();
        try {
            $search = $this->searchValidator->validate($rawQuery);
        } catch (InvalidContactSearchException $exception) {
            return $this->errors->respond(RequestContext::fromRequest($request), ErrorCode::InvalidSearch, [
                'search' => $exception->error,
            ]);
        }

        $result = $this->contacts->paginate($page, $search);

        return $this->json->respond(200, [
            'data' => array_map(self::serializeContact(...), $result['contacts']),
            'pagination' => [
                'page' => $result['page'],
                'pageSize' => $result['pageSize'],
                'total' => $result['total'],
                'totalPages' => $result['totalPages'],
            ],
        ]);
    }

    private function createContact(ServerRequestInterface $request): ResponseInterface
    {
        $context = RequestContext::fromRequest($request);
        if (!$this->acceptsOrigin($request)) {
            return $this->errors->respond($context, ErrorCode::OriginNotAllowed);
        }
        if (preg_match(self::JSON_CONTENT_TYPE, $request->getHeaderLine('Content-Type')) !== 1) {
            return $this->errors->respond($context, ErrorCode::UnsupportedMediaType);
        }

        $length = $request->getHeaderLine('Content-Length');
        if (preg_match('/\A[0-9]+\z/', $length) === 1 && (int) $length > self::MAX_BODY_BYTES) {
            return $this->errors->respond($context, ErrorCode::ContentTooLarge);
        }

        $stream = $request->getBody();
        $body = '';
        while (!$stream->eof() && strlen($body) <= self::MAX_BODY_BYTES) {
            $chunk = $stream->read(self::MAX_BODY_BYTES + 1 - strlen($body));
            if ($chunk === '' && !$stream->eof()) {
                return $this->errors->respond($context, ErrorCode::InvalidJson);
            }
            $body .= $chunk;
        }
        if (strlen($body) > self::MAX_BODY_BYTES) {
            return $this->errors->respond($context, ErrorCode::ContentTooLarge);
        }

        try {
            $fields = json_decode($body, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->errors->respond($context, ErrorCode::InvalidJson);
        }
        if (!$fields instanceof stdClass) {
            return $this->errors->respond($context, ErrorCode::InvalidJson);
        }

        try {
            $contact = $this->contacts->register(get_object_vars($fields));
        } catch (ContactValidationException $exception) {
            return $this->errors->respond($context, ErrorCode::ContactValidationFailed, $exception->errors);
        } catch (DuplicateEmailException) {
            return $this->errors->respond($context, ErrorCode::DuplicateContact, [
                'email' => 'El email ya está registrado.',
            ]);
        } catch (DuplicatePhoneException) {
            return $this->errors->respond($context, ErrorCode::DuplicateContact, [
                'phone' => 'El teléfono ya está registrado.',
            ]);
        }

        return $this->json->respond(201, self::serializeContact($contact));
    }

    private function acceptsOrigin(ServerRequestInterface $request): bool
    {
        $origins = $request->getHeader('Origin');

        return $origins === [] || (
            count($origins) === 1
            && in_array($origins[0], $this->allowedOrigins, true)
            && preg_match('~\Ahttps?://[^/?#@\s,]+\z~', $origins[0]) === 1
            && filter_var($origins[0], FILTER_VALIDATE_URL) !== false
        );
    }

    /** @return array{id: int, name: string, email: string, phone: ?string, created_at: string} */
    private static function serializeContact(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'email' => $contact->email,
            'phone' => $contact->phone,
            'created_at' => $contact->createdAt->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
        ];
    }
}
