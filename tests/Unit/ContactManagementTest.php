<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Config\ContactManagement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContactManagementTest extends TestCase
{
    #[DataProvider('settings')]
    public function testRequiresExplicitOptInInAnAllowedEnvironment(
        string|false $environment,
        string|false $flag,
        bool $enabled,
    ): void {
        self::assertSame($enabled, ContactManagement::isEnabled($environment, $flag));
    }

    /** @return iterable<string, array{string|false, string|false, bool}> */
    public static function settings(): iterable
    {
        yield 'development' => ['development', 'true', true];
        yield 'test' => ['test', 'true', true];
        yield 'production with opt-in' => ['production', 'true', false];
        yield 'unknown environment' => ['staging', 'true', false];
        yield 'unset environment' => [false, 'true', false];
        yield 'unset flag' => ['development', false, false];
        yield 'disabled flag' => ['test', 'false', false];
        yield 'empty flag' => ['test', '', false];
        yield 'unknown flag' => ['test', '1', false];
        yield 'non-canonical flag' => ['test', 'TRUE', false];
    }
}
