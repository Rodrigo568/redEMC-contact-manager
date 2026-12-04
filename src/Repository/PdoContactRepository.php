<?php

declare(strict_types=1);

namespace App\Repository;

use App\Exception\ContactNotFoundException;
use App\Exception\ContactVersionMismatchException;
use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
use App\Model\Contact;
use App\Model\ContactRepresentation;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use LogicException;
use PDO;
use PDOException;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Usa un PDO MySQL con preparación nativa, zona de sesión UTC y errores por excepción,
 * como el que devuelve Connection::fromEnvironment(). Cada operación requiere una conexión
 * sin una transacción activa para gestionar la suya.
 */
final class PdoContactRepository implements ContactRepository
{
    private const int PAGE_SIZE = 8;
    private const string SEARCH_FILTER = " WHERE name COLLATE utf8mb4_0900_ai_ci LIKE :name ESCAPE '!'"
        . " OR email LIKE :email ESCAPE '!' OR phone LIKE :phone ESCAPE '!'";

    /** @param PDO|(Closure(): PDO) $pdo Conexión o fábrica que se invoca en la primera operación. */
    public function __construct(private PDO|Closure $pdo)
    {
    }

    public function create(
        #[SensitiveParameter] string $name,
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] ?string $phone = null,
    ): Contact {
        $pdo = $this->connection();
        self::beginTransaction($pdo);

        try {
            $insert = $pdo->prepare('INSERT INTO contacts (name, email, phone) VALUES (:name, :email, :phone)');
            $insert->bindValue(':name', $name, PDO::PARAM_STR);
            $insert->bindValue(':email', $email, PDO::PARAM_STR);
            $insert->bindValue(':phone', $phone, $phone === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $insert->execute();

            $id = (int) $pdo->lastInsertId();
            if ($id < 1) {
                throw new RuntimeException('Could not retrieve the saved contact.');
            }

            $contact = self::readContact($pdo, $id);
            if ($contact === null) {
                throw new RuntimeException('Could not retrieve the saved contact.');
            }
            $pdo->commit();

            return $contact;
        } catch (Throwable $exception) {
            self::rollBack($pdo);

            if ($exception instanceof PDOException) {
                throw self::duplicateException($exception) ?? new RuntimeException('Could not save the contact.');
            }

            throw $exception;
        }
    }

    public function find(int $id): ?Contact
    {
        try {
            return self::readContact($this->connection(), $id);
        } catch (PDOException) {
            throw new RuntimeException('Could not read the contact.');
        }
    }

    public function update(
        int $id,
        #[SensitiveParameter] string $name,
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] ?string $phone,
        #[SensitiveParameter] string $fingerprint,
    ): Contact {
        $pdo = $this->connection();
        self::beginTransaction($pdo);

        try {
            $contact = self::lockMatchingContact($pdo, $id, $fingerprint);
            if ($contact->name !== $name || $contact->email !== $email || $contact->phone !== $phone) {
                $update = $pdo->prepare(
                    'UPDATE contacts SET name = :name, email = :email, phone = :phone WHERE id = :id'
                );
                $update->bindValue(':name', $name, PDO::PARAM_STR);
                $update->bindValue(':email', $email, PDO::PARAM_STR);
                $update->bindValue(':phone', $phone, $phone === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
                $update->bindValue(':id', $id, PDO::PARAM_INT);
                $update->execute();

                $contact = self::readContact($pdo, $id)
                    ?? throw new RuntimeException('Could not read the saved contact.');
            }
            $pdo->commit();

            return $contact;
        } catch (Throwable $exception) {
            self::rollBack($pdo);

            if ($exception instanceof PDOException) {
                throw self::duplicateException($exception) ?? new RuntimeException('Could not update the contact.');
            }

            throw $exception;
        }
    }

    public function delete(int $id, #[SensitiveParameter] string $fingerprint): void
    {
        $pdo = $this->connection();
        self::beginTransaction($pdo);

        try {
            self::lockMatchingContact($pdo, $id, $fingerprint);
            $delete = $pdo->prepare('DELETE FROM contacts WHERE id = :id');
            $delete->bindValue(':id', $id, PDO::PARAM_INT);
            $delete->execute();
            $pdo->commit();
        } catch (Throwable $exception) {
            self::rollBack($pdo);

            if ($exception instanceof PDOException) {
                throw new RuntimeException('Could not delete the contact.');
            }

            throw $exception;
        }
    }

    private static function lockMatchingContact(PDO $pdo, int $id, #[SensitiveParameter] string $fingerprint): Contact
    {
        $contact = self::readContact($pdo, $id, lock: true) ?? throw new ContactNotFoundException();
        if (!hash_equals(ContactRepresentation::fingerprint(ContactRepresentation::encode($contact)), $fingerprint)) {
            throw new ContactVersionMismatchException();
        }

        return $contact;
    }

    private static function readContact(PDO $pdo, int $id, bool $lock = false): ?Contact
    {
        $sql = 'SELECT id, name, email, phone, created_at FROM contacts WHERE id = :id';
        $select = $pdo->prepare($lock ? $sql . ' FOR UPDATE' : $sql);
        $select->bindValue(':id', $id, PDO::PARAM_INT);
        $select->execute();
        $row = $select->fetch(PDO::FETCH_ASSOC);
        $select->closeCursor();

        return $row === false ? null : self::hydrate($row);
    }

    public function paginate(int $page, #[SensitiveParameter] ?string $search = null): array
    {
        if ($page < 1) {
            throw new InvalidArgumentException('Page must be at least 1.');
        }

        $filter = '';
        $parameters = [];
        if ($search !== null) {
            $filter = self::SEARCH_FILTER;
            $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $parameters = ['name' => $pattern, 'email' => $pattern, 'phone' => $pattern];
        }

        $pdo = $this->connection();
        self::beginTransaction($pdo, readOnly: true);

        try {
            $count = $pdo->prepare('SELECT COUNT(*) FROM contacts' . $filter);
            $count->execute($parameters);
            $reportedTotal = $count->fetchColumn();
            $count->closeCursor();
            $total = self::unsignedInteger($reportedTotal);

            $totalPages = $total === 0 ? 0 : intdiv($total - 1, self::PAGE_SIZE) + 1;
            $contacts = [];

            // Comprobar primero el rango acota el desplazamiento a menos de $total.
            if ($page <= $totalPages) {
                $offset = ($page - 1) * self::PAGE_SIZE;
                $select = $pdo->prepare(
                    'SELECT id, name, email, phone, created_at FROM contacts' . $filter
                    . ' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset'
                );
                foreach ($parameters as $parameter => $value) {
                    $select->bindValue($parameter, $value, PDO::PARAM_STR);
                }
                $select->bindValue(':limit', self::PAGE_SIZE, PDO::PARAM_INT);
                $select->bindValue(':offset', $offset, PDO::PARAM_INT);
                $select->execute();

                foreach ($select->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $contacts[] = self::hydrate($row);
                }
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            self::rollBack($pdo);

            if ($exception instanceof PDOException) {
                throw new RuntimeException('Could not read contacts.');
            }

            throw $exception;
        }

        return [
            'contacts' => $contacts,
            'page' => $page,
            'pageSize' => self::PAGE_SIZE,
            'total' => $total,
            'totalPages' => $totalPages,
        ];
    }

    private function connection(): PDO
    {
        if ($this->pdo instanceof Closure) {
            $this->pdo = ($this->pdo)();
        }

        return $this->pdo;
    }

    /**
     * @throws LogicException Si la conexión ya tiene una transacción activa.
     */
    private static function beginTransaction(PDO $pdo, bool $readOnly = false): void
    {
        if ($pdo->inTransaction()) {
            throw new LogicException('The contact repository requires a connection without an active transaction.');
        }

        try {
            if ($readOnly) {
                $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }

            $pdo->beginTransaction();
        } catch (PDOException) {
            throw new RuntimeException('Could not start the contact transaction.');
        }
    }

    private static function rollBack(PDO $pdo): void
    {
        try {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        } catch (PDOException) {
            throw new RuntimeException('Could not roll back the contact transaction.');
        }
    }

    private static function duplicateException(
        #[SensitiveParameter] PDOException $exception,
    ): DuplicateEmailException|DuplicatePhoneException|null {
        $error = $exception->errorInfo;
        if (($error[0] ?? null) !== '23000' || ($error[1] ?? null) !== 1062) {
            return null;
        }

        // PDO solo ofrece el nombre del índice en el último campo citado del mensaje de MySQL.
        $message = $error[2] ?? null;
        if (!is_string($message) || preg_match("/'(?:(?:[^'.]+\\.)?contacts\\.)?([^'.]+)'\\z/", $message, $key) !== 1) {
            return null;
        }

        return match ($key[1]) {
            'uq_contacts_email' => new DuplicateEmailException(),
            'uq_contacts_phone' => new DuplicatePhoneException(),
            default => null,
        };
    }

    /** @return non-negative-int */
    private static function unsignedInteger(mixed $value): int
    {
        if (is_string($value) && preg_match('/\A(?:0|[1-9][0-9]*)\z/', $value) === 1) {
            $value = filter_var($value, FILTER_VALIDATE_INT);
        }
        if (!is_int($value) || $value < 0) {
            throw new RuntimeException('MySQL returned an invalid integer.');
        }

        return $value;
    }

    private static function hydrate(mixed $row): Contact
    {
        if (!is_array($row)) {
            throw new RuntimeException('MySQL returned an invalid contact row.');
        }

        $name = $row['name'] ?? null;
        $email = $row['email'] ?? null;
        $phone = $row['phone'] ?? null;
        $createdAt = $row['created_at'] ?? null;
        if (
            !is_string($name)
            || !is_string($email)
            || !array_key_exists('phone', $row)
            || ($phone !== null && !is_string($phone))
            || !is_string($createdAt)
        ) {
            throw new RuntimeException('MySQL returned an invalid contact row.');
        }

        return new Contact(
            id: self::unsignedInteger($row['id'] ?? null),
            name: $name,
            email: $email,
            phone: $phone,
            createdAt: new DateTimeImmutable($createdAt, new DateTimeZone('UTC')),
        );
    }
}
