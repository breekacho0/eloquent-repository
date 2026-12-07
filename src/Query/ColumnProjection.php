<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

use Breekacho0\EloquentRepository\Exceptions\ForeignColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * A projection built from column descriptors:
 * Projection::forModel(Order::class)->columns(OrderColumns::id(), ...).
 *
 * The first call fixes the root by class. With one call that takes the class and the columns together, PHPStan
 * infers the root as a union of the class model and the column models. Level 5 then accepts a column of a
 * foreign model.
 *
 * @template TRoot of Model
 */
final readonly class ColumnProjection
{
    /**
     * Created by Projection::forModel().
     *
     * @internal
     *
     * @param  class-string<TRoot>  $model
     */
    public function __construct(private string $model) {}

    /**
     * A column of a foreign model is a PHPStan error and a ForeignColumn at runtime. A column of a parent
     * applies to a subclass. An empty list selects all columns, like Projection::columns().
     *
     * @param  Column<TRoot, mixed>  ...$columns
     * @return Projection<TRoot>
     *
     * @throws ForeignColumn
     */
    public function columns(Column ...$columns): Projection
    {
        foreach ($columns as $column) {
            if (! is_a($this->model, $column->model(), true)) {
                throw new ForeignColumn($this->model, $column->name(), $column->model());
            }
        }

        return Projection::columns(...array_map(static fn (Column $column): string => $column->name(), $columns));
    }
}
