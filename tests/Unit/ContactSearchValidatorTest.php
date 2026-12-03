<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exception\InvalidContactSearchException;
use App\Validator\ContactSearchValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContactSearchValidatorTest extends TestCase
{
    #[DataProvider('queries')]
    public function testNormalizesTheTermOrReturnsNullForAnUnfilteredListing(string $query, ?string $expected): void
    {
        self::assertSame($expected, new ContactSearchValidator()->validate($query));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function queries(): iterable
    {
        yield 'omitted' => ['page=2&unrelated=%ZZ', null];
        yield 'empty' => ['search=', null];
        yield 'bare parameter' => ['search', null];
        yield 'ASCII spaces only' => ['search=%20++%20', null];
        yield 'form encoding and internal spaces' => ['search=+MAR%C3%8DA++PE%C3%91A%20', 'MARÍA  PEÑA'];
        yield 'NFC and encoded name' => ['%73earch=' . rawurlencode(" Pin\u{0303}o "), 'Piño'];
        yield 'non-ASCII space' => ['search=' . rawurlencode("\u{00a0}Ana\u{00a0}"), "\u{00a0}Ana\u{00a0}"];
        yield 'punctuation and one decoding pass' => ['search=a%2Bb%25_%21%26c=d%255F', 'a+b%_!&c=d%5F'];
        yield 'NFC limit' => ['search=' . rawurlencode(str_repeat("e\u{0301}", 254)), str_repeat('é', 254)];
        yield 'code points and not bytes' => ['search=' . rawurlencode(str_repeat('🙂', 254)), str_repeat('🙂', 254)];
    }

    #[DataProvider('invalidQueries')]
    public function testRejectsInvalidTermsWithAControlledMessage(string $query, string $error): void
    {
        try {
            new ContactSearchValidator()->validate($query);
            self::fail('Expected an invalid search exception.');
        } catch (InvalidContactSearchException $exception) {
            self::assertSame('Contact search validation failed.', $exception->getMessage());
            self::assertSame($error, $exception->error);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidQueries(): iterable
    {
        $shape = 'Enviá un único texto para la búsqueda.';
        $encoding = 'La búsqueda debe estar codificada en UTF-8.';
        $controls = 'Ingresá la búsqueda en una sola línea, sin caracteres de control.';

        yield 'array' => ['search%5B%5D=Ana', $shape];
        yield 'nested array' => ['search%5Bkey%5D%5B0%5D=Ana', $shape];
        yield 'repeated even if empty' => ['search=&%73earch=Ana', $shape];
        yield 'array replaced with scalar' => ['search%5B0%5D=Ana&search=Bea', $shape];
        yield 'incomplete URL encoding' => ['search=%2', $encoding];
        yield 'invalid URL encoding' => ['search=%QQ', $encoding];
        yield 'invalid UTF-8' => ['search=%C3%28', $encoding];
        yield 'NUL' => ['search=Ana%00', $controls];
        yield 'tab' => ['search=Ana%09', $controls];
        yield 'CRLF' => ['search=Ana%0D%0A', $controls];
        yield 'C1 control' => ['search=Ana%C2%85', $controls];
        yield 'Unicode line separator' => ['search=Ana%E2%80%A8', $controls];
        yield 'Unicode paragraph separator' => ['search=Ana%E2%80%A9', $controls];
        yield 'NFC over limit' => [
            'search=' . rawurlencode(str_repeat("e\u{0301}", 255)),
            'La búsqueda no puede superar los 254 caracteres.',
        ];
    }
}
