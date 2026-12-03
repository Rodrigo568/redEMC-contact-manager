<?php

declare(strict_types=1);

namespace App\Repository;

use App\Exception\DuplicateEmailException;
use App\Exception\DuplicatePhoneException;
use App\Model\Contact;
use InvalidArgumentException;
use RuntimeException;

interface ContactRepository
{
    /**
     * Persiste los datos ya validados y normalizados. Devuelve el contacto confirmado con su fecha en UTC.
     *
     * @throws DuplicateEmailException Si se detecta un conflicto de email.
     * @throws DuplicatePhoneException Si se detecta un conflicto de teléfono.
     * @throws RuntimeException Si falla la persistencia.
     */
    public function create(string $name, string $email, ?string $phone = null): Contact;

    /**
     * Lee el total y los contactos de la misma instantánea, con fecha e ID descendentes.
     * Una página fuera de rango devuelve una lista vacía con los metadatos de la consulta.
     *
     * @param ?string $search Término normalizado para buscar en nombre, email o celular, o null para listar todos.
     * @return array{
     *     contacts: list<Contact>,
     *     page: positive-int,
     *     pageSize: 8,
     *     total: non-negative-int,
     *     totalPages: non-negative-int
     * }
     * @throws InvalidArgumentException Si la página es menor que 1.
     * @throws RuntimeException Si falla la consulta.
     */
    public function paginate(int $page, ?string $search = null): array;
}
