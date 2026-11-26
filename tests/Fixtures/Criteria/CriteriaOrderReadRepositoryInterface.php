<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\PageResult;
use Breekacho0\EloquentRepository\Query\Projection;
use Closure;
use Generator;
use Illuminate\Database\Eloquent\Model;

/**
 * Narrow read interface of a service: shared reads with a concrete model, criteria and sorting.
 * Implemented by the inherited Repository methods; writes are not part of the interface.
 */
interface CriteriaOrderReadRepositoryInterface
{
    /**
     * @param  Closure(CriteriaOrderCriteria): mixed  $criteria
     */
    public function countFor(Closure $criteria): int;

    /**
     * @param  Closure(CriteriaOrderCriteria): mixed  $criteria
     */
    public function existFor(Closure $criteria): bool;

    /**
     * @template TResult
     *
     * @param  Closure(CriteriaOrderCriteria): mixed  $criteria
     * @param  Projection<CriteriaOrder>  $projection
     * @param  Closure(CriteriaOrder): TResult  $map
     * @param  (Closure(CriteriaOrderSorting): mixed)|null  $sort
     * @return list<TResult>
     */
    public function matchingFor(Closure $criteria, Projection $projection, Closure $map, ?Closure $sort = null, ?Page $page = null): array;

    /**
     * @template TResult
     *
     * @param  Closure(CriteriaOrderCriteria): mixed  $criteria
     * @param  Projection<CriteriaOrder>  $projection
     * @param  Closure(CriteriaOrder): TResult  $map
     * @param  (Closure(CriteriaOrderSorting): mixed)|null  $sort
     * @return TResult|null
     */
    public function findFirstFor(Closure $criteria, Projection $projection, Closure $map, ?Closure $sort = null): mixed;

    /**
     * @template TResult
     *
     * @param  Closure(CriteriaOrderCriteria): mixed  $criteria
     * @param  Projection<CriteriaOrder>  $projection
     * @param  Closure(CriteriaOrder): TResult  $map
     * @return TResult|null
     */
    public function findFor(Closure $criteria, Projection $projection, Closure $map): mixed;

    /**
     * @template TResult
     *
     * @param  Closure(CriteriaOrderCriteria): mixed  $criteria
     * @param  Projection<CriteriaOrder>  $projection
     * @param  Closure(CriteriaOrder): TResult  $map
     * @return Generator<int, list<TResult>>
     */
    public function chunkByCursor(Closure $criteria, Projection $projection, Closure $map, int $size = 1000): Generator;

    /**
     * @template TResult
     *
     * @param  Closure(CriteriaOrderCriteria): mixed  $criteria
     * @param  Projection<CriteriaOrder>  $projection
     * @param  Closure(CriteriaOrder): TResult  $map
     * @param  (Closure(CriteriaOrderSorting): mixed)|null  $sort
     * @return PageResult<TResult>
     */
    public function listWithTotal(Closure $criteria, Projection $projection, Closure $map, Page $page, ?Closure $sort = null): PageResult;

    /**
     * @template TResult
     *
     * @param  Projection<CriteriaOrder>  $projection
     * @param  Closure(CriteriaOrder): TResult  $map
     * @param  (Closure(CriteriaOrderSorting): mixed)|null  $sort
     * @return list<TResult>
     */
    public function all(Projection $projection, Closure $map, ?Closure $sort = null): array;

    /**
     * @param  Projection<CriteriaOrder>  $projection
     * @return CriteriaOrder|null
     */
    public function find(int $id, Projection $projection): ?Model;
}
