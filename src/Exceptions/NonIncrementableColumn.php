<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use InvalidArgumentException;

final class NonIncrementableColumn extends InvalidArgumentException
{
    public function __construct(string $model, string $column)
    {
        parent::__construct(sprintf('Column "%s" is not incrementable in "%s".', $column, $model));
    }
}
