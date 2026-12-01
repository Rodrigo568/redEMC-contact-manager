<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

final class DuplicateEmailException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The contact email is already registered.');
    }
}
