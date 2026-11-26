<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

use Breekacho0\EloquentRepository\Exceptions\InvalidGrouping;

final readonly class Aggregate
{
    private function __construct(
        public string $alias,
        public string $function,
        public ?string $column,
        public bool $distinct = false,
    ) {
        if (preg_match('/\A[a-z_][a-z0-9_]*\z/', $alias) !== 1) {
            throw InvalidGrouping::badAlias($alias);
        }
    }

    public static function count(string $alias): self
    {
        return new self($alias, 'count', null);
    }

    public static function countOf(string $alias, string $column): self
    {
        return new self($alias, 'count', $column);
    }

    public static function countDistinct(string $alias, string $column): self
    {
        return new self($alias, 'count', $column, true);
    }

    public static function min(string $alias, string $column): self
    {
        return new self($alias, 'min', $column);
    }

    public static function max(string $alias, string $column): self
    {
        return new self($alias, 'max', $column);
    }

    public static function sum(string $alias, string $column): self
    {
        return new self($alias, 'sum', $column);
    }

    public static function avg(string $alias, string $column): self
    {
        return new self($alias, 'avg', $column);
    }
}
