<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * baseQuery() removes the SoftDeletes global scope (like withTrashed()) and adds its own WHERE: the number of WHEREs matches newQuery().
 */
final class TrashedScopedCriteriaOrderRepository extends CriteriaOrderRepository
{
    protected function newQuery(): CriteriaOrderQuery
    {
        return SoftCriteriaOrder::query();
    }

    protected function baseQuery(): CriteriaOrderQuery
    {
        return $this->newQuery()->withoutGlobalScope(SoftDeletingScope::class)->where('criteria_orders.type', '!=', 'hidden');
    }
}
