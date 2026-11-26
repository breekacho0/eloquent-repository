<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use UnexpectedValueException;

final class GroupRowTypeMismatch extends UnexpectedValueException
{
    public function __construct(string $key, string $expected, mixed $value)
    {
        parent::__construct(sprintf('Group row key "%s" expected %s, %s given.', $key, $expected, get_debug_type($value)));
    }
}
