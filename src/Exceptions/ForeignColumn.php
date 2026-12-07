<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use InvalidArgumentException;

final class ForeignColumn extends InvalidArgumentException
{
    public function __construct(string $root, string $column, string $columnModel)
    {
        parent::__construct(sprintf('Column "%s" of "%s" does not apply to "%s".', $column, $columnModel, $root));
    }
}
