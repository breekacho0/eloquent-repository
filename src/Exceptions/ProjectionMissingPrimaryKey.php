<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use InvalidArgumentException;

final class ProjectionMissingPrimaryKey extends InvalidArgumentException
{
    public function __construct(string $model, string $key)
    {
        parent::__construct(sprintf('Operation over "%s" requires primary key "%s" in the projection columns.', $model, $key));
    }
}
