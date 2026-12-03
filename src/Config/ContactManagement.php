<?php

declare(strict_types=1);

namespace App\Config;

final class ContactManagement
{
    public static function isEnabled(string|false $environment, string|false $flag): bool
    {
        return $flag === 'true' && in_array($environment, ['development', 'test'], true);
    }
}
