<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\EloquentRepository\Criteria;
use Breekacho0\EloquentRepository\Repository;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only repository: find() by key and criteria reads without create/update/delete/forceDelete
 * and without the mass updateFor/incrementFor/decrementFor/deleteFor.
 *
 * @extends Repository<CriteriaOrder, CriteriaOrderQuery, CriteriaOrderCriteria>
 */
final class ReadOnlyCriteriaOrderRepository extends Repository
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
