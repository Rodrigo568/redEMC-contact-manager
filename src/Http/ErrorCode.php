<?php

declare(strict_types=1);

namespace App\Http;

enum ErrorCode: string
{
    case InvalidRequest = 'invalid_request';
    case InvalidJson = 'invalid_json';
    case InvalidPage = 'invalid_page';
    case InvalidSearch = 'invalid_search';
    case InvalidContactId = 'invalid_contact_id';
    case InvalidIfMatch = 'invalid_if_match';
    case UnexpectedBody = 'unexpected_body';
    case OriginNotAllowed = 'origin_not_allowed';
    case RouteNotFound = 'route_not_found';
    case ContactNotFound = 'contact_not_found';
    case MethodNotAllowed = 'method_not_allowed';
    case DuplicateContact = 'duplicate_contact';
    case ContactVersionMismatch = 'contact_version_mismatch';
    case ContentTooLarge = 'content_too_large';
    case UnsupportedMediaType = 'unsupported_media_type';
    case ContactValidationFailed = 'contact_validation_failed';
    case IfMatchRequired = 'if_match_required';
    case InternalError = 'internal_error';
    case DatabaseUnavailable = 'database_unavailable';
}
