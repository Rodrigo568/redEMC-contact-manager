<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exception\ContactValidationException;
use App\Validator\ContactValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ContactValidatorTest extends TestCase
{
    public function testNormalizesAccentsAndEnyeWhilePreservingInternalSpacesAndEmailTags(): void
    {
        $contact = (new ContactValidator())->validate([
            'name' => "  Mari\u{0301}a  Nu\u{0301}n\u{0303}ez  ",
            'email' => 'First.Last+Tag@Example.INVALID',
            'phone' => '091234567',
        ]);

        self::assertSame('María  Núñez', $contact->name);
        self::assertSame('first.last+tag@example.invalid', $contact->email);
        self::assertSame('091234567', $contact->phone);
    }

    public function testAcceptsPrecomposedNamesAndLettersOutsideTheLatinAlphabet(): void
    {
        $contact = (new ContactValidator())->validate([
            'name' => 'Ángela Muñoz 山田',
            'email' => 'fixture@example.invalid',
        ]);

        self::assertSame('Ángela Muñoz 山田', $contact->name);
    }

    public function testCountsNameCharactersAfterNormalizationAndTrimming(): void
    {
        $contact = (new ContactValidator())->validate([
            'name' => '  ' . str_repeat("A\u{0301}", 150) . '  ',
            'email' => 'fixture@example.invalid',
        ]);

        self::assertSame(str_repeat('Á', 150), $contact->name);
    }

    public function testAcceptsEmailAtTheAddressLocalPartAndDomainLabelLimits(): void
    {
        $domain = str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.' . str_repeat('d', 61);
        $email = str_repeat('A', 64) . '@' . $domain;

        $contact = (new ContactValidator())->validate(['name' => 'Contacto', 'email' => $email]);

        self::assertSame(strtolower($email), $contact->email);
    }

    public function testAcceptsAsciiDotAtomPunctuationAndInternalDomainHyphens(): void
    {
        $email = "A!#\$%&'*+/=?^_\x60{|}~-Tag.Other@Sub-Domain.Example";

        $contact = (new ContactValidator())->validate(['name' => 'Contacto', 'email' => $email]);

        self::assertSame(strtolower($email), $contact->email);
    }

    /** @param array{phone?: string|null} $phoneFields */
    #[DataProvider('emptyPhones')]
    public function testNormalizesOptionalPhoneToNull(array $phoneFields): void
    {
        $contact = (new ContactValidator())->validate([
            'name' => 'Contacto',
            'email' => 'fixture@example.invalid',
            ...$phoneFields,
        ]);

        self::assertNull($contact->phone);
    }

    /** @return iterable<string, array{array{phone?: string|null}}> */
    public static function emptyPhones(): iterable
    {
        yield 'omitted' => [[]];
        yield 'explicit null' => [['phone' => null]];
        yield 'empty string' => [['phone' => '']];
    }

    public function testIncludesOnlyRegistrationFieldsInTheDto(): void
    {
        $contact = (new ContactValidator())->validate([
            'name' => 'Contacto',
            'email' => 'fixture@example.invalid',
            'id' => 25,
            'created_at' => '2025-01-01T00:00:00+00:00',
        ]);

        self::assertSame(
            ['name' => 'Contacto', 'email' => 'fixture@example.invalid', 'phone' => null],
            get_object_vars($contact),
        );
    }

    public function testReportsBothMissingRequiredFields(): void
    {
        try {
            (new ContactValidator())->validate([]);
            self::fail('Expected a validation exception.');
        } catch (ContactValidationException $exception) {
            self::assertSame([
                'name' => 'El nombre es obligatorio.',
                'email' => 'El email es obligatorio.',
            ], $exception->errors);
        }
    }

    #[DataProvider('invalidFields')]
    public function testReportsTheFieldAndReasonForInvalidValues(string $field, mixed $value, string $message): void
    {
        $fields = ['name' => 'Contacto', 'email' => 'fixture@example.invalid'];
        $fields[$field] = $value;

        try {
            (new ContactValidator())->validate($fields);
            self::fail('Expected a validation exception.');
        } catch (ContactValidationException $exception) {
            self::assertSame([$field => $message], $exception->errors);
        }
    }

    /** @return iterable<string, array{string, mixed, string}> */
    public static function invalidFields(): iterable
    {
        $nameFormat = 'El nombre solo puede contener letras y espacios.';
        $emailFormat = 'El email debe tener un formato válido con un dominio que contenga al menos un punto.';
        $phoneFormat = 'El teléfono debe comenzar con 09 y contener nueve dígitos del 0 al 9.';

        yield 'empty name' => ['name', '', 'El nombre es obligatorio.'];
        yield 'name of ASCII spaces' => ['name', '   ', 'El nombre es obligatorio.'];
        yield 'name as null' => ['name', null, 'El nombre debe ser texto.'];
        yield 'name as integer' => ['name', 123, 'El nombre debe ser texto.'];
        yield 'name as array' => ['name', ['Contacto'], 'El nombre debe ser texto.'];
        yield 'name with invalid UTF-8' => ['name', "\xFF", 'El nombre debe estar codificado en UTF-8.'];
        yield 'name with 151 normalized characters' => [
            'name', str_repeat("n\u{0303}", 151), 'El nombre no puede superar los 150 caracteres.',
        ];
        yield 'name with digit' => ['name', 'Contacto1', $nameFormat];
        yield 'name with hyphen' => ['name', 'Ana-María', $nameFormat];
        yield 'name with apostrophe' => ['name', "D'Angelo", $nameFormat];
        yield 'name with initial tab' => ['name', "\tContacto", $nameFormat];
        yield 'name with final line break' => ['name', "Contacto\n", $nameFormat];
        yield 'name with CRLF' => ['name', "Ana\r\nMaría", $nameFormat];
        yield 'name with Unicode line separator' => ['name', "Ana\u{2028}María", $nameFormat];
        yield 'name with non-breaking space at the edge' => ['name', "\u{00A0}Contacto ", $nameFormat];
        yield 'name with a combining mark that remains after NFC' => ['name', "x\u{0301}", $nameFormat];
        yield 'name with zero-width space' => ['name', "Ana\u{200B}María", $nameFormat];
        yield 'name with NUL' => ['name', "Contacto\0", $nameFormat];
        yield 'name with emoji' => ['name', "Contacto\u{1F600}", $nameFormat];

        yield 'empty email' => ['email', '', 'El email es obligatorio.'];
        yield 'email as null' => ['email', null, 'El email debe ser texto.'];
        yield 'email as boolean' => ['email', false, 'El email debe ser texto.'];
        yield 'email as object' => ['email', new stdClass(), 'El email debe ser texto.'];
        yield 'email with leading space' => ['email', ' user@example.invalid', $emailFormat];
        yield 'email with internal space' => ['email', 'first last@example.invalid', $emailFormat];
        yield 'email with final line break' => ['email', "user@example.invalid\n", $emailFormat];
        yield 'email with non-ASCII local part' => ['email', 'á@example.invalid', $emailFormat];
        yield 'email with non-ASCII domain' => ['email', 'user@ejémplo.invalid', $emailFormat];
        yield 'email with consecutive local dots' => ['email', 'a..b@example.invalid', $emailFormat];
        yield 'email with initial local dot' => ['email', '.user@example.invalid', $emailFormat];
        yield 'email with final local dot' => ['email', 'user.@example.invalid', $emailFormat];
        yield 'email with quoted local part' => ['email', '"user"@example.invalid', $emailFormat];
        yield 'email with two at signs' => ['email', 'user@@example.invalid', $emailFormat];
        yield 'email with one domain label' => ['email', 'user@localhost', $emailFormat];
        yield 'email with an empty domain label' => ['email', 'user@example..invalid', $emailFormat];
        yield 'email with a final domain dot' => ['email', 'user@example.invalid.', $emailFormat];
        yield 'email with initial domain hyphen' => ['email', 'user@-example.invalid', $emailFormat];
        yield 'email with final domain hyphen' => ['email', 'user@example-.invalid', $emailFormat];
        yield 'email with domain underscore' => ['email', 'user@exam_ple.invalid', $emailFormat];
        yield 'email with a 64-character domain label' => [
            'email', 'user@' . str_repeat('a', 64) . '.invalid', $emailFormat,
        ];
        yield 'email with a 65-character local part' => [
            'email', str_repeat('a', 65) . '@example.invalid',
            'La parte del email anterior a @ no puede superar los 64 caracteres.',
        ];
        $longDomain = str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.' . str_repeat('d', 62);
        yield 'email with 255 characters' => [
            'email', str_repeat('a', 64) . '@' . $longDomain,
            'El email no puede superar los 254 caracteres ASCII.',
        ];

        yield 'phone as integer' => ['phone', 91234567, 'El teléfono debe ser texto.'];
        yield 'phone as float' => ['phone', 91234567.0, 'El teléfono debe ser texto.'];
        yield 'phone as array' => ['phone', ['091234567'], 'El teléfono debe ser texto.'];
        yield 'phone with spaces only' => ['phone', ' ', $phoneFormat];
        yield 'phone with initial space' => ['phone', ' 091234567', $phoneFormat];
        yield 'phone with final space' => ['phone', '091234567 ', $phoneFormat];
        yield 'phone with final line break' => ['phone', "091234567\n", $phoneFormat];
        yield 'phone with Unicode digit' => ['phone', "09123456\u{0667}", $phoneFormat];
        yield 'phone with international prefix' => ['phone', '+59891234567', $phoneFormat];
        yield 'phone with hyphens' => ['phone', '091-234-567', $phoneFormat];
        yield 'phone with wrong prefix' => ['phone', '081234567', $phoneFormat];
        yield 'phone with eight digits' => ['phone', '09123456', $phoneFormat];
        yield 'phone with ten digits' => ['phone', '0912345678', $phoneFormat];
    }
}
