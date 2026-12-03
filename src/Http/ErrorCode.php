<?php

declare(strict_types=1);

namespace App\Http;

enum ErrorCode: string
{
    case InvalidRequest = 'invalid_request';
    case InvalidJson = 'invalid_json';
    case InvalidPage = 'invalid_page';
    case InvalidSearch = 'invalid_search';
    case OriginNotAllowed = 'origin_not_allowed';
    case RouteNotFound = 'route_not_found';
    case MethodNotAllowed = 'method_not_allowed';
    case DuplicateContact = 'duplicate_contact';
    case ContentTooLarge = 'content_too_large';
    case UnsupportedMediaType = 'unsupported_media_type';
    case ContactValidationFailed = 'contact_validation_failed';
    case InternalError = 'internal_error';
    case DatabaseUnavailable = 'database_unavailable';
}
