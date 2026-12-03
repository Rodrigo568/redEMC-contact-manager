<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ContactNotFoundException;
use App\Exception\ContactValidationException;
use App\Exception\ContactVersionMismatchException;
use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
use App\Model\Contact;
use App\Repository\ContactRepository;
use App\Validator\ContactValidator;
use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;

final readonly class ContactService
{
    public function __construct(
        private ContactRepository $repository,
        private ContactValidator $validator,
    ) {
    }

    /**
     * @param array<array-key, mixed> $fields Raw contact fields.
     * @throws ContactValidationException If one or more fields are invalid.
     * @throws DuplicateEmailException If the email is already registered.
     * @throws DuplicatePhoneException If the phone is already registered.
     * @throws RuntimeException If normalization or persistence fails.
     */
    public function register(#[SensitiveParameter] array $fields): Contact
    {
        $contact = $this->validator->validate($fields);

        return $this->repository->create($contact->name, $contact->email, $contact->phone);
    }

    /** @throws ContactNotFoundException If the contact does not exist. */
    public function find(int $id): Contact
    {
        return $this->repository->find($id) ?? throw new ContactNotFoundException();
    }

    /**
     * @param array<array-key, mixed> $fields Raw contact fields.
     * @throws ContactValidationException If one or more fields are invalid.
     * @throws ContactNotFoundException If the contact does not exist.
     * @throws ContactVersionMismatchException If the contact changed.
     * @throws DuplicateEmailException If the email belongs to another contact.
     * @throws DuplicatePhoneException If the phone belongs to another contact.
     */
    public function update(
        int $id,
        #[SensitiveParameter] array $fields,
        #[SensitiveParameter] string $fingerprint,
    ): Contact {
        $contact = $this->validator->validate($fields);

        return $this->repository->update($id, $contact->name, $contact->email, $contact->phone, $fingerprint);
    }

    /**
     * @throws ContactNotFoundException If the contact does not exist.
     * @throws ContactVersionMismatchException If the contact changed.
     */
    public function delete(int $id, #[SensitiveParameter] string $fingerprint): void
    {
        $this->repository->delete($id, $fingerprint);
    }

    /**
     * @return array{
     *     contacts: list<Contact>,
     *     page: positive-int,
     *     pageSize: 8,
     *     total: non-negative-int,
     *     totalPages: non-negative-int
     * }
     * @throws InvalidArgumentException If the page is less than 1.
     * @throws RuntimeException If the query fails.
     */
    public function paginate(int $page, #[SensitiveParameter] ?string $search = null): array
    {
        return $this->repository->paginate($page, $search);
    }
}
