<?php

declare(strict_types=1);

namespace App\Http;

enum ErrorCode: string
{
    case InvalidRequest = 'invalid_request';
    case RouteNotFound = 'route_not_found';
    case MethodNotAllowed = 'method_not_allowed';
    case InternalError = 'internal_error';
    case DatabaseUnavailable = 'database_unavailable';
}
