<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Illuminate\Database\Eloquent\Builder;

final class GlobalScopedCriteriaOrderRepository extends CriteriaOrderRepository
{
    protected function baseQuery(): CriteriaOrderQuery
    {
        return $this->newQuery()->withGlobalScope('visible', static function (Builder $query): void {
            $query->where('criteria_orders.type', '!=', 'hidden');
        });
    }
}
