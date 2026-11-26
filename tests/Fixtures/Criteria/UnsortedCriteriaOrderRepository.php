<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\EloquentRepository\Criteria;
use Breekacho0\EloquentRepository\WritableRepository;
use Illuminate\Database\Eloquent\Builder;

/**
 * A repository without sorting: TSort is not set (NoSorting), makeSorting() is not overridden.
 *
 * @extends WritableRepository<CriteriaOrder, CriteriaOrderQuery, CriteriaOrderCriteria>
 */
final class UnsortedCriteriaOrderRepository extends WritableRepository
{
    protected function newQuery(): CriteriaOrderQuery
    {
        return CriteriaOrder::query();
    }

    protected function makeCriteria(Builder $builder): Criteria
    {
        return new CriteriaOrderCriteria($builder);
    }
}
