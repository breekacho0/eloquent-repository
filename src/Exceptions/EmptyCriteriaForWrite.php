<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use LogicException;

final class EmptyCriteriaForWrite extends LogicException
{
    public static function for(string $operation, string $model): self
    {
        return new self(sprintf('Criteria for %s of "%s" must add at least one WHERE condition.', $operation, $model));
    }
}
