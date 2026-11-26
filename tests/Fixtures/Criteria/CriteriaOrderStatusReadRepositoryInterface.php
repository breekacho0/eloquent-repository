<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\Projection;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * A single delegated service interface: named operations and the shared reads in use.
 */
interface CriteriaOrderStatusReadRepositoryInterface extends CriteriaOrderStatusReadsInterface
{
    /**
     * @param  Closure(CriteriaOrderCriteria): mixed  $criteria
     */
    public function countFor(Closure $criteria): int;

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
     * @param  Projection<CriteriaOrder>  $projection
     * @return CriteriaOrder|null
     */
    public function find(int $id, Projection $projection): ?Model;
}
