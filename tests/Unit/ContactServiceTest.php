<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exception\ContactValidationException;
use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
use App\Model\Contact;
use App\Repository\ContactRepository;
use App\Service\ContactService;
use App\Validator\ContactValidator;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContactServiceTest extends TestCase
{
    public function testNormalizesEditableValuesBeforeUpdating(): void
    {
        $updated = new Contact(
            7,
            'María Peña',
            'uno@example.invalid',
            null,
            new DateTimeImmutable('2025-01-01T00:00:00Z'),
        );
        $fingerprint = str_repeat('a', 64);
        $repository = $this->createMock(ContactRepository::class);
        $repository->expects(self::once())->method('update')
            ->with(7, 'María Peña', 'uno@example.invalid', null, $fingerprint)
            ->willReturn($updated);
        $service = new ContactService($repository, new ContactValidator());

        self::assertSame($updated, $service->update(7, [
            'name' => " Mari\u{0301}a Pen\u{0303}a ", 'email' => 'UNO@example.invalid', 'phone' => '', 'id' => 82,
        ], $fingerprint));
    }

    public function testRejectsAnInvalidUpdateBeforeUsingTheRepository(): void
    {
        $repository = $this->createMock(ContactRepository::class);
        $repository->expects(self::never())->method('update');
        $repository->expects(self::never())->method('find');
        $service = new ContactService($repository, new ContactValidator());

        $this->expectException(ContactValidationException::class);
        $service->update(2, ['name' => 3], str_repeat('a', 64));
    }

    public function testRegistersNormalizedValuesOnceAndReturnsThePersistedContact(): void
    {
        $contact = new Contact(
            9,
            'María Núñez',
            'first.last+tag@example.invalid',
            null,
            new DateTimeImmutable('2025-01-01T00:00:00+00:00'),
        );
        $repository = $this->createMock(ContactRepository::class);
        $repository->expects(self::once())
            ->method('create')
            ->with($contact->name, $contact->email, null)
            ->willReturn($contact);
        $repository->expects(self::never())->method('paginate');
        $service = new ContactService($repository, new ContactValidator());

        self::assertSame($contact, $service->register([
            'name' => " Mari\u{0301}a Nu\u{0301}n\u{0303}ez ",
            'email' => 'First.Last+Tag@Example.INVALID',
            'phone' => '',
        ]));
    }

    public function testReportsAllInvalidFieldsWithoutCallingTheRepositoryOrExposingInput(): void
    {
        $repository = $this->createMock(ContactRepository::class);
        $repository->expects(self::never())->method('create');
        $repository->expects(self::never())->method('paginate');
        $service = new ContactService($repository, new ContactValidator());

        try {
            $service->register([
                'name' => "Private-name-fixture\n",
                'email' => ['fixture@example.invalid'],
                'phone' => "091234567\n",
            ]);
            self::fail('Expected a validation exception.');
        } catch (ContactValidationException $exception) {
            self::assertSame('Contact validation failed.', $exception->getMessage());
            self::assertSame([
                'name' => 'El nombre solo puede contener letras y espacios.',
                'email' => 'El email debe ser texto.',
                'phone' => 'El teléfono debe comenzar con 09 y contener nueve dígitos del 0 al 9.',
            ], $exception->errors);
        }
    }

    #[DataProvider('duplicateConflicts')]
    public function testPropagatesTheRepositoryConflict(DuplicateEmailException|DuplicatePhoneException $conflict): void
    {
        $repository = $this->createMock(ContactRepository::class);
        $repository->expects(self::once())->method('create')->willThrowException($conflict);
        $service = new ContactService($repository, new ContactValidator());

        try {
            $service->register([
                'name' => 'Contacto',
                'email' => 'fixture@example.invalid',
                'phone' => '091234567',
            ]);
            self::fail('Expected a repository conflict.');
        } catch (DuplicateEmailException | DuplicatePhoneException $exception) {
            self::assertSame($conflict, $exception);
        }
    }

    /** @return iterable<string, array{DuplicateEmailException|DuplicatePhoneException}> */
    public static function duplicateConflicts(): iterable
    {
        yield 'email conflict' => [new DuplicateEmailException()];
        yield 'phone conflict' => [new DuplicatePhoneException()];
    }

    #[DataProvider('paginationSearches')]
    public function testDelegatesPaginationAndReturnsTheRepositoryMetadata(?string $search): void
    {
        $contact = new Contact(
            1,
            'Contacto',
            'fixture@example.invalid',
            null,
            new DateTimeImmutable('2025-01-01T00:00:00+00:00'),
        );
        $page = ['contacts' => [$contact], 'page' => 2, 'pageSize' => 8, 'total' => 9, 'totalPages' => 2];
        $repository = $this->createMock(ContactRepository::class);
        $repository->expects(self::never())->method('create');
        $repository->expects(self::once())->method('paginate')->with(2, $search)->willReturn($page);
        $service = new ContactService($repository, new ContactValidator());

        self::assertSame($page, $search === null ? $service->paginate(2) : $service->paginate(2, $search));
    }

    /** @return iterable<string, array{?string}> */
    public static function paginationSearches(): iterable
    {
        yield 'unfiltered by default' => [null];
        yield 'with a normalized term' => ['Peña'];
    }
}
