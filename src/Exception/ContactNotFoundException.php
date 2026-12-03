<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

final class ContactNotFoundException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Contact not found.');
    }
}
