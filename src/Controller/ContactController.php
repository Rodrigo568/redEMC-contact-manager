<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\ContactValidationException;
use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
use App\Exception\InvalidContactSearchException;
use App\Http\ContactWriteRequest;
use App\Http\ErrorCode;
use App\Http\ErrorResponder;
use App\Http\JsonResponder;
use App\Http\RequestContext;
use App\Model\ContactRepresentation;
use App\Service\ContactService;
use App\Validator\ContactSearchValidator;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class ContactController implements RequestHandlerInterface
{
    public function __construct(
        private ContactService $contacts,
        private ContactSearchValidator $searchValidator,
        private JsonResponder $json,
        private ErrorResponder $errors,
        private ContactWriteRequest $writeRequest,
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
        $queryString = $request->getServerParams()['QUERY_STRING'] ?? null;
        $rawQuery = is_string($queryString) ? $queryString : $request->getUri()->getQuery();
        try {
            $search = $this->searchValidator->validate($rawQuery);
        } catch (InvalidContactSearchException $exception) {
            return $this->errors->respond(RequestContext::fromRequest($request), ErrorCode::InvalidSearch, [
                'search' => $exception->error,
            ]);
        }

        $result = $this->contacts->paginate($page, $search);

        return $this->json->respond(200, [
            'data' => array_map(ContactRepresentation::fields(...), $result['contacts']),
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
        if (!$this->writeRequest->acceptsOrigin($request)) {
            return $this->errors->respond($context, ErrorCode::OriginNotAllowed);
        }
        $fields = $this->writeRequest->readJson($request);
        if ($fields instanceof ResponseInterface) {
            return $fields;
        }

        try {
            $contact = $this->contacts->register($fields);
        } catch (ContactValidationException | DuplicateEmailException | DuplicatePhoneException $exception) {
            return $this->errors->contactWriteFailure($context, $exception);
        }

        return $this->json->respond(201, ContactRepresentation::fields($contact));
    }
}
