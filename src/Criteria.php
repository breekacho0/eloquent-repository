<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository;

use Breekacho0\EloquentRepository\Exceptions\EmptyCriteriaBranch;
use Breekacho0\EloquentRepository\Exceptions\EmptyCriteriaGroup;
use Breekacho0\EloquentRepository\Support\QueryStateGuard;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * @template-covariant TBuilder of Builder
 */
abstract class Criteria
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

    /**
     * A condition on a qualified column; the two-argument form means equality.
     */
    protected function where(string $column, mixed $operatorOrValue, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            $this->builder()->where($this->column($column), $operatorOrValue);
        } else {
            $this->builder()->where($this->column($column), $operatorOrValue, $value);
        }

        return $this;
    }

    /**
     * @param  list<int|string|\BackedEnum>  $values
     */
    protected function whereIn(string $column, array $values): static
    {
        $this->builder()->whereIn($this->column($column), $values);

        return $this;
    }

    /**
     * Applies the condition only when the value is given (`!== null`). Unlike Laravel's `when()`,
     * 0, '' and false count as given.
     *
     * @template T
     *
     * @param  T|null  $value
     * @param  Closure(T): mixed  $apply
     */
    protected function ifSet(mixed $value, Closure $apply): static
    {
        if ($value !== null) {
            $apply($value);
        }

        return $this;
    }

    /**
     * @param  Closure(static): mixed  ...$branches
     */
    public function anyOf(Closure ...$branches): static
    {
        if ($branches === []) {
            throw EmptyCriteriaGroup::noBranches();
        }

        $builderClass = $this->builder()::class;

        $this->builder()->where(function (Builder $outer) use ($branches, $builderClass): void {
            foreach ($branches as $index => $branch) {
                $nested = $outer->getModel()->newModelQuery();

                if (! $nested instanceof $builderClass) {
                    throw new LogicException(sprintf('Model query builder must be %s, %s given.', $builderClass, $nested::class));
                }

                $before = QueryStateGuard::snapshot($nested);
                $branch(new static($nested));
                QueryStateGuard::assertOnlyWhereChanged($before, $nested);

                if (! QueryStateGuard::hasWhereChanges($before, $nested)) {
                    // Keys are ints for positional calls; named-argument spreading is not supported.
                    throw EmptyCriteriaBranch::at($index); // @phpstan-ignore argument.type
                }

                $outer->getQuery()->addNestedWhereQuery(
                    $nested->getQuery(),
                    $index === 0 ? 'and' : 'or',
                );
            }
        });

        return $this;
    }
}
