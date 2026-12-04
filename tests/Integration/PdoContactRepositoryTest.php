<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Database\Connection;
use App\Exception\ContactNotFoundException;
use App\Exception\ContactVersionMismatchException;
use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
use App\Model\Contact;
use App\Model\ContactRepresentation;
use App\Repository\PdoContactRepository;
use App\Tests\Support\AfterContactMutationStatement;
use App\Tests\Support\AfterCountStatement;
use App\Tests\Support\IntegrationDatabase;
use Closure;
use InvalidArgumentException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PdoContactRepositoryTest extends TestCase
{
    private PDO $connection;
    private PdoContactRepository $repository;

    protected function setUp(): void
    {
        $this->connection = IntegrationDatabase::reset();
        $this->repository = new PdoContactRepository($this->connection);
    }

    protected function tearDown(): void
    {
        unset($this->repository, $this->connection);
    }

    public function testPersistsAndReturnsTheCommittedContactWithUtcTimestamp(): void
    {
        $timeZone = IntegrationDatabase::query($this->connection, 'SELECT @@session.time_zone')->fetchColumn();
        self::assertSame('+00:00', $timeZone);
        $before = IntegrationDatabase::query($this->connection, 'SELECT UNIX_TIMESTAMP()')->fetchColumn();
        self::assertIsInt($before);
        $timezone = date_default_timezone_get();
        date_default_timezone_set('America/Montevideo');

        try {
            $contact = $this->repository->create('María Núñez', 'maria@example.invalid', '091234567');
        } finally {
            date_default_timezone_set($timezone);
        }

        $otherConnection = Connection::fromEnvironment();
        $select = $otherConnection->prepare(
            'SELECT name, email, phone, UNIX_TIMESTAMP(created_at) AS epoch FROM contacts WHERE id = :id'
        );
        $select->execute(['id' => $contact->id]);
        $row = $select->fetch();
        $after = IntegrationDatabase::query($otherConnection, 'SELECT UNIX_TIMESTAMP()')->fetchColumn();
        self::assertIsInt($after);

        self::assertIsArray($row);
        self::assertIsInt($row['epoch']);
        self::assertGreaterThan(0, $contact->id);
        self::assertSame('María Núñez', $contact->name);
        self::assertSame('maria@example.invalid', $contact->email);
        self::assertSame('091234567', $contact->phone);
        self::assertSame($contact->name, $row['name']);
        self::assertSame($contact->email, $row['email']);
        self::assertSame($contact->phone, $row['phone']);
        self::assertSame('UTC', $contact->createdAt->getTimezone()->getName());
        self::assertSame($row['epoch'], $contact->createdAt->getTimestamp());
        self::assertGreaterThanOrEqual($before, $contact->createdAt->getTimestamp());
        self::assertLessThanOrEqual($after, $contact->createdAt->getTimestamp());
        self::assertFalse($this->connection->inTransaction());
    }

    public function testPreservesTheMaximumUnsignedIdentifier(): void
    {
        $this->connection->exec('ALTER TABLE contacts AUTO_INCREMENT = 4294967295');
        $contact = $this->repository->create('Example contact', 'max-id@example.invalid');

        self::assertSame(4294967295, $contact->id);
        self::assertSame([$contact->id], self::contactIds($this->repository->paginate(1)['contacts']));
    }

    public function testStoresSeveralOmittedOrNullPhonesAsSqlNull(): void
    {
        $omitted = $this->repository->create('First contact', 'first@example.invalid');
        $explicitNull = $this->repository->create('Second contact', 'second@example.invalid', null);

        self::assertNull($omitted->phone);
        self::assertNull($explicitNull->phone);
        $total = IntegrationDatabase::query(
            $this->connection,
            'SELECT COUNT(*) FROM contacts WHERE phone IS NULL',
        )->fetchColumn();
        self::assertSame(2, $total);
    }

    #[DataProvider('duplicateContacts')]
    public function testReportsAUniqueConflictWithoutExposingContactData(
        string $existingEmail,
        string $attemptedEmail,
        ?string $phone,
        string $expectedException,
    ): void {
        $this->repository->create('Stored contact', $existingEmail, $phone);
        $failure = self::persistenceFailure(
            fn () => $this->repository->create('Duplicate contact', $attemptedEmail, $phone)
        );

        self::assertSame($expectedException, $failure::class);
        self::assertNull($failure->getPrevious());
        self::assertStringNotContainsString($existingEmail, $failure->getMessage());
        self::assertStringNotContainsString($attemptedEmail, $failure->getMessage());
        self::assertStringNotContainsString('uq_contacts_', $failure->getMessage());
        if ($phone !== null) {
            self::assertStringNotContainsString($phone, $failure->getMessage());
        }
        self::assertSame(1, $this->repository->paginate(1)['total']);
    }

    public function testKeepsAnUnknownUniqueConstraintAsAGenericPersistenceFailure(): void
    {
        $this->connection->exec('CREATE UNIQUE INDEX uq_test_name ON contacts (name)');

        try {
            $this->repository->create('Matching name', 'first@example.invalid');
            $failure = self::persistenceFailure(
                fn () => $this->repository->create('Matching name', 'second@example.invalid')
            );

            self::assertSame(RuntimeException::class, $failure::class);
            self::assertNull($failure->getPrevious());
            self::assertStringNotContainsString('uq_test_name', $failure->getMessage());
            self::assertSame(1, $this->repository->paginate(1)['total']);
        } finally {
            $this->connection->exec('DROP INDEX uq_test_name ON contacts');
        }
    }

    public function testRejectsAPhoneWithTrailingSpaceAtTheDatabaseBoundary(): void
    {
        $failure = self::persistenceFailure(
            fn () => $this->repository->create('Example contact', 'invalid-phone@example.invalid', '091234567 ')
        );

        self::assertSame(RuntimeException::class, $failure::class);
        self::assertNull($failure->getPrevious());
        self::assertSame(0, $this->repository->paginate(1)['total']);
    }

    public function testPaginatesByDescendingCreationDateAndIdentifier(): void
    {
        $ids = [];
        for ($number = 1; $number <= 8; $number++) {
            $ids[] = $this->repository->create('Example contact', "contact{$number}@example.invalid")->id;
        }

        $fullPage = $this->repository->paginate(1);
        self::assertCount(8, $fullPage['contacts']);
        self::assertSame(1, $fullPage['totalPages']);

        $ids[] = $this->repository->create('Example contact', 'contact9@example.invalid')->id;
        $update = $this->connection->prepare(
            "UPDATE contacts SET created_at = IF(id = :newest, '2025-01-02 00:00:00', '2025-01-01 00:00:00')"
        );
        $update->execute(['newest' => $ids[0]]);

        $firstPage = $this->repository->paginate(1);
        $secondPage = $this->repository->paginate(2);

        self::assertSame([$ids[0], ...array_reverse(array_slice($ids, 2))], self::contactIds($firstPage['contacts']));
        self::assertSame([$ids[1]], self::contactIds($secondPage['contacts']));
        self::assertSame(1, $firstPage['page']);
        self::assertSame(2, $secondPage['page']);
        foreach ([$firstPage, $secondPage] as $page) {
            self::assertSame(8, $page['pageSize']);
            self::assertSame(9, $page['total']);
            self::assertSame(2, $page['totalPages']);
        }
    }

    public function testReturnsAnEmptyPageWithMetadataForAnEmptyTable(): void
    {
        self::assertSame(
            ['contacts' => [], 'page' => 1, 'pageSize' => 8, 'total' => 0, 'totalPages' => 0],
            $this->repository->paginate(1),
        );
    }

    #[DataProvider('outOfRangePages')]
    public function testReturnsOutOfRangePagesWithoutOverflow(int $page): void
    {
        $this->repository->create('Example contact', 'only-contact@example.invalid');

        self::assertSame(
            ['contacts' => [], 'page' => $page, 'pageSize' => 8, 'total' => 1, 'totalPages' => 1],
            $this->repository->paginate($page),
        );
    }

    #[DataProvider('invalidPages')]
    public function testRejectsPageNumbersBelowOne(int $page): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repository->paginate($page);
    }

    public function testSearchFindsEachFieldUsingItsCollationAndCountsAContactOnlyOnce(): void
    {
        $name = $this->repository->create('José Peña', 'first@example.invalid');
        $email = $this->repository->create('Lucía', 'pena+tag@example.invalid', '091234567');
        $multiple = $this->repository->create('Peña', 'pena@example.invalid');

        $matches = [
            ['JOSE', [$name->id]],
            ['PENA', [$multiple->id, $email->id, $name->id]],
            ['PEÑA', [$multiple->id, $name->id]],
            ['NA+TAG', [$email->id]],
            ['12345', [$email->id]],
            ['SIN COINCIDENCIAS', []],
        ];
        foreach ($matches as [$search, $ids]) {
            $result = $this->repository->paginate(1, $search);
            self::assertSame($ids, self::contactIds($result['contacts']), $search);
            self::assertSame(count($ids), $result['total'], $search);
        }
    }

    public function testInterpretsLikeMetacharactersAsLiteralText(): void
    {
        $literal = $this->repository->create('Contacto', 'tag%_!suffix@example.invalid');
        $this->repository->create('Contacto', 'tagabcxsuffix@example.invalid');

        foreach (['%', '_', '!', '%_!', 'tag%_!s'] as $search) {
            $result = $this->repository->paginate(1, $search);
            self::assertSame([$literal->id], self::contactIds($result['contacts']), $search);
            self::assertSame(1, $result['total'], $search);
        }
        $noMatch = $this->repository->paginate(1, '\\%');
        self::assertSame(['contacts' => [], 'page' => 1, 'pageSize' => 8, 'total' => 0, 'totalPages' => 0], $noMatch);
    }

    #[DataProvider('snapshotSearches')]
    public function testReadsTheCountAndPageFromTheSameSnapshotDuringAnInsert(?string $search): void
    {
        $contact = $this->repository->create('Stored contact', 'stored@example.invalid');
        if ($search !== null) {
            $this->repository->create('Different name', 'different@example.invalid');
        }
        $this->connection->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $otherRepository = new PdoContactRepository(Connection::fromEnvironment());
        $insert = static fn () => $otherRepository->create('New contact', 'new@example.invalid');
        $this->connection->setAttribute(PDO::ATTR_STATEMENT_CLASS, [AfterCountStatement::class, [$insert]]);

        $page = $this->repository->paginate(1, $search);

        self::assertSame(1, $page['total']);
        self::assertSame([$contact->id], self::contactIds($page['contacts']));
        self::assertSame(2, $otherRepository->paginate(1, $search)['total']);
        $session = IntegrationDatabase::query(
            $this->connection,
            'SELECT @@session.transaction_isolation AS isolation_level',
        )->fetch();
        self::assertSame(['isolation_level' => 'READ-COMMITTED'], $session);
    }

    /** @return iterable<string, array{?string}> */
    public static function snapshotSearches(): iterable
    {
        yield 'unfiltered' => [null];
        yield 'filtered' => ['contact'];
    }

    #[DataProvider('duplicateContacts')]
    public function testReportsTheConflictWhenTwoConnectionsInsertTheSameUniqueValue(
        string $existingEmail,
        string $attemptedEmail,
        ?string $phone,
        string $expectedException,
    ): void {
        $process = null;
        $pipes = [];
        $this->connection->beginTransaction();

        try {
            $insert = $this->connection->prepare('INSERT INTO contacts (name, email, phone) VALUES (?, ?, ?)');
            $insert->execute(['Stored contact', $existingEmail, $phone]);

            $command = [PHP_BINARY, dirname(__DIR__) . '/Support/create-contact.php', $attemptedEmail];
            if ($phone !== null) {
                $command[] = $phone;
            }

            $process = proc_open($command, [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
            self::assertIsResource($process);
            stream_set_timeout($pipes[1], 5);
            $requestingThread = (int) fgets($pipes[1]);
            self::assertGreaterThan(0, $requestingThread, 'The second MySQL connection did not report its thread ID.');

            $this->waitForLockWait($requestingThread);
            $this->connection->commit();
            self::assertSame($expectedException . PHP_EOL, fgets($pipes[1]));
            self::assertSame(0, proc_close($process));
        } finally {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }
            if (isset($pipes[1]) && is_resource($pipes[1])) {
                fclose($pipes[1]);
            }
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
        }

        $page = $this->repository->paginate(1);
        self::assertSame(1, $page['total']);
        self::assertSame($existingEmail, $page['contacts'][0]->email);
    }

    public function testRollsBackAnInsertWhenMysqlDeniesTheReadBack(): void
    {
        $insertOnlyConnection = new PDO(
            'mysql:host=mysql-test;port=3306;dbname=contacts_test;charset=utf8mb4',
            'contacts_insert_only',
            'local_test_insert_only_password',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
        );
        $insertOnlyConnection->exec("SET time_zone = '+00:00'");
        $repository = new PdoContactRepository($insertOnlyConnection);
        $failure = self::persistenceFailure(
            static fn () => $repository->create('Rollback contact', 'rollback@example.invalid')
        );

        self::assertSame(RuntimeException::class, $failure::class);
        self::assertNull($failure->getPrevious());
        self::assertFalse($insertOnlyConnection->inTransaction());
        $insertId = IntegrationDatabase::query($insertOnlyConnection, 'SELECT LAST_INSERT_ID()')->fetchColumn();
        self::assertGreaterThan(0, (int) $insertId);
        self::assertSame(0, $this->repository->paginate(1)['total']);
    }

    public function testSkipsAnUpdateWhenTheNormalizedFieldsAreUnchanged(): void
    {
        $contact = $this->repository->create('Contacto', 'same@example.invalid', '091234567');
        $this->connection->setAttribute(PDO::ATTR_STATEMENT_CLASS, [AfterContactMutationStatement::class, [
            static fn () => self::fail('An unchanged contact must not run a write statement.'),
        ]]);

        $current = $this->repository->update(
            $contact->id,
            $contact->name,
            $contact->email,
            $contact->phone,
            self::tag($contact),
        );

        self::assertEquals($contact, $current);
        self::assertFalse($this->connection->inTransaction());
    }

    #[DataProvider('failedMutations')]
    public function testRollsBackAnExecutedMutationWhenTheOperationFails(string $operation): void
    {
        $contact = $this->repository->create('Contacto', 'rollback-write@example.invalid', '091234567');
        $this->connection->setAttribute(PDO::ATTR_STATEMENT_CLASS, [AfterContactMutationStatement::class, [
            function () use ($operation, $contact): never {
                self::assertTrue($this->connection->inTransaction());
                $duringTransaction = $this->repository->find($contact->id);
                if ($operation === 'delete') {
                    self::assertNull($duringTransaction);
                } else {
                    self::assertSame('First writer', $duringTransaction?->name);
                }

                throw new PDOException('Private database diagnostic.');
            },
        ]]);

        $failure = self::persistenceFailure(fn () => $this->modifyContact($operation, $contact));
        self::assertSame(RuntimeException::class, $failure::class);
        self::assertSame("Could not $operation the contact.", $failure->getMessage());
        self::assertNull($failure->getPrevious());
        self::assertFalse($this->connection->inTransaction());
        self::assertEquals($contact, (new PdoContactRepository(Connection::fromEnvironment()))->find($contact->id));
    }

    /** @return iterable<string, array{string}> */
    public static function failedMutations(): iterable
    {
        yield 'update' => ['update'];
        yield 'delete' => ['delete'];
    }

    #[DataProvider('competingMutations')]
    public function testRejectsACompetingWriteBasedOnTheRowAfterTheFirstTransactionCommits(
        string $first,
        string $second,
        string $expectedFailure,
    ): void {
        $contact = $this->repository->create('Contacto', 'before-race@example.invalid');
        $process = null;
        $pipes = [];
        $startSecondWriter = function () use ($contact, $second, &$process, &$pipes): void {
            $command = [
                PHP_BINARY, dirname(__DIR__) . '/Support/modify-contact.php', $second, (string) $contact->id,
                self::tag($contact),
            ];
            $process = proc_open($command, [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
            self::assertIsResource($process);
            stream_set_timeout($pipes[1], 5);
            $thread = (int) fgets($pipes[1]);
            self::assertGreaterThan(0, $thread, 'The second MySQL connection did not report its thread ID.');
            $this->waitForLockWait($thread);
        };
        $this->connection->setAttribute(
            PDO::ATTR_STATEMENT_CLASS,
            [AfterContactMutationStatement::class, [$startSecondWriter]],
        );

        try {
            $this->modifyContact($first, $contact);
            self::assertIsResource($process);
            self::assertSame($expectedFailure . PHP_EOL, fgets($pipes[1]));
            self::assertSame(0, proc_close($process));
        } finally {
            if (isset($pipes[1]) && is_resource($pipes[1])) {
                fclose($pipes[1]);
            }
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
        }

        $actual = $this->repository->find($contact->id);
        if ($first === 'delete') {
            self::assertNull($actual);
        } else {
            self::assertInstanceOf(Contact::class, $actual);
            self::assertSame('First writer', $actual->name);
            self::assertSame('first-writer@example.invalid', $actual->email);
        }
    }

    /** @return iterable<string, array{string, string, class-string<RuntimeException>}> */
    public static function competingMutations(): iterable
    {
        yield 'two updates' => ['update', 'update', ContactVersionMismatchException::class];
        yield 'delete waits for update' => ['update', 'delete', ContactVersionMismatchException::class];
        yield 'update waits for delete' => ['delete', 'update', ContactNotFoundException::class];
    }

    private static function tag(Contact $contact): string
    {
        return ContactRepresentation::fingerprint(ContactRepresentation::encode($contact));
    }

    private function modifyContact(string $operation, Contact $contact): void
    {
        if ($operation === 'delete') {
            $this->repository->delete($contact->id, self::tag($contact));
        } else {
            $this->repository->update(
                $contact->id,
                'First writer',
                'first-writer@example.invalid',
                null,
                self::tag($contact),
            );
        }
    }

    /** @return iterable<string, array{string, string, ?string, class-string<RuntimeException>}> */
    public static function duplicateContacts(): iterable
    {
        yield 'email with different case' => [
            'race@example.invalid', 'RACE@EXAMPLE.INVALID', null, DuplicateEmailException::class,
        ];
        yield 'identical phone with a different email' => [
            'first@example.invalid', 'second@example.invalid', '091234567', DuplicatePhoneException::class,
        ];
    }

    /** @return iterable<string, array{int}> */
    public static function outOfRangePages(): iterable
    {
        yield 'page after the last one' => [2];
        yield 'largest integer page' => [PHP_INT_MAX];
    }

    /** @return iterable<string, array{int}> */
    public static function invalidPages(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    /**
     * @param list<Contact> $contacts
     * @return list<int>
     */
    private static function contactIds(array $contacts): array
    {
        return array_map(static fn (Contact $contact): int => $contact->id, $contacts);
    }

    private static function persistenceFailure(Closure $attempt): RuntimeException
    {
        try {
            $attempt();
        } catch (RuntimeException $failure) {
            return $failure;
        }

        self::fail('Expected a persistence failure.');
    }

    private function waitForLockWait(int $requestingThread): void
    {
        $query = $this->connection->prepare(
            'SELECT 1 FROM performance_schema.data_lock_waits WHERE REQUESTING_THREAD_ID = :thread LIMIT 1'
        );
        $query->bindValue(':thread', $requestingThread, PDO::PARAM_INT);
        $deadline = hrtime(true) + 10_000_000_000;

        do {
            $query->execute();
            $waiting = $query->fetchColumn() !== false;
            $query->closeCursor();
            if ($waiting) {
                return;
            }
            usleep(20_000);
        } while (hrtime(true) < $deadline);

        self::fail('The second connection did not wait for the first transaction.');
    }
}
