<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

/**
 * SoftCriteriaOrder is the same table and the same $fillable as CriteriaOrder, plus SoftDeletes;
 * newQuery() returns SoftCriteriaOrder, while the fixture stays a Repository<CriteriaOrder> without suppressing types.
 */
final class SoftReportingCriteriaOrderRepository extends CriteriaOrderRepository
{
    protected function newQuery(): CriteriaOrderQuery
    {
        return SoftCriteriaOrder::query();
    }

    /**
     * @return list<string>
     */
    protected function groupableColumns(): array
    {
        return ['account_id'];
    }
}
