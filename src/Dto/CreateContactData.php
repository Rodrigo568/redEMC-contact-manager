<?php

declare(strict_types=1);

namespace App\Dto;

use SensitiveParameter;

final readonly class CreateContactData
{
    public function __construct(
        #[SensitiveParameter] public string $name,
        #[SensitiveParameter] public string $email,
        #[SensitiveParameter] public ?string $phone,
    ) {
    }
}
