<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use LogicException;

final class ColumnNotSelected extends LogicException
{
    public function __construct(public readonly string $column, public readonly string $model)
    {
        parent::__construct(sprintf('Column "%s" is not among the selected attributes of "%s".', $column, $model));
    }
}
