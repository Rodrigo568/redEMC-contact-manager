<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Closure;
use PDOStatement;

final class AfterCountStatement extends PDOStatement
{
    protected function __construct(private readonly Closure $afterCount)
    {
    }

    public function fetchColumn(int $column = 0): mixed
    {
        $value = parent::fetchColumn($column);
        ($this->afterCount)();

        return $value;
    }
}
