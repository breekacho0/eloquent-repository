<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LogicException;

final class QueryStateGuard
{
    private const array WHERE_KEYS = ['wheres', 'whereBindings'];

    private const array ORDER_KEYS = ['orders', 'orderBindings'];

    /**
     * @param  Builder<*>  $builder
     * @return array<string, mixed>
     */
    public static function snapshot(Builder $builder): array
    {
        $query = $builder->getQuery();

        $otherBindings = [];
        foreach ($query->bindings as $bucket => $values) {
            if ($bucket !== 'where' && $bucket !== 'order') {
                $otherBindings['bindings.'.$bucket] = $values;
            }
        }

        return $otherBindings + [
            'wheres' => $query->wheres,
            'whereBindings' => $query->bindings['where'],
            'columns' => $query->columns,
            'orders' => $query->orders,
            'orderBindings' => $query->bindings['order'],
            'joins' => $query->joins,
            'limit' => $query->limit,
            'offset' => $query->offset,
            'groups' => $query->groups,
            'havings' => $query->havings,
            'distinct' => $query->distinct,
            'unions' => $query->unions,
            'unionOrders' => $query->unionOrders,
            'unionLimit' => $query->unionLimit,
            'unionOffset' => $query->unionOffset,
            'aggregate' => $query->aggregate,
            'lock' => $query->lock,
            'from' => $query->from,
            'groupLimit' => $query->groupLimit,
            'indexHint' => $query->indexHint,
            'beforeQueryCallbacks' => $query->beforeQueryCallbacks,
            'afterQueryCallbacks' => self::afterCallbacks($query),
            'eloquentAfterQueryCallbacks' => self::afterCallbacks($builder),
            'eagerLoads' => $builder->getEagerLoads(),
            'scopes' => self::eloquentState($builder, 'scopes'),
            'removedScopes' => self::eloquentState($builder, 'removedScopes'),
        ];
    }

    /**
     * Eloquent global scopes (including SoftDeletes: withTrashed()/onlyTrashed()) live in protected properties.
     *
     * @param  Builder<*>  $builder
     * @param  'scopes'|'removedScopes'  $property
     * @return array<array-key, mixed>
     */
    private static function eloquentState(Builder $builder, string $property): array
    {
        /** @var array<array-key, mixed> */
        return Closure::bind(static fn (Builder $b): array => $b->{$property}, null, Builder::class)($builder);
    }

    /**
     * @param  QueryBuilder|Builder<*>  $target
     * @return array<array-key, mixed>
     */
    private static function afterCallbacks(QueryBuilder|Builder $target): array
    {
        /** @var array<array-key, mixed> */
        return Closure::bind(static fn (QueryBuilder|Builder $t): array => $t->afterQueryCallbacks, null, $target::class)($target);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  Builder<*>  $after
     */
    public static function assertOnlyWhereChanged(array $before, Builder $after): void
    {
        self::assertOnlyChanged($before, $after, self::WHERE_KEYS, 'Criteria changed non-WHERE query state "%s".');
    }

    /**
     * Sorting mode: only ORDER BY and its bindings are allowed.
     *
     * @param  array<string, mixed>  $before
     * @param  Builder<*>  $after
     */
    public static function assertOnlyOrdersChanged(array $before, Builder $after): void
    {
        self::assertOnlyChanged($before, $after, self::ORDER_KEYS, 'Sorting changed non-ORDER query state "%s".');
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  Builder<*>  $after
     */
    public static function hasWhereChanges(array $before, Builder $after): bool
    {
        $current = self::snapshot($after);

        if ($current['wheres'] === []) {
            return false;
        }

        return ($before['wheres'] ?? null) !== $current['wheres']
            || ($before['whereBindings'] ?? null) !== $current['whereBindings'];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  Builder<*>  $after
     * @param  list<string>  $allowed
     */
    private static function assertOnlyChanged(array $before, Builder $after, array $allowed, string $message): void
    {
        $current = self::snapshot($after);

        foreach ($current as $key => $value) {
            if (in_array($key, $allowed, true)) {
                continue;
            }

            if (! array_key_exists($key, $before) || $before[$key] !== $value) {
                throw new LogicException(sprintf($message, $key));
            }
        }
    }
}
