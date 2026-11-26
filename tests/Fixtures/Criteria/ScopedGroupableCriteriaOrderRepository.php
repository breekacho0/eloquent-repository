<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

final class ScopedGroupableCriteriaOrderRepository extends GroupableCriteriaOrderRepository
{
    protected function baseQuery(): CriteriaOrderQuery
    {
        return $this->newQuery()->where('criteria_orders.type', '!=', 'hidden');
    }
}
