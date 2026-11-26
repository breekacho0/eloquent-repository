<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use LogicException;

final class EmptyCriteriaBranch extends LogicException
{
    public static function at(int $index): self
    {
        return new self(sprintf('anyOf() branch #%d added no WHERE conditions.', $index));
    }
}
