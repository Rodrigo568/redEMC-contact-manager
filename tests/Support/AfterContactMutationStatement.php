<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Closure;
use PDOStatement;

final class AfterContactMutationStatement extends PDOStatement
{
    protected function __construct(private readonly Closure $afterMutation)
    {
    }

    /** @param array<array-key, mixed>|null $params */
    public function execute(?array $params = null): bool
    {
        $executed = parent::execute($params);
        if (str_starts_with($this->queryString, 'UPDATE ') || str_starts_with($this->queryString, 'DELETE ')) {
            ($this->afterMutation)();
        }

        return $executed;
    }
}
