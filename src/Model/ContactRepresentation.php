<?php

declare(strict_types=1);

namespace App\Model;

use DateTimeZone;
use SensitiveParameter;

final class ContactRepresentation
{
    /** @return array{id: int, name: string, email: string, phone: ?string, created_at: string} */
    public static function fields(#[SensitiveParameter] Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'email' => $contact->email,
            'phone' => $contact->phone,
            'created_at' => $contact->createdAt->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
        ];
    }

    /** The same bytes are sent by the detail endpoint and compared during writes. */
    public static function encode(#[SensitiveParameter] Contact $contact): string
    {
        return json_encode(self::fields($contact), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public static function fingerprint(#[SensitiveParameter] string $representation): string
    {
        return hash('sha256', $representation);
    }
}
