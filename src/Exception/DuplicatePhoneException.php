<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

final class DuplicatePhoneException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The contact phone is already registered.');
    }
}
