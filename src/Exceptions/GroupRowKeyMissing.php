<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use OutOfBoundsException;

final class GroupRowKeyMissing extends OutOfBoundsException
{
    public function __construct(string $key)
    {
        parent::__construct(sprintf('Group row has no key "%s".', $key));
    }
}
