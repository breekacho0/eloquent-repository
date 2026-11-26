<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use InvalidArgumentException;

final class InvalidGrouping extends InvalidArgumentException
{
    public static function emptyColumns(): self
    {
        return new self('Grouping requires at least one column.');
    }

    public static function duplicateColumn(string $column): self
    {
        return new self(sprintf('Grouping column "%s" is listed more than once.', $column));
    }

    public static function badAlias(string $alias): self
    {
        return new self(sprintf('Aggregate alias "%s" must match [a-z_][a-z0-9_]*.', $alias));
    }

    public static function duplicateAlias(string $alias): self
    {
        return new self(sprintf('Aggregate alias "%s" is used more than once.', $alias));
    }

    public static function aliasEqualsColumn(string $alias): self
    {
        return new self(sprintf('Aggregate alias "%s" equals a grouping column.', $alias));
    }
}
