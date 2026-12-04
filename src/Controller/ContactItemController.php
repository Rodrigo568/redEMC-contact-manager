<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\ContactNotFoundException;
use App\Exception\ContactValidationException;
use App\Exception\ContactVersionMismatchException;
use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
use App\Http\ContactWriteRequest;
use App\Http\ErrorCode;
use App\Http\ErrorResponder;
use App\Http\JsonResponder;
use App\Http\RequestContext;
use App\Model\ContactRepresentation;
use App\Service\ContactService;
use LogicException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SensitiveParameter;

final readonly class ContactItemController implements RequestHandlerInterface
{
    private const int MAX_ID = 4294967295;

    public function __construct(
        private ContactService $contacts,
        private ContactWriteRequest $writeRequest,
        private JsonResponder $json,
        private ErrorResponder $errors,
        private ResponseFactoryInterface $responses,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $context = RequestContext::fromRequest($request);
        $parameter = $request->getAttribute('id');
        if (
            !is_string($parameter) || preg_match('/\A[1-9][0-9]{0,9}\z/', $parameter) !== 1
            || ($id = (int) $parameter) > self::MAX_ID
        ) {
            return $this->errors->respond($context, ErrorCode::InvalidContactId, [
                'id' => 'El identificador debe ser un entero entre 1 y 4294967295, sin ceros iniciales.',
            ]);
        }

        try {
            if ($request->getMethod() === 'GET') {
                $body = ContactRepresentation::encode($this->contacts->find($id));

                return $this->json->respondEncoded(200, $body)
                    ->withHeader('ETag', '"' . ContactRepresentation::fingerprint($body) . '"');
            }

            if (!$this->writeRequest->acceptsOrigin($request)) {
                return $this->errors->respond($context, ErrorCode::OriginNotAllowed);
            }
            $tags = $request->getHeader('If-Match');
            if ($tags === []) {
                return $this->errors->respond($context, ErrorCode::IfMatchRequired);
            }
            if (count($tags) !== 1 || preg_match('/\A"([0-9a-f]{64})"\z/', $tags[0], $match) !== 1) {
                return $this->errors->respond($context, ErrorCode::InvalidIfMatch);
            }

            return match ($request->getMethod()) {
                'PUT' => $this->update($request, $id, $match[1]),
                'DELETE' => $this->delete($request, $id, $match[1]),
                default => throw new LogicException('The contact item handler received an unregistered method.'),
            };
        } catch (ContactNotFoundException) {
            return $this->errors->respond($context, ErrorCode::ContactNotFound);
        } catch (ContactVersionMismatchException) {
            return $this->errors->respond($context, ErrorCode::ContactVersionMismatch);
        } catch (ContactValidationException | DuplicateEmailException | DuplicatePhoneException $exception) {
            return $this->errors->contactWriteFailure($context, $exception);
        }
    }

    private function update(
        ServerRequestInterface $request,
        int $id,
        #[SensitiveParameter] string $fingerprint,
    ): ResponseInterface {
        $fields = $this->writeRequest->readJson($request);
        if ($fields instanceof ResponseInterface) {
            return $fields;
        }

        $contact = $this->contacts->update($id, $fields, $fingerprint);

        return $this->json->respond(200, ContactRepresentation::fields($contact));
    }

    private function delete(
        ServerRequestInterface $request,
        int $id,
        #[SensitiveParameter] string $fingerprint,
    ): ResponseInterface {
        $body = $request->getBody();
        $firstByte = $body->eof() ? '' : $body->read(1);
        if ($firstByte !== '' || !$body->eof()) {
            return $this->errors->respond(RequestContext::fromRequest($request), ErrorCode::UnexpectedBody);
        }

        $this->contacts->delete($id, $fingerprint);

        return $this->responses->createResponse(204);
    }
}
