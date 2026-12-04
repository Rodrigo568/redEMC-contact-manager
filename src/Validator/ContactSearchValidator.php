<?php

declare(strict_types=1);

namespace App\Validator;

use App\Exception\InvalidContactSearchException;
use Normalizer;
use RuntimeException;
use SensitiveParameter;

final class ContactSearchValidator
{
    private const int MAX_LENGTH = 254;

    /**
     * Reads the form-encoded search parameter and returns null for an unfiltered listing.
     *
     * @throws InvalidContactSearchException If the search parameter has an invalid shape or value.
     * @throws RuntimeException If Unicode normalization fails on valid UTF-8.
     */
    public function validate(#[SensitiveParameter] string $query): ?string
    {
        $term = null;
        foreach (explode('&', $query) as $parameter) {
            [$key, $value] = array_pad(explode('=', $parameter, limit: 2), 2, '');
            $key = urldecode($key);
            if (str_starts_with($key, 'search[') || ($key === 'search' && $term !== null)) {
                throw new InvalidContactSearchException('Enviá un único texto para la búsqueda.');
            }
            if ($key !== 'search') {
                continue;
            }
            if (preg_match('/%(?![a-f0-9]{2})/i', $value) === 1) {
                throw new InvalidContactSearchException('La búsqueda debe estar codificada en UTF-8.');
            }
            $term = urldecode($value);
        }

        $term = trim($term ?? '', ' ');
        if ($term === '') {
            return null;
        }
        if (!mb_check_encoding($term, 'UTF-8')) {
            throw new InvalidContactSearchException('La búsqueda debe estar codificada en UTF-8.');
        }
        if (preg_match('/[\p{Cc}\x{2028}\x{2029}]/u', $term) === 1) {
            throw new InvalidContactSearchException(
                'Ingresá la búsqueda en una sola línea, sin caracteres de control.',
            );
        }

        $normalized = Normalizer::normalize($term, Normalizer::FORM_C);
        if ($normalized === false) {
            throw new RuntimeException('Could not normalize the contact search term.');
        }
        if (mb_strlen($normalized, 'UTF-8') > self::MAX_LENGTH) {
            throw new InvalidContactSearchException('La búsqueda no puede superar los 254 caracteres.');
        }

        return $normalized;
    }
}
