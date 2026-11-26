<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use RuntimeException;

final class MultipleRecordsFound extends RuntimeException
{
    public function __construct(string $model)
    {
        parent::__construct(sprintf('More than one "%s" record matches the criteria.', $model));
    }
}
