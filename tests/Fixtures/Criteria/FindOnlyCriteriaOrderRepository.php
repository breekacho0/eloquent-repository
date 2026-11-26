<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\EloquentRepository\Query\NoCriteria;
use Breekacho0\EloquentRepository\Repository;

/**
 * A repository without criteria: only newQuery(); makeCriteria() is not overridden.
 *
 * @extends Repository<CriteriaOrder, CriteriaOrderQuery, NoCriteria<CriteriaOrderQuery>>
 */
final class FindOnlyCriteriaOrderRepository extends Repository
{
    protected function newQuery(): CriteriaOrderQuery
    {
        return CriteriaOrder::query();
    }
}
