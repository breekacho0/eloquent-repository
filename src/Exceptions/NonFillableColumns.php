<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use InvalidArgumentException;

final class NonFillableColumns extends InvalidArgumentException
{
    /**
     * @param  list<string>  $columns
     */
    public function __construct(string $model, array $columns)
    {
        parent::__construct(sprintf('Columns [%s] are not fillable in "%s".', implode(', ', $columns), $model));
    }
}
