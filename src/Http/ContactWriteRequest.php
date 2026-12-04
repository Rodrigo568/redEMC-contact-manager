<?php

declare(strict_types=1);

namespace App\Http;

use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;

final readonly class ContactWriteRequest
{
    private const int MAX_BODY_BYTES = 8192;
    private const string JSON_CONTENT_TYPE = '~\A[ \t]*application/json[ \t]*'
        . '(?:;[ \t]*charset[ \t]*=[ \t]*(?:utf-8|"utf-8")[ \t]*)?\z~i';

    /** @param list<string> $allowedOrigins Serialized HTTP(S) origins, as sent by browsers. */
    public function __construct(private array $allowedOrigins, private ErrorResponder $errors)
    {
    }

    public function acceptsOrigin(ServerRequestInterface $request): bool
    {
        $origins = $request->getHeader('Origin');

        return $origins === [] || (
            count($origins) === 1
            && in_array($origins[0], $this->allowedOrigins, true)
            && preg_match('~\Ahttps?://[^/?#@\s,]+\z~', $origins[0]) === 1
            && filter_var($origins[0], FILTER_VALIDATE_URL) !== false
        );
    }

    /** @return array<array-key, mixed>|ResponseInterface Decoded object fields or a public rejection. */
    public function readJson(ServerRequestInterface $request): array|ResponseInterface
    {
        $context = RequestContext::fromRequest($request);
        if (preg_match(self::JSON_CONTENT_TYPE, $request->getHeaderLine('Content-Type')) !== 1) {
            return $this->errors->respond($context, ErrorCode::UnsupportedMediaType);
        }

        $length = $request->getHeaderLine('Content-Length');
        if (preg_match('/\A[0-9]+\z/', $length) === 1 && (int) $length > self::MAX_BODY_BYTES) {
            return $this->errors->respond($context, ErrorCode::ContentTooLarge);
        }

        $stream = $request->getBody();
        $body = '';
        $atEnd = $stream->eof();
        while (!$atEnd && strlen($body) <= self::MAX_BODY_BYTES) {
            $chunk = $stream->read(self::MAX_BODY_BYTES + 1 - strlen($body));
            $atEnd = $stream->eof();
            if ($chunk === '' && !$atEnd) {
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

        return get_object_vars($fields);
    }
}
