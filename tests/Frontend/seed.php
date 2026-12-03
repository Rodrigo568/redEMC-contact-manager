<?php

declare(strict_types=1);

use App\Tests\Support\IntegrationDatabase;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$contacts = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$connection = IntegrationDatabase::reset();
$insert = $connection->prepare(
    "INSERT INTO contacts (name, email, phone, created_at) VALUES (?, ?, ?, '2025-01-01 18:00:00')",
);
foreach ($contacts as $contact) {
    $insert->execute([$contact['name'], $contact['email'], $contact['phone']]);
}
