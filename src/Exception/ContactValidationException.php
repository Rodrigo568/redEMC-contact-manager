<?php

declare(strict_types=1);

namespace App\Exception;

use InvalidArgumentException;

final class ContactValidationException extends InvalidArgumentException
{
    /** @param non-empty-array<'name'|'email'|'phone', string> $errors Public validation messages by field. */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Contact validation failed.');
    }
}
