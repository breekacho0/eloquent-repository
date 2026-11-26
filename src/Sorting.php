<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository;

use Breekacho0\EloquentRepository\Query\Direction;
use Illuminate\Database\Eloquent\Builder;

/**
 * Repository sorting: the public methods of a subclass add only ORDER BY (verified by QueryStateGuard
 * when applied in Repository). The caller chooses the column and the direction, for example
 * `static fn (OrderSorting $s) => $s->createdAt(Direction::Desc)->id(Direction::Desc)`.
 *
 * @template-covariant TBuilder of Builder
 */
abstract class Sorting
{
    /**
     * @param  TBuilder  $builder
     */
    final public function __construct(private readonly Builder $builder) {}

    /**
     * @return TBuilder
     */
    protected function builder(): Builder
    {
        return $this->builder;
    }

    protected function column(string $name): string
    {
        return $this->builder()->qualifyColumn($name);
    }

    protected function by(string $column, Direction $direction): static
    {
        $this->builder()->orderBy($this->column($column), $direction->value);

        return $this;
    }
}
