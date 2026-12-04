<?php

declare(strict_types=1);

use App\Tests\Support\IntegrationDatabase;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/Support/IntegrationDatabase.php';

$contacts = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
if (!is_array($contacts) || !array_is_list($contacts)) {
    throw new InvalidArgumentException('Expected a JSON list of fixture contacts.');
}

$connection = IntegrationDatabase::reset();
$insert = $connection->prepare(
    "INSERT INTO contacts (name, email, phone, created_at) VALUES (?, ?, ?, '2025-01-01 18:00:00')",
);
foreach ($contacts as $contact) {
    if (
        !is_array($contact)
        || !is_string($contact['name'] ?? null)
        || !is_string($contact['email'] ?? null)
        || !array_key_exists('phone', $contact)
        || ($contact['phone'] !== null && !is_string($contact['phone']))
    ) {
        throw new InvalidArgumentException('Expected a fixture name, email and nullable phone.');
    }

    $insert->execute([$contact['name'], $contact['email'], $contact['phone']]);
}
