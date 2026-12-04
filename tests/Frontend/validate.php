<?php

declare(strict_types=1);

use App\Exception\ContactValidationException;
use App\Validator\ContactValidator;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$validator = new ContactValidator();
$inputs = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
if (!is_array($inputs) || !array_is_list($inputs)) {
    throw new InvalidArgumentException('Expected a JSON list of validation cases.');
}

$results = [];
foreach ($inputs as $input) {
    if (!is_array($input)) {
        throw new InvalidArgumentException('Expected contact fields in each validation case.');
    }

    try {
        $contact = $validator->validate($input);
        $results[] = ['values' => ['name' => $contact->name, 'email' => $contact->email, 'phone' => $contact->phone]];
    } catch (ContactValidationException $exception) {
        $results[] = ['errors' => array_keys($exception->errors)];
    }
}

echo json_encode($results, JSON_THROW_ON_ERROR);
