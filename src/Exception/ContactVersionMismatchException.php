<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

final class ContactVersionMismatchException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The contact representation has changed.');
    }
}
