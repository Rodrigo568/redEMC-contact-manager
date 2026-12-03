<?php

declare(strict_types=1);

namespace App\Exception;

use InvalidArgumentException;

final class InvalidContactSearchException extends InvalidArgumentException
{
    /** @param string $error Public message for the search field. */
    public function __construct(public readonly string $error)
    {
        parent::__construct('Contact search validation failed.');
    }
}
