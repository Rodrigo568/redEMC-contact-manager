<?php

declare(strict_types=1);

namespace App\Validator;

use App\Dto\CreateContactData;
use App\Exception\ContactValidationException;
use Normalizer;
use RuntimeException;
use SensitiveParameter;

final class ContactValidator
{
    private const string EMAIL_ATOM = '[A-Za-z0-9!#$%&\'*+/=?^_\x60{|}\x7E-]+';
    private const string DOMAIN_LABEL = '[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?';
    private const string EMAIL_PATTERN = '~\A(?<local>' . self::EMAIL_ATOM . '(?:\.' . self::EMAIL_ATOM . ')*)@'
        . self::DOMAIN_LABEL . '(?:\.' . self::DOMAIN_LABEL . ')+\z~';

    /**
     * @param array<array-key, mixed> $fields Raw form fields.
     * @throws ContactValidationException If one or more fields are invalid.
     * @throws RuntimeException If Unicode normalization fails on valid UTF-8.
     */
    public function validate(#[SensitiveParameter] array $fields): CreateContactData
    {
        $nameInput = array_key_exists('name', $fields) ? $fields['name'] : '';
        $emailInput = array_key_exists('email', $fields) ? $fields['email'] : '';

        [$name, $nameError] = self::validateName($nameInput);
        [$email, $emailError] = self::validateEmail($emailInput);
        [$phone, $phoneError] = self::validatePhone($fields['phone'] ?? null);

        $errors = array_filter(
            ['name' => $nameError, 'email' => $emailError, 'phone' => $phoneError],
            static fn (?string $error): bool => $error !== null,
        );
        if ($errors !== []) {
            throw new ContactValidationException($errors);
        }

        return new CreateContactData($name, $email, $phone);
    }

    /** @return array{string, ?string} The normalized value and its validation error, if any. */
    private static function validateName(#[SensitiveParameter] mixed $value): array
    {
        if (!is_string($value)) {
            return ['', 'El nombre debe ser texto.'];
        }

        $value = trim($value, ' ');
        if ($value === '') {
            return ['', 'El nombre es obligatorio.'];
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            return ['', 'El nombre debe estar codificado en UTF-8.'];
        }

        $name = Normalizer::normalize($value, Normalizer::FORM_C);
        if ($name === false) {
            throw new RuntimeException('Could not normalize the contact name.');
        }

        $error = match (true) {
            mb_strlen($name, 'UTF-8') > 150 => 'El nombre no puede superar los 150 caracteres.',
            preg_match('/\A[\p{L} ]+\z/u', $name) !== 1 => 'El nombre solo puede contener letras y espacios.',
            default => null,
        };

        return [$name, $error];
    }

    /** @return array{string, ?string} */
    private static function validateEmail(#[SensitiveParameter] mixed $value): array
    {
        if (!is_string($value)) {
            return ['', 'El email debe ser texto.'];
        }
        if ($value === '') {
            return ['', 'El email es obligatorio.'];
        }
        if (strlen($value) > 254) {
            return ['', 'El email no puede superar los 254 caracteres ASCII.'];
        }
        if (preg_match(self::EMAIL_PATTERN, $value, $matches) !== 1) {
            return ['', 'El email debe tener un formato válido con un dominio que contenga al menos un punto.'];
        }
        if (strlen($matches['local']) > 64) {
            return ['', 'La parte del email anterior a @ no puede superar los 64 caracteres.'];
        }

        return [strtolower($value), null];
    }

    /** @return array{?string, ?string} */
    private static function validatePhone(#[SensitiveParameter] mixed $value): array
    {
        if ($value === null || $value === '') {
            return [null, null];
        }
        if (!is_string($value)) {
            return [null, 'El teléfono debe ser texto.'];
        }
        if (preg_match('/\A09[0-9]{7}\z/', $value) !== 1) {
            return [null, 'El teléfono debe comenzar con 09 y contener nueve dígitos del 0 al 9.'];
        }

        return [$value, null];
    }
}
