<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use LogicException;

final class EmptyCriteriaGroup extends LogicException
{
    public static function noBranches(): self
    {
        return new self('anyOf() requires at least one branch.');
    }
}
